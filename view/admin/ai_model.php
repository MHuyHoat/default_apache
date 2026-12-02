<?php
/** @var string $name @var ?array $detail @var ?array $modelUsage @var ?array $db @var bool $alive */
$d = $detail['details'] ?? [];
$caps = $detail['capabilities'] ?? [];
$mi = $detail['model_info'] ?? [];

// Context / embedding length nằm trong model_info với key động "<family>.context_length"
$ctxLen = 0;
$embLen = 0;
foreach ($mi as $key => $value) {
    if (str_ends_with($key, '.context_length')) {
        $ctxLen = (int) $value;
    }
    if (str_ends_with($key, '.embedding_length')) {
        $embLen = (int) $value;
    }
}
?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <a class="small muted" href="/admin/ai">&larr; Cấu hình AI</a>
        <h1 style="font-size:22px;margin:8px 0 4px" class="mono"><?= e($name) ?></h1>
        <p class="muted small mb-0">Dữ liệu đọc trực tiếp từ <code>POST /api/show</code> của Ollama</p>
    </div>
    <div class="flex gap-8">
        <a class="btn btn-ghost btn-sm" href="/ai" target="_blank"><i class="fa-solid fa-comments"></i> Thử model</a>
    </div>
</div>

<?php if (!$alive): ?>
    <div class="flash flash-error">Ollama chưa chạy nên không đọc được thông tin model.</div>
<?php elseif (!$detail): ?>
    <div class="flash flash-error">Không tìm thấy model <b><?= e($name) ?></b>.</div>
<?php else: ?>

<div class="grid grid-4 mb-24">
    <div class="card">
        <div class="small muted">Tham số</div>
        <div style="font-size:20px;font-weight:800"><?= e($d['parameter_size'] ?? '—') ?></div>
    </div>
    <div class="card">
        <div class="small muted">Lượng tử hoá</div>
        <div style="font-size:20px;font-weight:800"><?= e($d['quantization_level'] ?? '—') ?></div>
    </div>
    <div class="card">
        <div class="small muted">Context</div>
        <div style="font-size:20px;font-weight:800">
            <?= $ctxLen > 0 ? number_format($ctxLen, 0, ',', '.') : '—' ?>
        </div>
    </div>
    <div class="card">
        <div class="small muted">Họ model</div>
        <div style="font-size:20px;font-weight:800"><?= e($d['family'] ?? '—') ?></div>
    </div>
</div>

<div class="grid grid-2 mb-24">
    <div class="card">
        <h2 style="font-size:15px;margin:0 0 14px">Thông tin</h2>
        <div class="flex spread small" style="padding:7px 0;border-bottom:1px dashed var(--line)">
            <span class="muted">Định dạng</span><b><?= e($d['format'] ?? '—') ?></b>
        </div>
        <div class="flex spread small" style="padding:7px 0;border-bottom:1px dashed var(--line)">
            <span class="muted">Parent model</span><b class="mono"><?= e($d['parent_model'] ?: '—') ?></b>
        </div>
        <div class="flex spread small" style="padding:7px 0;border-bottom:1px dashed var(--line)">
            <span class="muted">Embedding length</span><b><?= $embLen > 0 ? number_format($embLen, 0, ',', '.') : '—' ?></b>
        </div>
        <div class="flex spread small" style="padding:7px 0;border-bottom:1px dashed var(--line)">
            <span class="muted">Cập nhật</span><b><?= vn_date($detail['modified_at'] ?? null) ?></b>
        </div>
        <div class="flex spread small" style="padding:7px 0">
            <span class="muted">Khả năng</span>
            <span class="flex gap-8 wrap">
                <?php foreach ($caps as $cap): ?>
                    <span class="tag tag-brand"><?= e($cap) ?></span>
                <?php endforeach; ?>
                <?php if (!$caps): ?><span class="muted">—</span><?php endif; ?>
            </span>
        </div>
    </div>

    <div class="card">
        <h2 style="font-size:15px;margin:0 0 14px">Sử dụng 30 ngày (Ollama Cloud)</h2>
        <?php if ($modelUsage): ?>
            <div class="flex spread small" style="padding:7px 0;border-bottom:1px dashed var(--line)">
                <span class="muted">Request</span><b><?= number_format($modelUsage['requests'], 0, ',', '.') ?></b>
            </div>
            <div class="flex spread small" style="padding:7px 0;border-bottom:1px dashed var(--line)">
                <span class="muted">Input tokens</span><b><?= number_format($modelUsage['input'], 0, ',', '.') ?></b>
            </div>
            <div class="flex spread small" style="padding:7px 0;border-bottom:1px dashed var(--line)">
                <span class="muted">Cached input</span><b><?= number_format($modelUsage['cached_input'], 0, ',', '.') ?></b>
            </div>
            <div class="flex spread small" style="padding:7px 0;border-bottom:1px dashed var(--line)">
                <span class="muted">Output tokens</span><b><?= number_format($modelUsage['output'], 0, ',', '.') ?></b>
            </div>
            <div class="flex spread small" style="padding:7px 0">
                <span class="muted">Chi phí</span>
                <b style="color:var(--brand)">$<?= number_format($modelUsage['usd'], 4) ?></b>
            </div>
        <?php else: ?>
            <p class="small muted mb-0">Chưa có lượt sử dụng model này trong 30 ngày.</p>
        <?php endif; ?>

        <?php if ($db): ?>
            <div class="mt-16" style="border-top:1px solid var(--line);padding-top:12px">
                <div class="small muted mb-8">Giá tính nội bộ (USD / 1k token)</div>
                <div class="flex gap-16 small">
                    <span>Vào: <b><?= e((string) $db['price_in_per_1k']) ?></b></span>
                    <span>Ra: <b><?= e((string) $db['price_out_per_1k']) ?></b></span>
                    <span>Trạng thái: <b><?= (int) $db['is_enabled'] === 1 ? 'Bật' : 'Tắt' ?></b></span>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($detail['parameters'])): ?>
    <div class="card">
        <h2 style="font-size:15px;margin:0 0 12px">Tham số mặc định</h2>
        <pre class="output"><?= e($detail['parameters']) ?></pre>
    </div>
<?php endif; ?>

<?php endif; ?>
