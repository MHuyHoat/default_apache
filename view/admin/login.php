<?php /** @var string $title */ ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <link rel="icon" href="/assets/images/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/vendor/fontawesome.css">
    <link rel="stylesheet" href="/assets/css/hub.css">
</head>
<body class="hub">
<div class="auth-shell">
    <div style="width:100%;max-width:400px">
        <a class="hub-brand" href="/" style="justify-content:center;margin-bottom:20px;display:flex">
            <span class="mark">MH</span><span>Mai Huy Hoạt</span>
        </a>
        <div class="auth-card">
            <h1>Đăng nhập quản trị</h1>
            <p class="sub">Khu vực dành cho giáo viên quản lý bài nộp, kỳ thi và tài nguyên.</p>

            <?php if (!empty($_SESSION['flash'])): ?>
                <?php foreach ($_SESSION['flash'] as $flash): ?>
                    <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
                <?php endforeach; ?>
                <?php unset($_SESSION['flash']); ?>
            <?php endif; ?>

            <form method="post" action="/admin/login">
                <?= Security::csrfField() ?>
                <div class="field">
                    <label for="username">Tên đăng nhập</label>
                    <input class="input" id="username" name="username" required autofocus autocomplete="username">
                </div>
                <div class="field">
                    <label for="password">Mật khẩu</label>
                    <input class="input" id="password" name="password" type="password" required autocomplete="current-password">
                </div>
                <button class="btn btn-primary full" type="submit">
                    <i class="fa-solid fa-arrow-right-to-bracket"></i> Đăng nhập
                </button>
            </form>
        </div>
        <p class="small muted" style="text-align:center;margin-top:16px">
            <a href="/">&larr; Về trang chủ</a>
        </p>
    </div>
</div>
</body>
</html>
