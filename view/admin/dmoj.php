<?php
/**
 * @var string $siteUrl @var bool $available @var bool $up @var array $stats
 * @var array $processes @var array $judges @var array $contests @var array $problems
 * @var array $recent @var array $board @var array $daily
 */
$procLabel = [
    'site'    => 'Django site',
    'bridged' => 'Bridged',
    'judge'   => 'Judge server',
    'celery'  => 'Celery worker',
    'events'  => 'Event daemon (realtime)',
];
$maxDay = 1;
foreach ($daily as $d) {
    $maxDay = max($maxDay, (int) $d['submissions']);
}
?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Máy chủ DMOJ</h1>
        <p class="muted small mb-0">
            Hệ thống chấm code chạy riêng tại <code><?= e($siteUrl) ?></code>
            · hub chỉ đọc dữ liệu và điều khiển tiến trình
        </p>
    </div>
    <div class="flex gap-8 wrap">
        <a class="btn btn-ghost btn-sm" href="<?= e($siteUrl) ?>/admin/" target="_blank">
            <i class="fa-solid fa-gear"></i> Admin DMOJ
        </a>
        <a class="btn btn-primary btn-sm" href="<?= e($siteUrl) ?>" target="_blank">
            <i class="fa-solid fa-arrow-up-right-from-square"></i> Mở DMOJ
        </a>
    </div>
</div>

<!-- Trạng thái & điều khiển -->
<div class="grid" style="grid-template-columns:1fr 1fr;align-items:start;margin-bottom:24px">
    <div class="card">
        <div class="flex spread items-center wrap gap-12 mb-16">
            <div class="flex gap-12 items-center">
                <div class="stat-icon <?= $up ? 'tone-green' : 'tone-red' ?>">
                    <i class="fa-solid <?= $up ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                </div>
                <div>
                    <b>DMOJ site <?= $up ? 'đang chạy' : 'đang tắt' ?></b>
                    <div class="small muted mono"><?= e($siteUrl) ?></div>
                </div>
            </div>
            <span class="tag <?= $available ? 'tag-green' : 'tag-red' ?>">
                <?= $available ? 'Đọc được DB' : 'Không kết nối DB' ?>
            </span>
        </div>

        <div class="flex gap-8 wrap">
            <form method="post" action="/admin/dmoj/start">
                <?= Security::csrfField() ?>
                <button class="btn btn-primary" type="submit" <?= $up ? 'disabled' : '' ?>>
                    <i class="fa-solid fa-play"></i> Bật máy chủ
                </button>
            </form>
            <form method="post" action="/admin/dmoj/stop"
                  onsubmit="return confirm('Dừng toàn bộ DMOJ? Học sinh sẽ không nộp bài được.')">
                <?= Security::csrfField() ?>
                <button class="btn btn-ghost" type="submit" <?= $up ? '' : 'disabled' ?>>
                    <i class="fa-solid fa-stop"></i> Dừng
                </button>
            </form>
        </div>

        <div style="border-top:1px solid var(--line);margin-top:16px;padding-top:14px">
            <div class="small muted mb-8">Tiến trình</div>
            <?php foreach ($processes as $key => $proc): ?>
                <div class="flex spread small" style="padding:5px 0">
                    <span><?= e($procLabel[$key] ?? $key) ?></span>
                    <span class="tag <?= $proc['running'] ? 'tag-green' : 'tag-red' ?>">
                        <?= $proc['running'] ? 'Đang chạy' : 'Dừng' ?>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <h2 style="font-size:15px;margin:0 0 14px">Máy chấm (judge)</h2>
        <?php if (!$judges): ?>
            <p class="small muted mb-0">Chưa có judge nào kết nối.</p>
        <?php else: ?>
            <?php foreach ($judges as $judge): ?>
                <div class="flex spread items-center small"
                     style="padding:8px 0;border-bottom:1px dashed var(--line)">
                    <div>
                        <b class="mono"><?= e($judge['name']) ?></b>
                        <div class="muted"><?= e((string) ($judge['last_ip'] ?: '—')) ?></div>
                    </div>
                    <div class="text-right">
                        <?php if (!empty($judge['effective_online'])): ?>
                            <span class="tag tag-green">Online</span>
                        <?php else: ?>
                            <span class="tag tag-red">Offline</span>
                        <?php endif; ?>
                        <div class="muted">load <?= $judge['load'] !== null ? round((float) $judge['load'], 2) : '—' ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="mt-16" style="border-top:1px solid var(--line);padding-top:14px">
            <div class="flex gap-8 wrap">
                <form method="post" action="/admin/dmoj/sync">
                    <?= Security::csrfField() ?>
                    <button class="btn btn-ghost btn-sm" type="submit" <?= $available ? '' : 'disabled' ?>>
                        <i class="fa-solid fa-rotate"></i> Đồng bộ bài
                    </button>
                </form>
                <form method="post" action="/admin/dmoj/sync-users"
                      onsubmit="return confirm('Tạo/cập nhật tài khoản DMOJ cho toàn bộ học sinh?')">
                    <?= Security::csrfField() ?>
                    <button class="btn btn-ghost btn-sm" type="submit" <?= $available ? '' : 'disabled' ?>>
                        <i class="fa-solid fa-users-gear"></i> Đồng bộ tài khoản
                    </button>
                </form>
            </div>
            <p class="small muted mt-8 mb-0">
                Đồng bộ tài khoản đặt mật khẩu tạm dạng <code>Hub@&lt;mã học sinh&gt;</code>.
            </p>
        </div>
    </div>
