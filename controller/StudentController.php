<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/DmojRepository.php';
require_once __DIR__ . '/../service/ExcelImportService.php';

/**
 * Quản lý tài khoản học sinh (giáo viên).
 * - Cấp tài khoản đơn lẻ hoặc hàng loạt
 * - Import danh sách từ Excel
 * - Reset mật khẩu, khoá/mở tài khoản
 */
class StudentController extends Controller
{
    public function __construct()
    {
        Security::requireTeacher();
    }

    public function index(): void
    {
        $repo  = new StudentRepository();
        $class = $this->query('class');
        $q     = $this->query('q');

        $filters = ['role' => 'student'];
        if ($class !== '') {
            $filters['class_name'] = $class;
        }

        $students = $q !== ''
            ? Database::all(
                "SELECT * FROM users WHERE role = 'student'
                   AND (full_name ILIKE ? OR username ILIKE ? OR student_code ILIKE ?)
                 ORDER BY class_name, full_name",
                ["%$q%", "%$q%", "%$q%"]
            )
            : Database::all(
                "SELECT * FROM users WHERE role = 'student'"
                . ($class !== '' ? ' AND class_name = ?' : '')
                . ' ORDER BY class_name, full_name',
                $class !== '' ? [$class] : []
            );

        // Thông tin đăng nhập vừa cấp (hiển thị một lần)
        $issued = $_SESSION['issued_accounts'] ?? [];
        unset($_SESSION['issued_accounts']);

        $this->view('admin/students', [
            'nav'      => 'admin',
            'title'    => 'Tài khoản học sinh',
            'students' => $students,
            'classes'  => $repo->classes(),
            'class'    => $class,
            'q'        => $q,
            'stats'    => $repo->stats(),
            'issued'   => $issued,
            'edit'     => isset($_GET['edit']) ? $repo->find((int) $_GET['edit']) : null,
        ], 'admin_layout');
    }

    /** Cấp một tài khoản. */
    public function create(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $fullName = mb_substr($this->post('full_name'), 0, 120);
        $className = mb_substr($this->post('class_name'), 0, 40);

        if (mb_strlen($fullName) < 3) {
            $this->flash('error', 'Họ tên phải có ít nhất 3 ký tự.');
            $this->redirect('/admin/students');
        }

        // Cho phép giáo viên tự đặt username/password, để trống thì tự sinh
        $username = preg_replace('/[^a-z0-9._]/', '', strtolower($this->post('username')));
        $password = $this->post('password');

        if ($username !== '' && Database::scalar('SELECT COUNT(*) FROM users WHERE username = ?', [$username], 0) > 0) {
            $this->flash('error', 'Tên đăng nhập "' . $username . '" đã tồn tại.');
            $this->redirect('/admin/students');
        }

        if ($username === '' || $password === '') {
            $generated = StudentRepository::generateCredentials($fullName);
            $username = $username !== '' ? $username : $generated['username'];
            $password = $password !== '' ? $password : $generated['password'];
        }

        $repo = new StudentRepository();
        $id = $repo->create([
            'username'     => $username,
            'password'     => password_hash($password, PASSWORD_BCRYPT),
            'full_name'    => $fullName,
            'role'         => 'student',
            'student_code' => StudentRepository::generateCode(),
            'class_name'   => $className,
            'email'        => mb_substr($this->post('email'), 0, 120),
            'is_active'    => 1,
        ]);

        $student = $repo->find($id);
        $_SESSION['issued_accounts'] = [[
            'full_name'    => $student['full_name'],
            'username'     => $username,
            'password'     => $password,
            'student_code' => $student['student_code'],
        ]];

        $this->flash('success', 'Đã cấp tài khoản cho ' . $fullName . '.');
        $this->redirect('/admin/students');
    }

    public function update(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $id = (int) $this->post('id');
        $repo = new StudentRepository();
        $student = $repo->find($id);
        if (!$student || ($student['role'] ?? '') !== 'student') {
            $this->flash('error', 'Không tìm thấy học sinh.');
            $this->redirect('/admin/students');
        }

        $repo->update($id, [
            'full_name'    => mb_substr($this->post('full_name'), 0, 120),
            'class_name'   => mb_substr($this->post('class_name'), 0, 40),
            'email'        => mb_substr($this->post('email'), 0, 120),
            'dmoj_username'=> mb_substr($this->post('dmoj_username'), 0, 60) ?: null,
            'is_active'    => $this->post('is_active', '1') === '1' ? 1 : 0,
        ]);

        $this->flash('success', 'Đã cập nhật tài khoản.');
        $this->redirect('/admin/students');
    }

