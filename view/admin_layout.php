<?php
/** @var string $content */
/** @var string $title */
$nav = $nav ?? '';
$user = Security::user();

$menu = [
    'dashboard'    => ['/admin', 'Tổng quan', 'fa-solid fa-gauge-high'],
    'submissions'  => ['/admin/submissions', 'Bài nộp', 'fa-solid fa-inbox'],
    'contests'     => ['/admin/contests', 'Kỳ thi', 'fa-regular fa-calendar-check'],
    'dmoj'         => ['/admin/dmoj', 'Máy chủ DMOJ', 'fa-solid fa-server'],
    'lessons'      => ['/admin/lessons', 'Tài liệu buổi học', 'fa-solid fa-chalkboard-user'],
    'homepage'     => ['/admin/homepage', 'Trang chủ', 'fa-solid fa-house'],
    'tasks'        => ['/admin/tasks', 'Công việc', 'fa-solid fa-list-check'],
    'students'     => ['/admin/students', 'Học sinh', 'fa-solid fa-user-graduate'],
    'grades'       => ['/admin/grades', 'Điểm số', 'fa-solid fa-pen-ruler'],
    'classes'      => ['/admin/classes', 'Lớp học', 'fa-solid fa-users'],
    'timetable'    => ['/admin/timetable', 'Thời khoá biểu', 'fa-regular fa-calendar-days'],
    'attendance'   => ['/admin/attendance', 'Điểm danh', 'fa-solid fa-clipboard-check'],
    'exams'        => ['/admin/exams', 'Lịch thi', 'fa-solid fa-clipboard-list'],
    'questions'    => ['/admin/questions', 'Ngân hàng câu hỏi', 'fa-regular fa-circle-question'],
    'certificates' => ['/admin/certificates', 'Chứng nhận số', 'fa-solid fa-certificate'],
            'posts'        => ['/admin/posts', 'Bài viết', 'fa-regular fa-pen-to-square'],
    'ai_chat'      => ['/admin/ai/chat', 'Trợ lý AI', 'fa-solid fa-wand-magic-sparkles'],
    'ai'           => ['/admin/ai', 'Cấu hình AI', 'fa-solid fa-sliders'],
    'ai_stats'     => ['/admin/ai/stats', 'Thống kê AI', 'fa-solid fa-chart-line'],
    'access'       => ['/admin/access', 'Phân quyền', 'fa-solid fa-shield-halved'],
    'settings'     => ['/admin/settings', 'Cài đặt', 'fa-solid fa-gear'],
];
// Nhóm menu để sidebar gọn và dễ đọc
$menuGroups = [
    'Quản lý'     => ['dashboard', 'tasks', 'homepage', 'students', 'grades', 'classes', 'timetable', 'attendance'],
    'Kiểm tra'     => ['contests', 'submissions', 'exams', 'dmoj', 'questions'],
    'Tài liệu'     => ['lessons', 'posts', 'certificates'],
    'AI & Hệ thống'=> ['ai_chat', 'ai', 'ai_stats', 'access', 'settings'],
];
$current = basename(parse_url($_SERVER['REQUEST_URI'] ?? '/admin', PHP_URL_PATH) ?: 'admin');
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
    <link rel="stylesheet" href="/assets/css/hub.css">
</head>
<body class="hub admin">
<div class="admin-shell">
    <aside class="admin-side">
        <a class="hub-brand" href="/" style="padding:0 8px 18px">
            <span class="mark">MH</span><span>Hub Admin</span>
        </a>
        <nav class="admin-nav">
            <?php foreach ($menuGroups as $groupLabel => $keys): ?>
                <div class="admin-nav-label"><?= e($groupLabel) ?></div>
                <?php foreach ($keys as $key): ?>
                    <?php [$href, $label, $icon] = $menu[$key]; ?>
                    <?php
                    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
                    if ($href === '/admin') {
                        $isActive = $path === '/admin' || $path === '/admin/';
                    } elseif ($href === '/admin/ai') {
                        $isActive = $path === '/admin/ai';
                    } else {
                        $isActive = str_starts_with($path, $href);
                    }
                    ?>
                    <a href="<?= $href ?>" class="<?= $isActive ? 'active' : '' ?>">
                        <i class="<?= $icon ?>"></i><span><?= $label ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>
        <div class="admin-side-foot">
            <a href="/" target="_blank"><i class="fa-solid fa-arrow-up-right-from-square"></i> Xem trang công khai</a>
            <a href="/admin/logout"><i class="fa-solid fa-right-from-bracket"></i> Đăng xuất</a>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-top">
            <div>
                <div class="small muted">Xin chào,</div>
                <b><?= e($user['full_name'] ?: $user['username']) ?></b>
            </div>
            <div class="flex gap-8 items-center">
                <a class="btn btn-ghost btn-sm" href="/admin/submissions">
                    <i class="fa-solid fa-inbox"></i> Bài chờ chấm
                    <?php
                    $ungraded = (int) Database::scalar('SELECT COUNT(*) FROM submissions WHERE score IS NULL', [], 0);
                    if ($ungraded > 0): ?>
                        <span class="tag tag-red"><?= $ungraded ?></span>
                    <?php endif; ?>
                </a>
            </div>
        </header>

        <div class="admin-body">
            <?php if (!empty($_SESSION['flash'])): ?>
                <?php foreach ($_SESSION['flash'] as $flash): ?>
                    <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
                <?php endforeach; ?>
                <?php unset($_SESSION['flash']); ?>
            <?php endif; ?>

            <?= $content ?>
        </div>
    </div>
</div>
</body>
</html>
