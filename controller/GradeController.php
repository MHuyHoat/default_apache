<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/GradeRepository.php';
require_once __DIR__ . '/../model/DmojRepository.php';
require_once __DIR__ . '/../helpers/Str.php';
require_once __DIR__ . '/../service/ExcelImportService.php';

/**
 * Quản lý điểm: tạo bài kiểm tra, nhập điểm tay, hoặc nhập từ Excel với
 * tự động map học sinh theo mã / họ tên / tên đăng nhập.
 */
class GradeController extends Controller
{
    public function __construct()
    {
        Security::requireTeacher();
    }

    public function index(): void
    {
        $itemRepo = new GradeItemRepository();
        $class    = $this->query('class');

        $this->view('admin/grades', [
            'nav'    => 'admin',
            'title'  => 'Quản lý điểm',
            'items'  => $itemRepo->withStats($class ?: null),
            'classes'=> $itemRepo->classes(),
            'class'  => $class,
            'kinds'  => GradeItemRepository::kinds(),
        ], 'admin_layout');
    }

    public function createItem(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new GradeItemRepository();
        $data = [
            'title'      => mb_substr($this->post('title'), 0, 160),
            'class_name' => mb_substr($this->post('class_name'), 0, 40),
            'kind'       => $this->post('kind', 'tx'),
            'max_score'  => max(1, min(100, (float) $this->post('max_score', '10'))),
            'weight'     => max(0.1, min(10, (float) $this->post('weight', '1'))),
            'exam_date'  => $this->post('exam_date') ?: null,
            'note'       => mb_substr($this->post('note'), 0, 400),
        ];

        if ($data['title'] === '' || $data['class_name'] === '') {
            $this->flash('error', 'Cần nhập tên bài kiểm tra và chọn lớp.');
            $this->redirect('/admin/grades');
        }

        $id = $repo->create($data);
        $this->flash('success', 'Đã tạo bài kiểm tra. Nhập điểm bên dưới.');
        $this->redirect('/admin/grades/' . $id);
    }

    public function deleteItem(): void
    {
        $this->requirePost();
        Security::verifyCsrf();
        (new GradeItemRepository())->delete((int) $this->post('id'));
        $this->flash('success', 'Đã xoá bài kiểm tra cùng điểm liên quan.');
        $this->redirect('/admin/grades');
    }

    /** Trang nhập điểm cho một bài. */
    public function show(array $params = []): void
    {
        $id   = (int) ($params['id'] ?? 0);
        $repo = new GradeItemRepository();
        $item = $repo->find($id);
        if (!$item) {
            $this->redirect('/admin/grades');
        }

        $gradeRepo = new GradeRepository();
        $students  = Database::all(
            "SELECT id, full_name, student_code, username FROM users
             WHERE role = 'student' AND class_name = ? ORDER BY full_name ASC",
            [$item['class_name']]
        );
        $existing = [];
        foreach ($gradeRepo->forItem($id) as $row) {
            $existing[$row['student_id']] = $row;
        }

        $unmatched = $_SESSION['import_unmatched'] ?? [];
        unset($_SESSION['import_unmatched']);

        $this->view('admin/grade_detail', [
            'nav'      => 'admin',
            'title'    => $item['title'],
            'item'     => $item,
            'students' => $students,
            'existing' => $existing,
            'unmatched'=> $unmatched,
            'stats'    => [
                'students' => count($students),
                'graded'   => count(array_filter($existing, fn($r) => $r['score'] !== null)),
            ],
        ], 'admin_layout');
    }

    /** Lưu điểm nhập tay. */
    public function saveManual(array $params = []): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $itemId = (int) ($params['id'] ?? $this->post('item_id'));
        $item   = (new GradeItemRepository())->find($itemId);
        if (!$item) {
            $this->redirect('/admin/grades');
        }

        $scores = $_POST['score'] ?? [];
        $notes  = $_POST['comment'] ?? [];

        $repo  = new GradeRepository();
        $saved = 0;

        foreach ((array) $scores as $studentId => $raw) {
            $student = Database::one("SELECT * FROM users WHERE id = ? AND role = 'student'", [(int) $studentId]);
            if (!$student) {
                continue;
            }
            $raw   = trim((string) $raw);
            $score = $raw === '' ? null : min((float) $item['max_score'], max(0, (float) str_replace(',', '.', $raw)));
            $repo->upsert(
                $itemId,
                (int) $studentId,
                $score,
                $student['full_name'],
                (string) ($student['student_code'] ?? ''),
                mb_substr((string) ($notes[$studentId] ?? ''), 0, 300)
            );
            $saved++;
        }

