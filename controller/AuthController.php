<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../helpers/Security.php';

class AuthController extends Controller
{
    public function loginForm(): void
    {
        if (Security::check()) {
            $this->redirect(Security::isTeacher() ? '/admin' : '/dmoj');
        }
        $this->view('auth/login', ['title' => 'Đăng nhập']);
    }

    public function login(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $username = $this->post('username');
        $password = (string) ($_POST['password'] ?? '');

        if (!Security::attempt($username, $password)) {
            $this->flash('error', 'Tên đăng nhập hoặc mật khẩu không đúng, hoặc tài khoản đã bị khoá.');
            $this->redirect('/login');
        }

        // Giáo viên về trang quản trị, học sinh về khu luyện code
        if (Security::isTeacher()) {
            $target = $_SESSION['after_login'] ?? '/admin';
            unset($_SESSION['after_login']);
            $this->redirect(is_string($target) && str_starts_with($target, '/') ? $target : '/admin');
        }

        $this->redirect('/dmoj');
    }

    public function logout(): void
    {
        Security::logout();
        $this->redirect('/login');
    }
}
