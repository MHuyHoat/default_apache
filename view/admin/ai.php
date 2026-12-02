<?php
/**
 * @var bool $alive
 * @var ?array $account
 * @var ?array $balance
 * @var ?array $usage
 * @var array $models
 * @var array $stats
 * @var array $docs
 * @var string $host
 * @var string $default
 */
$planLabel = ['pro' => 'Pro', 'free' => 'Free', 'team' => 'Team'][$account['plan'] ?? 'free'] ?? 'Free';
$usedPct = 0;
if ($balance && $balance['allowance'] > 0) {
    $usedPct = min(100, round($balance['used'] / $balance['allowance'] * 100, 1));
}
?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Cấu hình AI</h1>
        <p class="muted small mb-0">Model lấy trực tiếp từ Ollama · số dư và mức sử dụng lấy từ tài khoản Ollama Cloud</p>
    </div>
    <div class="flex gap-8 wrap">
        <a class="btn btn-ghost btn-sm" href="/admin/ai/stats"><i class="fa-solid fa-chart-line"></i> Thống kê chi tiết</a>
        <a class="btn btn-primary btn-sm" href="/ai" target="_blank"><i class="fa-solid fa-comments"></i> Mở trợ lý</a>
    </div>
</div>

<!-- Trạng thái service + tài khoản -->
<div class="grid" style="grid-template-columns:1fr 1fr;align-items:start;margin-bottom:24px">
    <div class="card">
        <div class="flex spread items-center wrap gap-12">
            <div class="flex gap-12 items-center">
                <div class="stat-icon <?= $alive ? 'tone-green' : 'tone-red' ?>">
                    <i class="fa-solid <?= $alive ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                </div>
                <div>
                    <b>Ollama <?= $alive ? 'đang chạy' : 'đang tắt' ?></b>
                    <div class="small muted mono"><?= e($host) ?></div>
                </div>
            </div>
            <div class="flex gap-8 wrap">
                <form method="post" action="/admin/ai/service">
                    <?= Security::csrfField() ?>
                    <input type="hidden" name="action" value="start">
                    <button class="btn btn-primary btn-sm" type="submit" <?= $alive ? 'disabled' : '' ?>>
                        <i class="fa-solid fa-play"></i> Bật
                    </button>
                </form>
                <form method="post" action="/admin/ai/service" onsubmit="return confirm('Dừng Ollama?')">
                    <?= Security::csrfField() ?>
                    <input type="hidden" name="action" value="stop">
                    <button class="btn btn-ghost btn-sm" type="submit" <?= $alive ? '' : 'disabled' ?>>
                        <i class="fa-solid fa-stop"></i> Dừng
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <?php if ($account): ?>
            <div class="flex spread items-center wrap gap-12 mb-16">
                <div class="flex gap-12 items-center">
                    <div class="stat-icon tone-brand" style="border-radius:50%">
                        <i class="fa-solid fa-user"></i>
                    </div>
                    <div>
                        <b><?= e($account['name']) ?></b>
                        <div class="small muted"><?= e($account['email']) ?></div>
                    </div>
                </div>
                <span class="tag tag-brand" style="font-size:12px"><?= e($planLabel) ?> plan</span>
            </div>

            <?php if ($balance): ?>
                <div class="flex spread small mb-8">
                    <span class="muted">Tín dụng còn lại</span>
                    <b>$<?= number_format($balance['included_balance'], 5) ?>
                       <span class="muted">/ $<?= number_format($balance['allowance'], 2) ?></span></b>
                </div>
                <div class="credit-bar"><div style="width:<?= 100 - $usedPct ?>%"></div></div>
                <div class="flex spread small muted mt-8">
                    <span>Đã dùng $<?= number_format($balance['used'], 4) ?> (<?= $usedPct ?>%)</span>
                    <span>Mua thêm: $<?= number_format($balance['purchased'], 2) ?></span>
                </div>
                <div class="small muted mt-8">
                    Chu kỳ: <?= vn_date($balance['period_from'], 'd/m/Y') ?> –
                    <?= vn_date($balance['period_until'], 'd/m/Y') ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="empty" style="padding:16px">
                <p class="small muted mb-0">Chưa đăng nhập Ollama Cloud.
                    Chạy <code>ollama signin</code> trên server để xem số dư.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Sử dụng 7 ngày gần nhất (số thật từ Ollama) -->
