<?php
/** @var string $siteUrl @var bool $up @var array $stats @var array $matrix
 *  @var array $recent @var array $board @var array $topics */
$resultLabel = [
    'AC' => 'AC', 'WA' => 'WA', 'TLE' => 'TLE', 'MLE' => 'MLE',
    'RTE' => 'RTE', 'CE' => 'CE', 'IR' => 'IR', 'IE' => 'IE', 'OLE' => 'OLE',
];
?>

<section class="hub-hero" style="padding:44px 0 36px">
    <div class="hub-wrap hub-hero-inner">
        <div>
            <span class="eyebrow"><i class="fa-solid fa-code"></i> Luyện code trên DMOJ</span>
            <h1>Chấm bài bằng <span style="color:var(--brand)">DMOJ judge-server</span></h1>
            <p class="lead">
                Toàn bộ <b><?= (int) $stats['problems'] ?></b> bài tập chạy trên hệ thống
                <b>DMOJ</b> — máy chấm mã nguồn mở chính thức của dmoj.ca.
                Viết code Python, C++ hoặc C, hệ thống tự chấm và trả kết quả từng test ngay lập tức.
            </p>

            <div class="flex gap-12 wrap" style="align-items:center">
                <?php if ($up): ?>
                    <a class="btn btn-primary" style="font-size:15px;padding:13px 22px"
                       href="<?= e($siteUrl) ?>/problems/">
                        <i class="fa-solid fa-arrow-up-right-from-square"></i>
                        Vào luyện code ngay
                    </a>
                <?php else: ?>
                    <span class="btn btn-ghost" style="cursor:not-allowed;opacity:.65">
                        <i class="fa-solid fa-plug-circle-xmark"></i> Máy chủ đang tắt
                    </span>
                <?php endif; ?>
                <a class="btn btn-ghost" href="<?= e($siteUrl) ?>/contests/">
                    <i class="fa-solid fa-trophy"></i> Cuộc thi
                </a>
                <a class="btn btn-ghost" href="/dmoj/leaderboard">
                    <i class="fa-solid fa-ranking-star"></i> Xếp hạng
                </a>
            </div>

            <p class="small muted mt-16" style="margin-bottom:0">
                <?php if ($up): ?>
                    <span class="tag tag-green"><i class="fa-solid fa-circle"></i> Máy chấm trực tuyến</span>
                <?php else: ?>
                    <span class="tag tag-red"><i class="fa-solid fa-circle"></i> Máy chấm đang tắt</span>
                    — giáo viên bật tại trang quản trị.
                <?php endif; ?>
                <span style="margin-left:8px">Hệ thống DMOJ chạy riêng, không phải một phần của hub.</span>
            </p>
        </div>

        <div class="hero-card">
            <h3>Hoạt động trên DMOJ</h3>
            <div class="stat-row"><span>Bài tập công khai</span><b><?= (int) $stats['problems'] ?></b></div>
            <div class="stat-row"><span>Học sinh đã đăng ký</span><b><?= (int) $stats['users'] ?></b></div>
            <div class="stat-row"><span>Lượt nộp bài</span><b><?= (int) $stats['submissions'] ?></b></div>
            <div class="stat-row"><span>Lượt Accepted</span><b><?= (int) $stats['accepted'] ?></b></div>
            <div class="stat-row"><span>Cuộc thi</span><b><?= (int) $stats['contests'] ?></b></div>
            <div class="stat-row"><span>Máy chấm đang bật</span><b><?= (int) $stats['judges'] ?></b></div>
        </div>
    </div>
</section>

<?php if (!$up): ?>
<div class="hub-wrap" style="padding-top:20px">
    <div class="flash flash-error">
        <b>Máy chủ DMOJ hiện không phản hồi.</b>
        Học sinh vẫn xem được thông tin bài tập dưới đây, nhưng chưa nộp bài được.
        Giáo viên có thể bật lại tại <a href="/admin/dmoj">trang quản trị DMOJ</a>.
    </div>
</div>
<?php endif; ?>

