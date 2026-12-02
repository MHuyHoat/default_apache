<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/ContestRepository.php';
require_once __DIR__ . '/../model/SubmissionRepository.php';
require_once __DIR__ . '/../model/ContentRepository.php';
require_once __DIR__ . '/../model/ProblemRepository.php';
require_once __DIR__ . '/../service/LessonFileService.php';
require_once __DIR__ . '/../helpers/Access.php';

class AdminController extends Controller
{
    public function __construct()
    {
        Security::requireTeacher();
    }

    /* ---------------- Dashboard ---------------- */

    public function index(): void
    {
        $subRepo = new SubmissionRepository();
        $stats = [
            'contests'     => (new ContestRepository())->count(),
            'submissions'  => $subRepo->count(),
            'ungraded'     => (int) Database::scalar('SELECT COUNT(*) FROM submissions WHERE score IS NULL', [], 0),
            'problems'     => (new ProblemRepository())->count(),
            'runs'         => (int) Database::scalar('SELECT COUNT(*) FROM judge_runs', [], 0),
            'lessons'      => (new LessonRepository())->count(),
            'posts'        => (new PostRepository())->count(),
        ];

        $recentSubmissions = $subRepo->withContest();
        $recentRuns = Database::all(
            'SELECT r.*, p.code, p.title FROM judge_runs r
             LEFT JOIN problems p ON p.id = r.problem_id
             ORDER BY r.id DESC LIMIT 8'
        );

        $this->view('admin/dashboard', [
            'nav'   => 'admin',
            'title' => 'Quản trị hub',
            'stats' => $stats,
            'recentSubmissions' => array_slice($recentSubmissions, 0, 6),
            'recentRuns' => $recentRuns,
        ], 'admin_layout');
    }

    /* ---------------- Contests ---------------- */

    public function contests(): void
    {
        $repo = new ContestRepository();
        $this->view('admin/contests', [
            'nav'  => 'admin',
            'title'=> 'Quản lý kỳ thi',
            'items'=> $repo->all(),
            'edit' => isset($_GET['edit']) ? $repo->find((int) $_GET['edit']) : null,
        ], 'admin_layout');
    }

    public function contestSave(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new ContestRepository();
        $id   = (int) $this->post('id');
        $data = [
            'title'       => mb_substr($this->post('title'), 0, 160),
            'class_name'  => mb_substr($this->post('class_name'), 0, 40),
            'description' => mb_substr($this->post('description'), 0, 2000),
            'opens_at'    => $this->post('opens_at') !== '' ? $this->post('opens_at') : null,
            'due_at'      => $this->post('due_at') !== '' ? $this->post('due_at') : null,
            'is_open'     => $this->post('is_open') === '1' ? 1 : 0,
        ];

        if ($data['title'] === '') {
            $this->flash('error', 'Tên kỳ thi không được để trống.');
            $this->redirect('/admin/contests');
        }

        $id > 0 ? $repo->update($id, $data) : $repo->create($data);
        $this->flash('success', $id > 0 ? 'Đã cập nhật kỳ thi.' : 'Đã tạo kỳ thi mới.');
        $this->redirect('/admin/contests');
    }

    public function contestDelete(): void
    {
        $this->requirePost();
        Security::verifyCsrf();
        (new ContestRepository())->delete((int) $this->post('id'));
        $this->flash('success', 'Đã xoá kỳ thi và toàn bộ bài nộp liên quan.');
        $this->redirect('/admin/contests');
    }

    /* ---------------- Submissions ---------------- */

    public function submissions(): void
    {
        $contestId = (int) $this->query('contest');
        $filters   = [];
        if ($contestId > 0) {
            $filters['contest_id'] = $contestId;
        }
        $keyword = $this->query('q');
        if ($keyword !== '') {
            $filters['q'] = $keyword;
        }

        $this->view('admin/submissions', [
            'nav'      => 'admin',
            'title'    => 'Bài nộp của học sinh',
            'items'    => (new SubmissionRepository())->withContest($filters),
            'contests' => (new ContestRepository())->all(),
            'contestId'=> $contestId,
            'keyword'  => $keyword,
        ], 'admin_layout');
    }

