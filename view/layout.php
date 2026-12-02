<?php
/** @var string $content */
/** @var string $title */
$title = $title ?? 'Hub';
$nav = $nav ?? '';
$user = Security::user();

// Sidebar public chỉ dành cho học sinh: trang chủ, nộp bài, luyện code, tài liệu, CV.
// Tài nguyên / Trợ lý AI / Bảng vàng thành tích nằm trong khu quản trị riêng (/admin).
$menu = [
    'home'       => ['/', 'Trang chủ'],
    'contests'   => ['/ky-thi', 'Nộp bài'],
    'dmoj'       => ['/dmoj', 'Luyện code'],
    'quiz'       => ['/on-tap', 'Ôn tập'],
    'lessons'    => ['/bai-giang', 'Tài liệu'],
    'timetable'  => ['/thoi-khoa-bieu', 'Thời khoá biểu'],
    'exams'      => ['/lich-thi', 'Lịch thi'],
    'blog'       => ['/blog', 'Góc học tập'],
];

// Liên kết tích hợp từ hệ thống ngoài (cấu hình ở /admin/settings).
// Nếu trùng href với menu mặc định thì bỏ qua để không lặp trên nav.
try {
    $extLinks = (new SettingRepository())->menuLinks();
} catch (Throwable) {
    $extLinks = [];
}
$knownHrefs = array_map(static fn(array $item): string => rtrim($item[0], '/'), array_values($menu));
$knownHrefs[] = '/cv';
$extLinks = array_values(array_filter(
    $extLinks,
    static fn(array $link): bool => !in_array(rtrim((string) $link['url'], '/'), $knownHrefs, true)
));
?>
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
    <link rel="stylesheet" href="<?= asset('/assets/css/hub.css') ?>">
</head>
<body class="hub">
<header class="hub-header">
    <div class="hub-wrap">
        <a class="hub-brand" href="/">
            <span class="mark">MH</span>
            <span>Mai Huy Hoạt</span>
        </a>
        <nav class="hub-nav">
            <?php foreach ($menu as $key => [$href, $label]): ?>
                <a href="<?= $href ?>" class="<?= $nav === $key ? 'active' : '' ?>"><?= $label ?></a>
            <?php endforeach; ?>
            <?php foreach ($extLinks as $link): ?>
                <a href="<?= e($link['url']) ?>" class="nav-ext"
                   <?= (int) $link['open_new'] === 1 ? 'target="_blank" rel="noopener"' : '' ?>
                   title="<?= e($link['name']) ?>">
                    <i class="<?= e($link['icon']) ?>"></i> <?= e($link['name']) ?>
                </a>
            <?php endforeach; ?>
            <a href="/cv" class="<?= $nav === 'cv' ? 'active' : '' ?>"><i class="fa-solid fa-file-lines"></i> CV</a>
            <?php if ($user): ?>
                <a href="/admin" class="nav-admin" title="Khu quản trị">
                    <i class="fa-solid fa-gauge"></i> Quản trị
                </a>
            <?php else: ?>
                <a href="/admin/login" class="nav-admin" title="Đăng nhập giáo viên">
                    <i class="fa-solid fa-lock"></i>
                </a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main>
    <?php if (!empty($_SESSION['flash'])): ?>
        <?php foreach ($_SESSION['flash'] as $flash): ?>
            <div class="hub-wrap mt-16">
                <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            </div>
        <?php endforeach; ?>
        <?php unset($_SESSION['flash']); ?>
    <?php endif; ?>

    <?= $content ?>
</main>

<?php require __DIR__ . '/partials/ai_widget.php'; ?>

<footer class="hub-footer">
    <div class="hub-wrap">
        <div>
            <b><?= date('Y') ?> Mai Huy Hoạt</b> — Giáo viên Tin học · Backend Developer
        </div>
        <div class="flex gap-16 wrap">
            <a href="/cv">CV</a>
            <a href="/ky-thi">Nộp bài</a>
            <a href="/bai-giang">Tài liệu</a>
            <a href="/thoi-khoa-bieu">Thời khoá biểu</a>
            <a href="/chung-nhan">Tra cứu chứng nhận</a>
            <a href="/admin/login">Giáo viên</a>
        </div>
    </div>
</footer>
</body>
</html>
