<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/DmojRepository.php';
require_once __DIR__ . '/../service/DmojSiteService.php';

/**
 * Cổng vào hệ thống DMOJ site.
 *
 * Hub KHÔNG chấm code, KHÔNG giữ bài nộp. Mọi việc làm bài / nộp / chấm diễn ra
 * trên DMOJ site (chạy riêng ở dmoj/site). Hub chỉ:
 *   - Giới thiệu & đưa link sang DMOJ
 *   - Đọc DB của DMOJ để thống kê
 *   - Cho admin bật/tắt máy chủ DMOJ
 */
class DmojController extends Controller
{
    private DmojSiteService $site;

    public function __construct()
    {
        $this->site = new DmojSiteService();
    }

    /** Trang giới thiệu + link sang DMOJ (công khai). */
    public function index(): void
    {
        $repo = new DmojProblemRepository();

        $stats = $this->site->isAvailable()
            ? $this->site->stats()
            : ['available' => false, 'problems' => 0, 'users' => 0,
               'submissions' => 0, 'accepted' => 0, 'contests' => 0, 'judges' => 0];

        $this->view('hub/dmoj', [
            'nav'     => 'dmoj',
            'title'   => 'Luyện code — Mai Huy Hoạt',
            'siteUrl' => $this->site->siteUrl(),
            'up'      => $this->site->siteResponding(),
            'stats'   => $stats,
            'matrix'  => $repo->matrix(),
            'recent'  => $this->site->recentSubmissions(8),
            'board'   => $this->site->leaderboard(8),
            'topics'  => $repo->topics(),
        ]);
    }

    /** Chuyển thẳng sang bài tương ứng trên DMOJ site. */
    public function problem(array $params = []): void
    {
        $code = (string) ($params['code'] ?? '');
        $this->redirect($this->site->siteUrl() . '/problem/' . rawurlencode($code));
    }

    /** Bảng xếp hạng đọc từ DB DMOJ. */
    public function leaderboard(): void
    {
        $this->view('hub/dmoj_leaderboard', [
            'nav'     => 'dmoj',
            'title'   => 'Bảng xếp hạng — Luyện code',
            'rows'    => $this->site->leaderboard(50),
            'up'      => $this->site->siteResponding(),
            'siteUrl' => $this->site->siteUrl(),
        ]);
    }

    /** Lịch sử nộp — đọc từ DMOJ theo username đang đăng nhập. */
    public function submissions(): void
    {
        $user = Security::user();

        // Học sinh đã đăng nhập: chỉ bài của mình. Còn lại (kể cả khách): bài công khai.
        $rows = ($user && Security::isStudent())
            ? $this->site->submissionsOf((string) $user['username'], 100)
            : $this->site->recentSubmissions(100);

        $this->view('hub/dmoj_submissions', [
            'nav'       => 'dmoj',
            'title'     => 'Bài nộp',
            'rows'      => $rows,
            'signedIn'  => $user !== null,
            'isStudent' => Security::isStudent(),
            'showNames' => Security::isTeacher(),
            'siteUrl'   => $this->site->siteUrl(),
            'up'        => $this->site->siteResponding(),
        ]);
    }

    /** Nộp bài: hub không nhận code — chuyển sang DMOJ. */
    public function submit(array $params = []): void
    {
        $this->json([
            'success'  => false,
            'error'    => 'Bài nộp được thực hiện trên DMOJ site, không qua hub.',
            'redirect' => $this->site->siteUrl() . '/problem/'
                        . rawurlencode((string) ($params['code'] ?? '')) . '/submit',
        ], 409);
    }

    /* =========================================================
       ADMIN: bảng điều khiển DMOJ
       ========================================================= */

    public function adminIndex(): void
    {
        Security::requireTeacher();

        $this->view('admin/dmoj', [
            'nav'       => 'admin',
            'title'     => 'Máy chủ DMOJ',
            'siteUrl'   => $this->site->siteUrl(),
            'available' => $this->site->isAvailable(),
            'up'        => $this->site->siteResponding(),
            'stats'     => $this->site->stats(),
            'processes' => $this->site->processStatus(),
            'judges'    => $this->site->judgeStatus(),
            'contests'  => $this->site->contests(20),
            'problems'  => $this->site->problems(30),
            'recent'    => $this->site->recentSubmissions(15),
            'board'     => $this->site->leaderboard(10),
            'daily'     => $this->site->dailyActivity(14),
        ], 'admin_layout');
    }

    public function start(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $result = $this->site->start();
        $this->flash($result['ok'] ? 'success' : 'info', $result['message']);
        $this->redirect('/admin/dmoj');
    }

    public function stop(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $result = $this->site->stop();
        $this->flash($result['ok'] ? 'success' : 'error', $result['message']);
        $this->redirect('/admin/dmoj');
    }

    /** Đồng bộ danh sách bài từ DB DMOJ sang hub (chỉ để hiển thị/đếm). */
    public function sync(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $rows = $this->site->problems(1000);
        if (!$rows) {
            $this->flash('error', 'Không đọc được danh sách bài từ DMOJ.');
            $this->redirect('/admin/dmoj');
        }

        $created = $updated = 0;
        $order = 0;
        foreach ($rows as $row) {
            $code = (string) ($row['code'] ?? '');
            if ($code === '') {
                continue;
            }
            $data = [
                'code'         => $code,
                'title'        => (string) ($row['name'] ?? ''),
                'points'       => (int) ($row['points'] ?? 100),
                'sort_order'   => $order++,
                'is_published' => (int) ($row['is_public'] ?? 1),
            ];
            $existing = Database::one('SELECT id FROM dmoj_problems WHERE code = ?', [$code]);
            if ($existing) {
                Database::update('dmoj_problems', (int) $existing['id'], $data);
                $updated++;
            } else {
                Database::insert('dmoj_problems', $data);
                $created++;
            }
        }

        $this->flash('success', "Đồng bộ từ DMOJ: $created bài mới, $updated cập nhật.");
        $this->redirect('/admin/dmoj');
    }

    /** Cấp tài khoản DMOJ cho toàn bộ học sinh trong hub. */
    public function syncUsers(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $students = (new StudentRepository())->students();
        $ok = $fail = 0;

        foreach ($students as $student) {
            $tempPassword = 'Hub@' . ($student['student_code'] ?: $student['username']);
            $success = $this->site->createOrUpdateUser(
                (string) $student['username'],
                (string) ($student['email'] ?: $student['username'] . '@local'),
                (string) $student['full_name'],
                $tempPassword
            );
            $success ? $ok++ : $fail++;
        }

        $this->flash(
            $ok > 0 ? 'success' : 'error',
            "Đồng bộ tài khoản DMOJ: $ok thành công, $fail lỗi."
            . ($ok > 0 ? ' Mật khẩu tạm: Hub@<mã học sinh>.' : '')
        );
        $this->redirect('/admin/dmoj');
    }
}