<?php if ($usage): ?>
<div class="card mb-24">
    <div class="flex spread items-center mb-16 wrap gap-8">
        <h2 style="font-size:15px;margin:0">Sử dụng trên Ollama Cloud · <?= e($usage['range']) ?></h2>
        <a class="small" href="/admin/ai/stats">Chi tiết &rarr;</a>
    </div>
    <div class="grid grid-4 mb-16">
        <div>
            <div class="small muted">Số request</div>
            <div style="font-size:20px;font-weight:800"><?= number_format($usage['totals']['requests'], 0, ',', '.') ?></div>
        </div>
        <div>
            <div class="small muted">Chi phí</div>
            <div style="font-size:20px;font-weight:800;color:var(--brand)">$<?= number_format($usage['totals']['usd'], 4) ?></div>
        </div>
        <div>
            <div class="small muted">Input tokens</div>
            <div style="font-size:20px;font-weight:800"><?= number_format($usage['totals']['input'], 0, ',', '.') ?></div>
            <div class="small muted"><?= number_format($usage['totals']['cached_input'], 0, ',', '.') ?> cached</div>
        </div>
        <div>
            <div class="small muted">Output tokens</div>
            <div style="font-size:20px;font-weight:800"><?= number_format($usage['totals']['output'], 0, ',', '.') ?></div>
        </div>
    </div>

    <?php if ($usage['by_model']): ?>
        <table class="hub-table" style="font-size:13px">
            <thead><tr><th>Model</th><th class="text-right">Request</th><th class="text-right">Input</th><th class="text-right">Output</th><th class="text-right">USD</th></tr></thead>
            <tbody>
                <?php foreach ($usage['by_model'] as $m): ?>
                    <tr>
                        <td class="mono" style="font-size:12px"><?= e($m['model']) ?></td>
                        <td class="text-right"><?= number_format($m['requests'], 0, ',', '.') ?></td>
                        <td class="text-right"><?= number_format($m['input'], 0, ',', '.') ?></td>
                        <td class="text-right"><?= number_format($m['output'], 0, ',', '.') ?></td>
                        <td class="text-right">$<?= number_format($m['usd'], 4) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Model: lấy trực tiếp từ Ollama -->
