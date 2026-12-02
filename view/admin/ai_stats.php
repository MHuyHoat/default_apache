<?php
/**
 * @var bool $alive @var string $range @var ?array $account @var ?array $balance
 * @var ?array $usage @var array $stats @var array $recent
 */
$ranges = ['24h' => '24 giờ', '7d' => '7 ngày', '30d' => '30 ngày', '90d' => '90 ngày'];
$usedPct = 0;
if ($balance && $balance['allowance'] > 0) {
    $usedPct = min(100, round($balance['used'] / $balance['allowance'] * 100, 1));
}
$maxBucket = 0.0001;
foreach ($usage['buckets'] ?? [] as $b) {
    $maxBucket = max($maxBucket, (float) ($b['usage_usd'] ?? 0));
}
?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <a class="small muted" href="/admin/ai">&larr; Cấu hình AI</a>
        <h1 style="font-size:22px;margin:8px 0 4px">Thống kê AI</h1>
        <p class="muted small mb-0">Số liệu lấy trực tiếp từ tài khoản Ollama Cloud — không phải số ước tính</p>
    </div>
    <div class="flex gap-4 wrap">
        <?php foreach ($ranges as $key => $label): ?>
            <a class="btn btn-sm <?= $range === $key ? 'btn-primary' : 'btn-ghost' ?>"
               href="/admin/ai/stats?range=<?= $key ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
</div>

<?php if (!$alive): ?>
    <div class="flash flash-error">Ollama chưa chạy nên không đọc được số liệu.</div>
<?php else: ?>

<!-- Số dư + tài khoản -->
<div class="grid grid-3 mb-24">
    <div class="card">
        <div class="small muted mb-8">Tín dụng còn lại</div>
        <?php if ($balance): ?>
            <div style="font-size:26px;font-weight:800;letter-spacing:-.02em">
                $<?= number_format($balance['included_balance'], 2) ?>
                <span class="muted" style="font-size:14px;font-weight:600">/ $<?= number_format($balance['allowance'], 0) ?></span>
            </div>
            <div class="credit-bar mt-8"><div style="width:<?= 100 - $usedPct ?>%"></div></div>
            <div class="small muted mt-8">
                Đã dùng $<?= number_format($balance['used'], 2) ?> (<?= $usedPct ?>%)
                · mua thêm $<?= number_format($balance['purchased'], 2) ?>
            </div>
        <?php else: ?>
            <p class="small muted mb-0">Chưa đăng nhập Ollama Cloud.</p>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="small muted mb-8">Chi phí · <?= e($ranges[$range]) ?></div>
        <div style="font-size:26px;font-weight:800;letter-spacing:-.02em;color:var(--brand)">
            $<?= number_format((float) ($usage['totals']['usd'] ?? 0), 4) ?>
        </div>
        <div class="small muted mt-8">
            <?= number_format((int) ($usage['totals']['requests'] ?? 0), 0, ',', '.') ?> request
        </div>
    </div>

    <div class="card">
        <div class="small muted mb-8">Token · <?= e($ranges[$range]) ?></div>
        <div style="font-size:22px;font-weight:800">
            <?= number_format((int) ($usage['totals']['input'] ?? 0) + (int) ($usage['totals']['output'] ?? 0), 0, ',', '.') ?>
        </div>
        <div class="small muted mt-8">
            Vào <?= number_format((int) ($usage['totals']['input'] ?? 0), 0, ',', '.') ?>
            (<?= number_format((int) ($usage['totals']['cached_input'] ?? 0), 0, ',', '.') ?> cached)
            · Ra <?= number_format((int) ($usage['totals']['output'] ?? 0), 0, ',', '.') ?>
        </div>
    </div>
</div>

<!-- Biểu đồ theo ngày/giờ -->
<div class="card mb-24">
    <div class="flex spread items-center mb-16 wrap gap-8">
        <h2 style="font-size:15px;margin:0">Chi phí theo <?= $range === '24h' ? 'giờ' : 'ngày' ?></h2>
        <?php if (!empty($usage['from'])): ?>
            <span class="small muted">
                <?= vn_date($usage['from'], 'd/m/Y H:i') ?> → <?= vn_date($usage['until'], 'd/m/Y H:i') ?>
            </span>
        <?php endif; ?>
    </div>

    <?php if (empty($usage['buckets'])): ?>
        <p class="small muted mb-0">Không có dữ liệu trong khoảng này.</p>
    <?php else: ?>
        <div class="usage-chart">
            <?php foreach ($usage['buckets'] as $bucket): ?>
                <?php
                $usd  = (float) ($bucket['usage_usd'] ?? 0);
                $h    = $maxBucket > 0 ? max(2, round($usd / $maxBucket * 100)) : 2;
                $ts   = strtotime((string) ($bucket['from'] ?? ''));
                $label = $range === '24h' ? date('H', $ts) : date('d/m', $ts);
                ?>
                <div class="usage-bar" title="<?= e($label) ?>: $<?= number_format($usd, 4) ?> · <?= (int) ($bucket['request_count'] ?? 0) ?> request">
                    <div class="usage-bar-fill" style="height:<?= $h ?>%"></div>
                    <span><?= e($label) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Theo model -->
