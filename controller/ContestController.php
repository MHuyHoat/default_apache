<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/ContestRepository.php';
require_once __DIR__ . '/../model/SubmissionRepository.php';
require_once __DIR__ . '/../helpers/Security.php';

class ContestController extends Controller
{
    private const ALLOWED_EXT = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'txt', 'zip', 'rar', '7z',
        'py', 'sb3', 'sb2', 'js', 'html', 'css', 'java', 'cs', 'ino',
    ];

    public function index(): void
    {
        $repo = new ContestRepository();
        $all  = $repo->all();

        $stats = [];
        foreach ($all as $contest) {
            $stats[$contest['id']] = (new SubmissionRepository())->statsForContest((int) $contest['id']);
        }

        $this->view('hub/contests', [
            'nav'      => 'contests',
            'title'    => 'Nộp bài thi — Mai Huy Hoạt',
            'contests' => $all,
            'stats'    => $stats,
            'repo'     => $repo,
        ]);
    }

    public function show(array $params = []): void
    {
        $id   = (int) ($params["id"] ?? 0);
        $repo = new ContestRepository();
        $contest = $repo->find($id);
        if (!$contest) {
            $this->redirect('/ky-thi');
        }

        $this->view('hub/contest_detail', [
            'nav'      => 'contests',
            'title'    => $contest['title'] . ' — Nộp bài',
            'contest'  => $contest,
            'accepting'=> $repo->isAccepting($contest),
            'exts'     => implode(', ', self::ALLOWED_EXT),
        ]);
    }

    /** Xử lý nộp bài: validate, chống traversal, lưu file theo tên an toàn. */
    public function submit(array $params = []): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $contestId = (int) ($params["id"] ?? 0);
        $repo      = new ContestRepository();
        $contest   = $repo->find($contestId);

        if (!$contest) {
            $this->flash('error', 'Kỳ thi không tồn tại.');
            $this->redirect('/ky-thi');
        }
        if (!$repo->isAccepting($contest)) {
            $this->flash('error', 'Kỳ thi đã đóng, không thể nộp bài.');
            $this->redirect('/ky-thi/' . $contestId);
        }

        $student = Security::safeSegment($this->post('student_name'), '');
        $class   = Security::safeSegment($this->post('class_name'), '');
        $note    = mb_substr($this->post('note'), 0, 2000);

        if (mb_strlen($student) < 3) {
            $this->flash('error', 'Vui lòng nhập họ và tên (ít nhất 3 ký tự).');
            $this->redirect('/ky-thi/' . $contestId);
        }

        $submissions = new SubmissionRepository();
        if ($submissions->recentDuplicate($contestId, $student)) {
            $this->flash('error', 'Bạn vừa nộp bài cho kỳ thi này. Vui lòng đợi 2 phút hoặc liên hệ giáo viên.');
            $this->redirect('/ky-thi/' . $contestId);
        }

        $uploadDir = __DIR__ . '/../storage/uploads/contest_' . $contestId . '/' . $student;
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
            $this->flash('error', 'Không tạo được thư mục lưu bài. Liên hệ giáo viên.');
            $this->redirect('/ky-thi/' . $contestId);
        }

        $saved = [];
        $files = $_FILES['files'] ?? null;
        if (is_array($files) && isset($files['name']) && is_array($files['name'])) {
            foreach ($files['name'] as $index => $originalName) {
                if (($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    continue;
                }
                $ext = Security::extOf((string) $originalName);
                if (!in_array($ext, self::ALLOWED_EXT, true)) {
                    continue;
                }
                if (($files['size'][$index] ?? 0) > 25 * 1024 * 1024) {
                    continue;
                }

                $base    = Security::safeSegment(pathinfo((string) $originalName, PATHINFO_FILENAME), 'file');
                $target  = $uploadDir . '/' . $base . '.' . $ext;
                $counter = 1;
                while (file_exists($target)) {
                    $target = $uploadDir . '/' . $base . '-' . $counter++ . '.' . $ext;
                }

                if (move_uploaded_file($files['tmp_name'][$index], $target)) {
                    $saved[] = [
                        'name' => basename($target),
                        'size' => (int) filesize($target),
                        'ext'  => $ext,
                    ];
                }
            }
        }

        if (!$saved) {
            $this->flash('error', 'Chưa có file hợp lệ nào được tải lên. Định dạng cho phép: ' . implode(', ', self::ALLOWED_EXT));
            $this->redirect('/ky-thi/' . $contestId);
        }

        $submissions->create([
            'contest_id'   => $contestId,
            'student_name' => $student,
            'class_name'   => $class !== '' ? $class : (string) $contest['class_name'],
            'files'        => json_encode($saved, JSON_UNESCAPED_UNICODE),
            'note'         => $note,
            'status'       => 'submitted',
            'ip'           => Security::clientIp(),
        ]);

        $this->flash('success', 'Nộp bài thành công! Giáo viên sẽ chấm và phản hồi trên hệ thống.');
        $this->redirect('/ky-thi/' . $contestId . '?done=1');
    }
}