<div class="card mb-24">
    <div class="flex spread items-center mb-4 wrap gap-8">
        <h2 style="font-size:15px;margin:0">Model trên máy chủ Ollama (<?= count($models) ?>)</h2>
        <div class="flex gap-8">
            <form method="post" action="/admin/ai/model/sync">
                <?= Security::csrfField() ?>
                <button class="btn btn-ghost btn-sm" type="submit" <?= $alive ? '' : 'disabled' ?>>
                    <i class="fa-solid fa-rotate"></i> Đồng bộ vào DB
                </button>
            </form>
        </div>
    </div>
    <p class="small muted mb-16">Danh sách đọc trực tiếp từ <code>GET /api/tags</code>. Bảng giá chỉ dùng để tính chi phí nội bộ.</p>

    <?php if (!$alive): ?>
        <div class="flash flash-error">Ollama chưa chạy nên không đọc được danh sách model.</div>
    <?php elseif (!$models): ?>
        <div class="empty" style="padding:20px"><p class="small">Chưa có model nào. Chạy <code>ollama pull &lt;model&gt;</code>.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="hub-table">
                <thead>
                    <tr>
                        <th>Model</th><th>Loại</th><th>Tham số</th><th>Lượng tử</th>
                        <th>Context</th><th>Kích thước</th><th>Giá /1k (vào/ra)</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($models as $m): ?>
                        <tr>
                            <td>
                                <b class="mono" style="font-size:12.5px"><?= e($m['name']) ?></b>
                                <?php if ($m['name'] === $default): ?>
                                    <span class="tag tag-brand">Mặc định</span>
                                <?php endif; ?>
                                <?php if ($m['family']): ?>
                                    <div class="small muted"><?= e($m['family']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($m['is_cloud']): ?>
                                    <span class="tag tag-amber">cloud</span>
                                <?php else: ?>
                                    <span class="tag tag-green">local</span>
                                <?php endif; ?>
                                <?php if ($m['is_embedding']): ?><span class="tag">embedding</span><?php endif; ?>
                            </td>
                            <td class="small"><?= e($m['parameter_size'] ?: '—') ?></td>
                            <td class="small"><?= e($m['quantization'] ?: '—') ?></td>
                            <td class="small"><?= $m['context_length'] ? number_format($m['context_length'], 0, ',', '.') : '—' ?></td>
                            <td class="small">
                                <?= $m['size'] > 0 ? round($m['size'] / 1073741824, 1) . ' GB' : '—' ?>
                            </td>
                            <td>
                                <form method="post" action="/admin/ai/model/update" class="flex gap-8 items-center">
                                    <?= Security::csrfField() ?>
                                    <input type="hidden" name="name" value="<?= e($m['name']) ?>">
                                    <input type="hidden" name="label" value="<?= e($m['db']['label'] ?? $m['name']) ?>">
                                    <select class="select" name="is_enabled" style="width:auto;padding:4px 8px;font-size:12px">
                                        <option value="1" <?= (int) ($m['db']['is_enabled'] ?? 1) === 1 ? 'selected' : '' ?>>Bật</option>
                                        <option value="0" <?= (int) ($m['db']['is_enabled'] ?? 1) === 0 ? 'selected' : '' ?>>Tắt</option>
                                    </select>
                                    <input class="input" type="number" step="0.00000001" min="0" name="price_in_per_1k"
                                           value="<?= e((string) ($m['db']['price_in_per_1k'] ?? 0)) ?>"
                                           style="width:78px;padding:4px 6px;font-size:12px" title="Giá vào /1k">
                                    <input class="input" type="number" step="0.00000001" min="0" name="price_out_per_1k"
                                           value="<?= e((string) ($m['db']['price_out_per_1k'] ?? 0)) ?>"
                                           style="width:78px;padding:4px 6px;font-size:12px" title="Giá ra /1k">
                                    <button class="btn btn-ghost btn-sm" type="submit">Lưu</button>
                                </form>
                            </td>
                            <td class="text-right">
                                <a class="btn btn-ghost btn-sm" href="/admin/ai/model/detail?name=<?= urlencode($m['name']) ?>">Chi tiết</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <form method="post" action="/admin/ai/model/default" class="flex gap-8 items-center mt-16"
              style="border-top:1px solid var(--line);padding-top:14px">
            <?= Security::csrfField() ?>
            <label class="small" style="font-weight:600">Model mặc định cho trợ lý</label>
            <select class="select" name="model" style="width:auto">
                <?php foreach ($models as $m): ?>
                    <?php if ($m['is_embedding']) continue; ?>
                    <option value="<?= e($m['name']) ?>" <?= $m['name'] === $default ? 'selected' : '' ?>>
                        <?= e($m['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-ghost btn-sm" type="submit">Đặt</button>
        </form>
    <?php endif; ?>
</div>

<!-- Kho tri thức -->
<div class="grid" style="grid-template-columns:1fr 1fr;align-items:start">
    <div class="card">
        <h2 style="font-size:15px;margin:0 0 4px">Thêm tài liệu (RAG)</h2>
        <p class="small muted mb-16">Tài liệu chia nhỏ, embed bằng <code>nomic-embed-text</code> và có thể dựng GraphRAG.</p>

        <form method="post" action="/admin/ai/document/add">
            <?= Security::csrfField() ?>
            <div class="field">
                <label>Tiêu đề</label>
                <input class="input" name="title" required placeholder="Quy trình bồi dưỡng đội tuyển">
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Loại</label>
                    <select class="select" name="source_type">
                        <option value="note">Ghi chú</option>
                        <option value="lesson">Buổi học</option>
                        <option value="policy">Quy định</option>
                        <option value="document">Tài liệu</option>
                    </select>
                </div>
                <div class="field">
                    <label>Từ khoá</label>
                    <input class="input" name="tags" placeholder="đệ quy, python">
                </div>
            </div>
            <div class="field">
                <label>Nội dung <span style="color:var(--red)">*</span></label>
                <textarea class="textarea" name="content" required style="min-height:110px"
                          placeholder="Dán nội dung tài liệu, giáo trình hoặc quy định..."></textarea>
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Dựng đồ thị tri thức</label>
                    <select class="select" name="build_graph">
                        <option value="1">Có (GraphRAG)</option>
                        <option value="0">Không (chỉ RAG)</option>
                    </select>
                </div>
                <div class="field">
                    <label>Model trích xuất</label>
                    <select class="select" name="graph_model">
                        <?php foreach ($models as $m): ?>
                            <?php if ($m['is_embedding']) continue; ?>
                            <option value="<?= e($m['name']) ?>"><?= e($m['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <input type="hidden" name="is_public" value="1">
            <button class="btn btn-primary full" type="submit">
                <i class="fa-solid fa-plus"></i> Thêm vào kho tri thức
            </button>
        </form>
    </div>

    <div>
        <div class="card mb-16">
            <h2 style="font-size:15px;margin:0 0 14px">Kho tri thức (<?= count($docs) ?>)</h2>
            <?php if (!$docs): ?>
                <div class="empty" style="padding:16px"><p class="small">Chưa có tài liệu nào.</p></div>
            <?php else: ?>
                <?php foreach ($docs as $doc): ?>
                    <div class="flex spread items-center gap-8" style="padding:8px 0;border-bottom:1px solid var(--line)">
                        <div style="min-width:0">
                            <b class="small"><?= e($doc['title']) ?></b>
                            <div class="small muted"><?= e($doc['source_type']) ?> · <?= (int) $doc['chunks'] ?> chunk</div>
                        </div>
                        <form method="post" action="/admin/ai/document/delete"
                              onsubmit="return confirm('Xoá tài liệu này?')">
                            <?= Security::csrfField() ?>
                            <input type="hidden" name="id" value="<?= (int) $doc['id'] ?>">
                            <button class="btn btn-ghost btn-sm" type="submit" style="color:var(--red)">
                                <i class="fa-regular fa-trash-can"></i>
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2 style="font-size:15px;margin:0 0 4px">Nạp buổi học vào AI</h2>
            <p class="small muted mb-16">Đưa nội dung buổi học vào kho tri thức để AI trả lời.</p>
            <form method="post" action="/admin/ai/lesson/ingest">
                <?= Security::csrfField() ?>
                <div class="field">
                    <select class="select" name="lesson_id" required>
                        <option value="">— Chọn buổi học —</option>
                        <?php foreach ((new LessonRepository())->all() as $lesson): ?>
                            <?php
                            $prefix = (int) $lesson['session_no'] > 0 ? 'Buổi ' . (int) $lesson['session_no'] : '';
                            $already = $prefix !== '' && mb_stripos($lesson['title'], $prefix) === 0;
                            ?>
                            <option value="<?= (int) $lesson['id'] ?>">
                                <?= $prefix !== '' && !$already ? e($prefix . ': ') : '' ?><?= e($lesson['title']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <input type="hidden" name="graph_model" value="<?= e($default) ?>">
                <button class="btn btn-primary full" type="submit">
                    <i class="fa-solid fa-brain"></i> Nạp vào kho tri thức
                </button>
            </form>
        </div>
    </div>
</div>