    public function submissionGrade(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $id    = (int) $this->post('id');
        $score = $this->post('score');
        $repo  = new SubmissionRepository();

        if (!$repo->find($id)) {
            $this->flash('error', 'Không tìm thấy bài nộp.');
            $this->redirect('/admin/submissions');
        }

        $repo->update($id, [
            'score'        => $score === '' ? null : max(0, min(10, (float) $score)),
            'teacher_note' => mb_substr($this->post('teacher_note'), 0, 2000),
            'status'       => 'graded',
        ]);

        $this->flash('success', 'Đã lưu điểm và nhận xét.');
        $this->redirect('/admin/submissions?contest=' . (int) $this->post('contest_id'));
    }

    public function submissionDelete(): void
    {
        $this->requirePost();
        Security::verifyCsrf();
        (new SubmissionRepository())->delete((int) $this->post('id'));
        $this->flash('success', 'Đã xoá bài nộp.');
        $this->redirect('/admin/submissions');
    }

    /** Tải toàn bộ file của một bài nộp dưới dạng ZIP. */
    public function submissionDownload(array $params = []): void
    {
        $id  = (int) ($params["id"] ?? 0);
        $row = (new SubmissionRepository())->find($id);
        if (!$row) {
            http_response_code(404);
            exit('Không tìm thấy bài nộp');
        }

        $row    = (new SubmissionRepository())->decode($row);
        $dirRel = 'contest_' . (int) $row['contest_id'] . '/' . $row['student_name'];
        $dir    = Security::resolveInside(__DIR__ . '/../storage/uploads', $dirRel);
        if ($dir === null || !is_dir($dir)) {
            http_response_code(404);
            exit('Không tìm thấy thư mục bài nộp');
        }

        $zip = new ZipArchive();
        $tmp = tempnam(sys_get_temp_dir(), 'sub_') . '.zip';
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            http_response_code(500);
            exit('Không tạo được file ZIP');
        }
        foreach ($row['files'] as $file) {
            $path = Security::resolveInside($dir, (string) ($file['name'] ?? ''));
            if ($path !== null && is_file($path)) {
                $zip->addFile($path, basename($path));
            }
        }
        $zip->close();