<div class="card mb-24">
    <h2 style="font-size:15px;margin:0 0 14px">Theo model · <?= e($ranges[$range]) ?></h2>
    <?php if (empty($usage['by_model'])): ?>
        <p class="small muted mb-0">Không có dữ liệu.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="hub-table" style="font-size:13px">
                <thead>
                    <tr>
                        <th>Model</th>
                        <th class="text-right">Request</th>
                        <th class="text-right">Input</th>
                        <th class="text-right">Cached</th>
                        <th class="text-right">Output</th>
                        <th class="text-right">USD</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usage['by_model'] as $m): ?>
                        <tr>
                            <td class="mono" style="font-size:12px"><?= e($m['model']) ?></td>
                            <td class="text-right"><?= number_format($m['requests'], 0, ',', '.') ?></td>
                            <td class="text-right"><?= number_format($m['input'], 0, ',', '.') ?></td>
                            <td class="text-right muted"><?= number_format($m['cached_input'], 0, ',', '.') ?></td>
                            <td class="text-right"><?= number_format($m['output'], 0, ',', '.') ?></td>
                            <td class="text-right"><b>$<?= number_format($m['usd'], 4) ?></b></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php endif; ?>

<!-- Số liệu nội bộ hub (do hub tự ghi) -->
<div class="grid grid-2 mb-24">
    <div class="card">
        <h2 style="font-size:15px;margin:0 0 14px">Kho tri thức</h2>
        <div class="flex spread" style="padding:8px 0;border-bottom:1px dashed var(--line)">
            <span class="muted small">Tài liệu</span><b><?= (int) $stats['documents'] ?></b>
        </div>
        <div class="flex spread" style="padding:8px 0;border-bottom:1px dashed var(--line)">
            <span class="muted small">Chunk (vector)</span><b><?= (int) $stats['chunks'] ?></b>
        </div>
        <div class="flex spread" style="padding:8px 0;border-bottom:1px dashed var(--line)">
            <span class="muted small">Thực thể đồ thị</span><b><?= (int) $stats['entities'] ?></b>
        </div>
        <div class="flex spread" style="padding:8px 0">
            <span class="muted small">Quan hệ</span><b><?= (int) $stats['relations'] ?></b>
        </div>
    </div>

    <div class="card">
        <h2 style="font-size:15px;margin:0 0 14px">Hội thoại trong hub</h2>
        <div class="flex spread" style="padding:8px 0;border-bottom:1px dashed var(--line)">
            <span class="muted small">Hôm nay</span>
            <b><?= number_format((int) ($stats['today']['total_tokens'] ?? 0), 0, ',', '.') ?> token</b>
        </div>
        <div class="flex spread" style="padding:8px 0;border-bottom:1px dashed var(--line)">
            <span class="muted small">Tháng này</span>
            <b><?= number_format((int) ($stats['month']['total_tokens'] ?? 0), 0, ',', '.') ?> token</b>
        </div>
        <div class="flex spread" style="padding:8px 0;border-bottom:1px dashed var(--line)">
            <span class="muted small">Tổng cộng</span>
            <b><?= number_format((int) ($stats['all_time']['total_tokens'] ?? 0), 0, ',', '.') ?> token</b>
        </div>
        <div class="flex spread" style="padding:8px 0">
            <span class="muted small">Chi phí nội bộ ước tính</span>
            <b>$<?= number_format((float) ($stats['all_time']['cost_usd'] ?? 0), 4) ?></b>
        </div>
    </div>
</div>

<!-- Lịch sử hỏi -->
<div class="card">
    <h2 style="font-size:15px;margin:0 0 14px">Lượt hỏi gần đây (lưu trong hub)</h2>
    <?php if (!$recent): ?>
        <p class="small muted mb-0">Chưa có lượt hỏi nào.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="hub-table" style="font-size:13px">
                <thead><tr><th>Thời gian</th><th>Model</th><th class="text-right">Token</th><th class="text-right">ms</th></tr></thead>
                <tbody>
                    <?php foreach ($recent as $row): ?>
                        <tr>
                            <td class="small nowrap"><?= vn_date($row['created_at']) ?></td>
                            <td class="mono" style="font-size:12px"><?= e($row['model']) ?></td>
                            <td class="text-right"><?= (int) $row['total_tokens'] ?></td>
                            <td class="text-right"><?= (int) $row['duration_ms'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