        $this->flash('success', "Đã lưu điểm cho $saved học sinh.");
        $this->redirect('/admin/grades/' . $itemId);
    }

    /**
     * Nhập điểm từ Excel: dò cột, map học sinh, lưu.
     * Hỗ trợ 2 trường hợp:
     *   - File chỉ có 1 cột điểm → nhập thẳng vào bài hiện tại
     *   - File có nhiều cột điểm → tạo nhiều bài kiểm tra cùng lúc
     */
    public function importExcel(array $params = []): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $itemId = (int) ($params['id'] ?? $this->post('item_id'));
        $item   = (new GradeItemRepository())->find($itemId);
        if (!$item) {
            $this->redirect('/admin/grades');
        }

        if (empty($_FILES['file']['name']) || ($_FILES['file']['error'] ?? 1) !== UPLOAD_ERR_OK) {
            $this->flash('error', 'Chưa chọn tệp Excel.');
            $this->redirect('/admin/grades/' . $itemId);
        }

        try {
            $service = new ExcelImportService();
            $parsed  = $service->readScoreSheet($_FILES['file']['tmp_name'], $_FILES['file']['name']);
        } catch (Throwable $th) {
            $this->flash('error', 'Không đọc được tệp: ' . $th->getMessage());
            $this->redirect('/admin/grades/' . $itemId);
        }

        // Chỉ lấy cột điểm đầu tiên (mặc định)
        $scoreCols = $parsed['columns'];
        $firstCol  = array_key_first($scoreCols);

        // Nếu giáo viên chọn cột cụ thể
        $chosenCol = $this->post('score_column');
        if ($chosenCol !== '' && isset($scoreCols[(int) $chosenCol])) {
            $firstCol = (int) $chosenCol;
        }

        $students = Database::all(
            "SELECT id, full_name, student_code, username FROM users
             WHERE role = 'student' AND class_name = ?",
            [$item['class_name']]
        );
        $byCode = $byName = $byUser = [];
        foreach ($students as $student) {
            if (!empty($student['student_code'])) {
                $byCode[strtoupper($student['student_code'])] = $student;
            }
            $byName[Str::slug($student['full_name'], '')] = $student;
            $byUser[strtolower($student['username'])]     = $student;
        }

        $repo      = new GradeRepository();
        $matched   = 0;
        $unmatched = [];
        $used      = [];

        foreach ($parsed['rows'] as $row) {
            $student = null;

            // 1) Khớp theo mã học sinh (chính xác nhất)
            $code = strtoupper(trim((string) $row['code']));
            if ($code !== '' && isset($byCode[$code])) {
                $student = $byCode[$code];
            }

            // 2) Khớp theo họ tên đã chuẩn hoá (bỏ dấu, khoảng trắng)
            if (!$student && $row['name'] !== '') {
                $key = Str::slug($row['name'], '');
                if (isset($byName[$key])) {
                    $student = $byName[$key];
                }
            }

            // 3) Khớp "mờ": tên trong file là một phần của họ tên đầy đủ
            if (!$student && $row['name'] !== '') {
                $key = Str::slug($row['name'], '');
                if (mb_strlen($key) >= 6) {
                    foreach ($byName as $fullKey => $candidate) {
                        if (str_contains($fullKey, $key) || str_contains($key, $fullKey)) {
                            $student = $candidate;
                            break;
                        }
                    }
                }
            }

            if (!$student) {
                $unmatched[] = [
                    'name'  => $row['name'],
                    'code'  => $row['code'],
                    'score' => $row['scores'][$firstCol] ?? null,
                ];
                continue;
            }

            $used[$student['id']] = true;
            $repo->upsert(
                $itemId,
                (int) $student['id'],
                $row['scores'][$firstCol] ?? null,
                $student['full_name'],
                (string) ($student['student_code'] ?? '')
            );
            $matched++;
        }

        Database::insert('import_logs', [
            'kind'       => 'score',
            'filename'   => mb_substr((string) $_FILES['file']['name'], 0, 200),
            'total_rows' => count($parsed['rows']),
            'matched'    => $matched,
            'unmatched'  => json_encode($unmatched, JSON_UNESCAPED_UNICODE),
        ]);

        $_SESSION['import_unmatched'] = $unmatched;

        $message = "Đã nhập điểm cho $matched học sinh";
        if ($unmatched) {
            $message .= ', ' . count($unmatched) . ' dòng không khớp được học sinh nào';
        }
        $this->flash($matched > 0 ? 'success' : 'error', $message . '.');
        $this->redirect('/admin/grades/' . $itemId);
    }

    /** Xem bảng điểm tổng hợp + điểm trung bình của một lớp. */
    public function classReport(): void
    {
        $class = $this->query('class');
        $classes = (new StudentRepository())->classes();
        if ($class === '' && $classes) {
            $class = $classes[0];
        }

        $repo = new GradeRepository();
        $data = $class === '' ? ['items' => [], 'students' => [], 'matrix' => []] : $repo->classMatrix($class);
        $averages = $class === '' ? [] : $repo->averages($class);

        $this->view('admin/grade_report', [
            'nav'      => 'admin',
            'title'    => 'Bảng điểm tổng hợp',
            'class'    => $class,
            'classes'  => $classes,
            'items'    => $data['items'],
            'students' => $data['students'],
            'matrix'   => $data['matrix'],
            'averages' => $averages,
            'kinds'    => GradeItemRepository::kinds(),
        ], 'admin_layout');
    }
}