        $downloadName = Security::safeSegment($row['student_name'], 'bai-nop') . '.zip';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        @unlink($tmp);
        exit;
    }

    /* ---------------- Lessons ---------------- */

    public function lessons(): void
    {
        $repo = new LessonRepository();
        $this->view('admin/lessons', [
            'nav'  => 'admin',
            'title'=> 'Quản lý bài giảng',
            'items'=> $repo->all(),
            'edit' => isset($_GET['edit']) ? $repo->find((int) $_GET['edit']) : null,
        ], 'admin_layout');
    }

    public function lessonSave(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new LessonRepository();
        $id   = (int) $this->post('id');
        $data = [
            'title'        => mb_substr($this->post('title'), 0, 160),
            'level'        => $this->post('level', 'thcs'),
            'class_name'   => mb_substr($this->post('class_name'), 0, 40),
            'session_no'   => max(0, (int) $this->post('session_no')),
            'summary'      => mb_substr($this->post('summary'), 0, 600),
            'external_url' => mb_substr($this->post('external_url'), 0, 500),
            'sort_order'   => (int) $this->post('sort_order'),
            'is_public'    => $this->post('is_public', '1') === '1' ? 1 : 0,
        ];

        if ($data['title'] === '') {
            $this->flash('error', 'Tên buổi học không được để trống.');
            $this->redirect('/admin/lessons');
        }

        $lessonId = $id > 0 ? ($repo->update($id, $data) ? $id : 0) : $repo->create($data);
        if ($lessonId <= 0) {
            $this->flash('error', 'Không lưu được buổi học.');
            $this->redirect('/admin/lessons');
        }

        // Tài liệu đính kèm: nhiều file, tự convert sang PDF để xem online
        $service   = new LessonFileService();
        $saved     = 0;
        $converted = 0;
        $files     = $_FILES['files'] ?? null;

        if (is_array($files) && isset($files['name']) && is_array($files['name'])) {
            foreach ($files['name'] as $i => $originalName) {
                if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    continue;
                }
                $single = [
                    'name'     => $originalName,
                    'tmp_name' => $files['tmp_name'][$i],
                    'error'    => $files['error'][$i],
                    'size'     => $files['size'][$i],
                ];
                try {
                    $stored = $service->store($lessonId, $single);
                    Database::insert('lesson_files', $stored + [
                        'lesson_id'  => $lessonId,
                        'sort_order' => $saved,
                    ]);
                    $saved++;
                    if ($stored['view_path'] !== '') {
                        $converted++;
                    }
                } catch (Throwable $th) {
                    $this->flash('error', 'Bỏ qua "' . $originalName . '": ' . $th->getMessage());
                }
            }
        }

        $message = ($id > 0 ? 'Đã cập nhật' : 'Đã tạo') . ' buổi học';
        if ($saved > 0) {
            $message .= sprintf(' và thêm %d tài liệu (%d xem online được)', $saved, $converted);
        }
        $this->flash('success', $message . '.');
        $this->redirect('/admin/lessons?edit=' . $lessonId);
    }

    public function lessonFileDelete(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $fileId = (int) $this->post('id');
        $repo   = new LessonFileRepository();
        $file   = $repo->find($fileId);
        if ($file) {
            (new LessonFileService())->deleteFile($file['file_path'], $file['view_path']);
            $repo->delete($fileId);
            $this->flash('success', 'Đã xoá tài liệu.');
            $this->redirect('/admin/lessons?edit=' . (int) $file['lesson_id']);
        }
        $this->redirect('/admin/lessons');
    }

    public function lessonDelete(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new LessonRepository();
        $id   = (int) $this->post('id');
        $service = new LessonFileService();

        foreach ($repo->filesOf($id) as $file) {
            $service->deleteFile($file['file_path'], $file['view_path']);
        }

        $row = $repo->find($id);
        if ($row && $row['file_path']) {
            $service->deleteFile($row['file_path'], $row['view_file'] ?? '');
        }

        $repo->delete($id);
        $this->flash('success', 'Đã xoá buổi học và toàn bộ tài liệu.');
        $this->redirect('/admin/lessons');
    }

    /* ---------------- Posts ---------------- */

    public function posts(): void
    {
        $repo = new PostRepository();
        $this->view('admin/posts', [
            'nav'  => 'admin',
            'title'=> 'Quản lý bài viết',
            'items'=> $repo->all(),
            'edit' => isset($_GET['edit']) ? $repo->find((int) $_GET['edit']) : null,
        ], 'admin_layout');
    }

    public function postSave(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $repo  = new PostRepository();
        $id    = (int) $this->post('id');
        $title = mb_substr($this->post('title'), 0, 200);

        if ($title === '') {
            $this->flash('error', 'Tiêu đề bài viết không được để trống.');
            $this->redirect('/admin/posts');
        }

        $data = [
            'title'     => $title,
            'excerpt'   => mb_substr($this->post('excerpt'), 0, 400),
            'content'   => $this->post('content'),
            'tag'       => mb_substr($this->post('tag'), 0, 40),
            'is_public' => $this->post('is_public') === '1' ? 1 : 0,
        ];

        if ($id > 0) {
            $existing = $repo->find($id);
            if (!$existing) {
                $this->flash('error', 'Không tìm thấy bài viết.');
                $this->redirect('/admin/posts');
            }
            // Giữ slug cũ nếu tiêu đề không đổi để không gãy link
            if ($existing['title'] !== $title) {
                $data['slug'] = PostRepository::makeSlug($title);
            }
            $repo->update($id, $data);
            $this->flash('success', 'Đã cập nhật bài viết.');
        } else {
            $data['slug'] = PostRepository::makeSlug($title);
            $repo->create($data);
            $this->flash('success', 'Đã đăng bài viết.');
        }
        $this->redirect('/admin/posts');
    }

    public function postDelete(): void
    {
        $this->requirePost();
        Security::verifyCsrf();
        (new PostRepository())->delete((int) $this->post('id'));
        $this->flash('success', 'Đã xoá bài viết.');
        $this->redirect('/admin/posts');
    }

    /* ---------------- Problems (judge) ---------------- */

    public function problems(): void
    {
        $repo = new ProblemRepository();
        $edit = isset($_GET['edit']) ? $repo->find((int) $_GET['edit']) : null;

        $this->view('admin/problems', [
            'nav'       => 'admin',
            'title'     => 'Quản lý bài tập chấm code',
            'items'     => $repo->all(),
            'edit'      => $edit,
            'testcases' => $edit ? $repo->testcases((int) $edit['id']) : [],
        ], 'admin_layout');
    }

    public function problemSave(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new ProblemRepository();
        $id   = (int) $this->post('id');
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', $this->post('code')) ?? '');

        if ($code === '' || $this->post('title') === '') {
            $this->flash('error', 'Mã bài và tên bài không được để trống.');
            $this->redirect('/admin/problems');
        }

        $existing = $repo->byCode($code);
        if ($existing && (int) $existing['id'] !== $id) {
            $this->flash('error', 'Mã bài "' . $code . '" đã tồn tại.');
            $this->redirect('/admin/problems');
        }

        $data = [
            'code'         => $code,
            'title'        => mb_substr($this->post('title'), 0, 160),
            'statement'    => $this->post('statement'),
            'input_spec'   => $this->post('input_spec'),
            'output_spec'  => $this->post('output_spec'),
            'time_limit'   => max(1, min(10, (float) $this->post('time_limit', '2'))),
            'memory_limit' => 262144,
            'difficulty'   => $this->post('difficulty', 'easy'),
            'topic'        => mb_substr($this->post('topic'), 0, 60),
            'is_public'    => $this->post('is_public') === '1' ? 1 : 0,
        ];

        $problemId = $id > 0 ? ($repo->update($id, $data) ? $id : 0) : $repo->create($data);
        if ($problemId <= 0) {
            $this->flash('error', 'Không lưu được bài tập.');
            $this->redirect('/admin/problems');
        }

        // Testcase nhập theo dạng textarea: mỗi khối cách nhau bởi dòng "===="
        $rawCases = $this->post('testcases');
        if ($rawCases !== '') {
            $chunks = preg_split('/^=+\s*$/m', $rawCases) ?: [];
            $cases  = [];
            foreach ($chunks as $chunk) {
                $chunk = trim($chunk, "\r\n");
                if ($chunk === '') {
                    continue;
                }
                $parts = preg_split('/^---\s*$/m', $chunk) ?: [];
                if (count($parts) < 2) {
                    continue;
                }
                $cases[] = [
                    'input'     => trim($parts[0], "\r\n") . "\n",
                    'expected'  => trim($parts[1], "\r\n") . "\n",
                    'is_sample' => 0,
                ];
            }
            if ($cases) {
                $repo->replaceTestcases($problemId, $cases);
            }
        }

        $this->flash('success', $id > 0 ? 'Đã cập nhật bài tập.' : 'Đã tạo bài tập mới.');
        $this->redirect('/admin/problems?edit=' . $problemId);
    }
    public function problemDelete(): void
    {
        $this->requirePost();
        Security::verifyCsrf();
        (new ProblemRepository())->delete((int) $this->post('id'));
        $this->flash('success', 'Đã xoá bài tập.');
        $this->redirect('/admin/problems');
    }

    /* ---------------- Phân quyền truy cập ---------------- */

    public function access(): void
    {
        $levels = [];
        foreach (array_keys(Access::GROUPS) as $group) {
            $levels[$group] = Access::level($group);
        }

        $this->view('admin/access', [
            'nav'    => 'admin',
            'title'  => 'Phân quyền truy cập',
            'groups' => Access::GROUPS,
            'levels' => $levels,
        ], 'admin_layout');
    }

    public function accessSave(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $changed = 0;
        foreach (array_keys(Access::GROUPS) as $group) {
            $level = $this->post('level_' . $group);
            if (in_array($level, ['public', 'auth'], true)) {
                Access::setLevel($group, $level);
                $changed++;
            }
        }

        $this->flash('success', "Đã lưu phân quyền cho $changed nhóm chức năng.");
        $this->redirect('/admin/access');
    }
}
