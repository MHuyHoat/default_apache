<?php
/** @var string $class @var array $classes @var array $items @var array $students
 *  @var array $matrix @var array $averages @var array $kinds */
$kindShort = ['tx' => 'TX', 'gk' => 'GK', 'ck' => 'CK', 'khac' => 'Khác'];
?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <a class="small muted" href="/admin/grades">&larr; Quản lý điểm</a>
        <h1 style="font-size:22px;margin:8px 0 4px">Bảng điểm tổng hợp</h1>
        <p class="muted small mb-0">Điểm trung bình tính theo hệ số của từng bài kiểm tra.</p>
    </div>
</div>

<div class="flex gap-8 wrap mb-24">
    <?php foreach ($classes as $name): ?>
        <a class="btn btn-sm <?= $class === $name ? 'btn-primary' : 'btn-ghost' ?>"
           href="/admin/grades/report?class=<?= urlencode($name) ?>"><?= e($name) ?></a>
    <?php endforeach; ?>
</div>

<?php if (!$students): ?>
    <div class="card empty">
        <i class="fa-solid fa-table"></i>
        <p>Chưa có dữ liệu. Chọn lớp khác hoặc cấp tài khoản học sinh trước.</p>
    </div>
<?php else: ?>
    <div class="table-wrap">
        <table class="hub-table grade-table">
            <thead>
                <tr>
                    <th style="min-width:180px">Học sinh</th>
                    <th>Mã HS</th>
                    <?php foreach ($items as $item): ?>
                        <th class="text-right" title="<?= e($item['title']) ?>">
                            <?= e($kindShort[$item['kind']] ?? 'KH') ?>
                            <div class="small muted" style="font-weight:400">
                                <?= $item['exam_date'] ? date('d/m', strtotime($item['exam_date'])) : '' ?>
                            </div>
                        </th>
                    <?php endforeach; ?>
                    <th class="text-right" style="min-width:76px">TB</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($averages as $index => $row): ?>
                    <?php $studentId = $students[$index]['id'] ?? null; ?>
                    <tr>
                        <td><b><?= e($row['student']) ?></b></td>
                        <td class="mono small"><?= e($row['code'] ?: '—') ?></td>
                        <?php foreach ($row['detail'] as $detail): ?>
                            <td class="text-right">
                                <?php if ($detail['score'] === null): ?>
                                    <span class="muted">—</span>
                                <?php else: ?>
                                    <span class="<?= $detail['score'] < 5 ? 'score-low' : ($detail['score'] >= 8 ? 'score-high' : '') ?>">
                                        <?= e((string) $detail['score']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                        <td class="text-right">
                            <?php if ($row['avg'] === null): ?>
                                <span class="muted">—</span>
                            <?php else: ?>
                                <b class="<?= $row['avg'] < 5 ? 'score-low' : ($row['avg'] >= 8 ? 'score-high' : '') ?>">
                                    <?= e((string) $row['avg']) ?>
                                </b>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <p class="small muted mt-16">
        <span class="tag tag-green">≥ 8.0</span> Tốt ·
        <span class="tag tag-red">&lt; 5.0</span> Chưa đạt ·
        TB tính theo trọng số (hệ số) của từng bài.
    </p>
<?php endif; ?>