</div>

<!-- Số liệu -->
<div class="grid grid-4 mb-24">
    <?php
    $cards = [
        ['Bài tập', $stats['problems'], 'fa-solid fa-code', 'brand', $siteUrl . '/problems/'],
        ['Học sinh', $stats['users'], 'fa-solid fa-user-graduate', 'green', $siteUrl . '/users/'],
        ['Lượt nộp', $stats['submissions'], 'fa-solid fa-paper-plane', 'amber', $siteUrl . '/submissions/'],
        ['Accepted', $stats['accepted'], 'fa-solid fa-circle-check', 'green', $siteUrl . '/submissions/?status=AC'],
    ];
    foreach ($cards as [$label, $value, $icon, $tone, $link]):
    ?>
        <a class="card card-hover stat-card" href="<?= e($link) ?>" target="_blank" style="color:inherit">
            <div class="stat-icon tone-<?= $tone ?>"><i class="<?= $icon ?>"></i></div>
            <div class="stat-value"><?= (int) $value ?></div>
            <div class="stat-label"><?= e($label) ?></div>
        </a>
    <?php endforeach; ?>
</div>

<!-- Hoạt động theo ngày -->
<?php if ($daily): ?>
<div class="card mb-24">
    <h2 style="font-size:15px;margin:0 0 14px">Lượt nộp 14 ngày gần nhất</h2>
    <div class="usage-chart">
        <?php foreach ($daily as $day): ?>
            <?php
            $h = (int) round(((int) $day['submissions']) / $maxDay * 100);
            $label = date('d/m', strtotime((string) $day['day']));
            ?>
            <div class="usage-bar"
                 title="<?= e($label) ?>: <?= (int) $day['submissions'] ?> lượt, <?= (int) $day['accepted'] ?> AC">
                <div class="usage-bar-fill" style="height:<?= max(2, $h) ?>%"></div>
                <span><?= e($label) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="grid grid-2 mb-24">
    <!-- Bài nộp gần đây -->
    <div class="card">
        <div class="flex spread items-center mb-16">
            <h2 style="font-size:15px;margin:0">Bài nộp gần đây</h2>
            <a class="small" href="<?= e($siteUrl) ?>/submissions/" target="_blank">Tất cả</a>
        </div>
        <?php if (!$recent): ?>
            <p class="small muted mb-0">Chưa có bài nộp.</p>
        <?php else: ?>
            <?php foreach ($recent as $row): ?>
                <div class="flex spread items-center gap-8 small"
                     style="padding:7px 0;border-bottom:1px solid var(--line)">
                    <div style="min-width:0">
                        <b><?= e($row['full_name'] ?: $row['username'] ?: 'Ẩn danh') ?></b>
                        <span class="muted mono">· <?= e((string) $row['code']) ?></span>
                    </div>
                    <span class="verdict verdict-<?= e((string) $row['result']) ?>">
                        <?= e((string) ($row['result'] ?: '…')) ?>
                    </span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Bảng xếp hạng -->
    <div class="card">
        <div class="flex spread items-center mb-16">
            <h2 style="font-size:15px;margin:0">Dẫn đầu</h2>
            <a class="small" href="<?= e($siteUrl) ?>/users/" target="_blank">Xem trên DMOJ</a>
        </div>
        <?php if (!$board): ?>
            <p class="small muted mb-0">Chưa có ai giải bài.</p>
        <?php else: ?>
            <?php foreach ($board as $i => $row): ?>
                <div class="flex spread items-center gap-8 small"
                     style="padding:7px 0;border-bottom:1px solid var(--line)">
                    <span style="width:18px;text-align:right" class="muted"><?= $i + 1 ?></span>
                    <b style="flex:1"><?= e($row['full_name'] ?: $row['username']) ?></b>
                    <span class="tag tag-green"><?= (int) $row['solved'] ?> bài</span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($contests): ?>
<div class="card">
    <div class="flex spread items-center mb-16">
        <h2 style="font-size:15px;margin:0">Cuộc thi trên DMOJ</h2>
        <a class="small" href="<?= e($siteUrl) ?>/contests/" target="_blank">Quản lý trên DMOJ</a>
    </div>
    <div class="table-wrap" style="border:0">
        <table class="hub-table" style="font-size:13px">
            <thead><tr><th>Cuộc thi</th><th>Bắt đầu</th><th>Kết thúc</th><th class="text-right">Tham gia</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($contests as $c): ?>
                    <tr>
                        <td><b><?= e($c['name']) ?></b><div class="small muted mono"><?= e($c['key']) ?></div></td>
                        <td class="small nowrap"><?= vn_date($c['start_time']) ?></td>
                        <td class="small nowrap"><?= vn_date($c['end_time']) ?></td>
                        <td class="text-right"><?= (int) $c['participants'] ?></td>
                        <td class="text-right">
                            <a class="small" href="<?= e($siteUrl) ?>/contest/<?= e($c['key']) ?>" target="_blank">Mở</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