    /** Reset mật khẩu, hiển thị mật khẩu mới một lần. */
    public function resetPassword(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $id = (int) $this->post('id');
        $repo = new StudentRepository();
        $student = $repo->find($id);
        if (!$student || ($student['role'] ?? '') !== 'student') {
            $this->redirect('/admin/students');
        }

        $password = strtolower(bin2hex(random_bytes(3)));
        $repo->update($id, ['password' => password_hash($password, PASSWORD_BCRYPT)]);

        $_SESSION['issued_accounts'] = [[
            'full_name'    => $student['full_name'],
            'username'     => $student['username'],
            'password'     => $password,
            'student_code' => $student['student_code'] ?? '',
            'is_reset'     => true,
        ]];

        $this->flash('success', 'Đã đặt lại mật khẩu cho ' . $student['full_name'] . '.');
        $this->redirect('/admin/students');
    }

    /** Import danh sách từ Excel/CSV. */
    public function import(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        if (empty($_FILES['file']['name']) || ($_FILES['file']['error'] ?? 1) !== UPLOAD_ERR_OK) {
            $this->flash('error', 'Chưa chọn tệp để import.');
            $this->redirect('/admin/students');
        }

        $defaultClass = mb_substr($this->post('class_name'), 0, 40);

        try {
            $service = new ExcelImportService();
            $rows    = $service->readStudentList($_FILES['file']['tmp_name'], $_FILES['file']['name']);
        } catch (Throwable $th) {
            $this->flash('error', 'Không đọc được tệp: ' . $th->getMessage());
            $this->redirect('/admin/students');
        }

        $repo   = new StudentRepository();
        $issued = [];
        $skipped = [];

        foreach ($rows as $row) {
            $fullName = trim((string) ($row['full_name'] ?? ''));
            if (mb_strlen($fullName) < 3) {
                continue;
            }

            $class = trim((string) ($row['class_name'] ?? '')) ?: $defaultClass;

            // Bỏ qua nếu trùng họ tên + lớp đã có
            $exists = Database::one(
                "SELECT id FROM users WHERE role = 'student' AND full_name = ? AND class_name = ?",
                [$fullName, $class]
            );
            if ($exists) {
                $skipped[] = $fullName;
                continue;
            }

            $creds = StudentRepository::generateCredentials($fullName);
            $repo->create([
                'username'     => $creds['username'],
                'password'     => password_hash($creds['password'], PASSWORD_BCRYPT),
                'full_name'    => $fullName,
                'role'         => 'student',
                'student_code' => StudentRepository::generateCode(),
                'class_name'   => $class,
                'email'        => trim((string) ($row['email'] ?? '')),
                'is_active'    => 1,
            ]);

            $issued[] = [
                'full_name'    => $fullName,
                'username'     => $creds['username'],
                'password'     => $creds['password'],
                'class_name'   => $class,
            ];
        }

        $_SESSION['issued_accounts'] = $issued;
        $message = 'Đã cấp ' . count($issued) . ' tài khoản';
        if ($skipped) {
            $message .= ', bỏ qua ' . count($skipped) . ' học sinh đã tồn tại';
        }
        $this->flash($issued ? 'success' : 'info', $message . '.');
        $this->redirect('/admin/students');
    }

    /** Xuất danh sách + thông tin đăng nhập ra CSV. */
    public function export(): void
    {
        $class = $this->query('class');
        $rows  = Database::all(
            "SELECT full_name, username, student_code, class_name, email, is_active, dmoj_username
             FROM users WHERE role = 'student'"
            . ($class !== '' ? ' AND class_name = ?' : '')
            . ' ORDER BY class_name, full_name',
            $class !== '' ? [$class] : []
        );

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="hoc-sinh-' . date('Ymd') . '.csv"');
        // BOM để Excel đọc đúng tiếng Việt
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Họ tên', 'Tên đăng nhập', 'Mã học sinh', 'Lớp', 'Email', 'Trạng thái', 'Tài khoản DMOJ']);
        foreach ($rows as $row) {
            fputcsv($out, [
                $row['full_name'], $row['username'], $row['student_code'], $row['class_name'],
                $row['email'], (int) $row['is_active'] === 1 ? 'Hoạt động' : 'Đã khoá', $row['dmoj_username'],
            ]);
        }
        fclose($out);
        exit;
    }

    public function delete(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $id = (int) $this->post('id');
        $repo = new StudentRepository();
        $student = $repo->find($id);
        if ($student && ($student['role'] ?? '') === 'student') {
            $repo->delete($id);
            $this->flash('success', 'Đã xoá tài khoản học sinh.');
        }
        $this->redirect('/admin/students');
    }
}