<section class="hub-section tight">
    <div class="hub-wrap">
        <div class="section-head">
            <div>
                <h2>Phân loại bài theo chủ đề</h2>
                <p>Chọn chủ đề rồi sang DMOJ để làm bài.</p>
            </div>
        </div>

        <?php if (!$matrix): ?>
            <div class="card empty"><i class="fa-solid fa-code"></i><p>Chưa có bài tập.</p></div>
        <?php else: ?>
            <div class="grid grid-3">
                <?php foreach ($matrix as $row): ?>
                    <a class="card card-hover" style="color:inherit"
                       href="<?= e($siteUrl) ?>/problems/?category=<?= urlencode($row['topic']) ?>">
                        <div class="flex spread items-center mb-8">
                            <b><?= e($row['topic'] ?: 'Khác') ?></b>
                            <span class="tag tag-brand"><?= (int) $row['total'] ?> bài</span>
                        </div>
                        <div class="small muted">
                            <span style="color:var(--green)"><?= (int) $row['easy'] ?> dễ</span> ·
                            <span style="color:var(--amber)"><?= (int) $row['medium'] ?> TB</span> ·
                            <span style="color:var(--red)"><?= (int) $row['hard'] ?> khó</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<div class="hub-section tight">
    <div class="hub-wrap">
        <div class="grid grid-2">
            <div>
                <div class="section-head"><div><h2>Bài nộp gần đây</h2></div></div>
                <?php if (!$recent): ?>
                    <div class="card empty"><i class="fa-solid fa-paper-plane"></i>
                        <p>Chưa có bài nộp nào.</p></div>
                <?php else: ?>
                    <div class="card" style="padding:8px 0">
                        <?php foreach ($recent as $row): ?>
                            <div class="flex spread items-center gap-12"
                                 style="padding:10px 18px;border-bottom:1px solid var(--line)">
                                <div style="min-width:0">
                                    <b class="small"><?= e($row['full_name'] ?: $row['username'] ?: 'Ẩn danh') ?></b>
                                    <div class="small muted mono"><?= e((string) $row['code']) ?></div>
                                </div>
                                <span class="verdict verdict-<?= e((string) $row['result']) ?>">
                                    <?= e((string) ($row['result'] ?: '—')) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div>
                <div class="section-head">
                    <div><h2>Dẫn đầu</h2></div>
                    <a class="btn btn-ghost btn-sm" href="/dmoj/leaderboard">Xem tất cả</a>
                </div>
                <?php if (!$board): ?>
                    <div class="card empty"><i class="fa-solid fa-ranking-star"></i>
                        <p>Chưa có ai giải bài.</p></div>
                <?php else: ?>
                    <div class="card" style="padding:8px 0">
                        <?php foreach ($board as $i => $row): ?>
                            <div class="flex spread items-center gap-12"
                                 style="padding:10px 18px;border-bottom:1px solid var(--line)">
                                <div class="flex gap-12 items-center">
                                    <span class="muted" style="width:20px;text-align:right"><?= $i + 1 ?></span>
                                    <b class="small"><?= e($row['full_name'] ?: $row['username']) ?></b>
                                </div>
                                <span class="tag tag-green"><?= (int) $row['solved'] ?> bài</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<section class="hub-section tight">
    <div class="hub-wrap">
        <div class="card" style="background:linear-gradient(135deg,#fff 0%,#f5f3ff 100%);border-color:#e0e7ff">
            <div class="flex spread items-center wrap gap-16">
                <div>
                    <h2 style="font-size:17px;margin:0 0 6px">Lần đầu vào luyện code?</h2>
                    <p class="small muted" style="margin:0">
                        Dùng tài khoản giáo viên cấp để đăng nhập trên DMOJ.
                        Giáo viên có thể đồng bộ tài khoản từ hub sang DMOJ tại
                        <a href="/admin/dmoj">trang quản trị</a>.
                    </p>
                </div>
                <a class="btn btn-primary" href="<?= e($siteUrl) ?>/accounts/login/">
                    <i class="fa-solid fa-arrow-right-to-bracket"></i> Đăng nhập DMOJ
                </a>
            </div>
        </div>
    </div>
</section>
