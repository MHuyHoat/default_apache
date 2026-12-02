<?php /** @var array $item @var array $students @var array $existing @var array $unmatched @var array $stats */ ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <a class="small muted" href="/admin/grades">&larr; Danh sách bài</a>
        <h1 style="font-size:22px;margin:8px 0 4px"><?= e($item['title']) ?></h1>
        <p class="muted small mb-0">
            Lớp <?= e($item['class_name']) ?> ·
            <?= (int) $stats['graded'] ?>/<?= (int) $stats['students'] ?> học sinh đã có điểm ·
            thang <?= e((string) $item['max_score']) ?>
        </p>
    </div>
</div>

<?php if ($unmatched): ?>
    <div class="card mb-24" style="border-color:#fedf89;background:var(--amber-soft)">
        <h2 style="font-size:15px;margin:0 0 8px;color:#b54708">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <?= count($unmatched) ?> dòng không khớp được học sinh nào
        </h2>
        <p class="small" style="color:#b54708;margin:0 0 12px">
            Kiểm tra lại họ tên / mã học sinh trong tệp Excel, hoặc cấp tài khoản cho học sinh đó trước.
        </p>
        <div class="table-wrap" style="background:#fff">
            <table class="hub-table" style="font-size:13px">
                <thead><tr><th>Họ tên trong tệp</th><th>Mã HS</th><th>Điểm đọc được</th></tr></thead>
                <tbody>
                    <?php foreach ($unmatched as $row): ?>
                        <tr>
                            <td><?= e($row['name'] ?: '(trống)') ?></td>
                            <td class="mono small"><?= e($row['code'] ?: '—') ?></td>
                            <td><?= $row['score'] !== null ? e((string) $row['score']) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="grid" style="grid-template-columns:minmax(0,1fr) 300px;align-items:start">
    <div class="card">
        <h2 style="font-size:15px;margin:0 0 16px">Nhập điểm</h2>
        <?php if (!$students): ?>
            <div class="empty">
                <i class="fa-solid fa-users"></i>
                <p>Lớp <b><?= e($item['class_name']) ?></b> chưa có học sinh nào.<br>
                   <a href="/admin/students">Cấp tài khoản cho học sinh</a> trước.</p>
            </div>
        <?php else: ?>
            <form method="post" action="/admin/grades/<?= (int) $item['id'] ?>/save">
                <?= Security::csrfField() ?>
                <div class="table-wrap" style="border:0">
                    <table class="hub-table" style="font-size:13.5px">
                        <thead>
                            <tr><th>Học sinh</th><th>Mã HS</th><th style="width:92px">Điểm</th><th style="width:150px">Nhận xét</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                                <?php $row = $existing[$student['id']] ?? null; ?>
                                <tr>
                                    <td><b><?= e($student['full_name']) ?></b></td>
                                    <td class="mono small"><?= e($student['student_code'] ?? '—') ?></td>
                                    <td>
                                        <input class="input" type="number" step="0.25" min="0"
                                               max="<?= e((string) $item['max_score']) ?>"
                                               name="score[<?= (int) $student['id'] ?>]"
                                               value="<?= $row && $row['score'] !== null ? e((string) $row['score']) : '' ?>"
                                               placeholder="—" style="width:90px">
                                    </td>
                                    <td>
                                        <input class="input" name="comment[<?= (int) $student['id'] ?>]"
                                               value="<?= e($row['comment'] ?? '') ?>"
                                               placeholder="Nhận xét" style="font-size:13px">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button class="btn btn-primary mt-16" type="submit">
                    <i class="fa-solid fa-floppy-disk"></i> Lưu điểm
                </button>
            </form>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2 style="font-size:15px;margin:0 0 4px">Import từ Excel</h2>
        <p class="small muted mb-16">
            Hệ thống tự dò cột <b>Họ và tên</b> / <b>Mã học sinh</b> và các cột điểm.
            Không cần đúng thứ tự cột.
        </p>
        <form method="post" action="/admin/grades/<?= (int) $item['id'] ?>/import"
              enctype="multipart/form-data">
            <?= Security::csrfField() ?>
            <div class="field">
                <label>Tệp Excel/CSV</label>
                <input class="input" type="file" name="file" accept=".xlsx,.xls,.csv" required>
                <div class="hint">
                    Cột điểm có thể đặt tên: "Điểm 15 phút", "Giữa kỳ", "KT1", "CK"...<br>
                    Có nhiều cột điểm thì lấy cột đầu tiên, hoặc chọn ở dưới.
                </div>
            </div>
            <button class="btn btn-primary full" type="submit">
                <i class="fa-solid fa-file-import"></i> Import điểm
            </button>
        </form>

        <div class="mt-16" style="border-top:1px solid var(--line);padding-top:14px">
            <div class="small muted mb-8">Cách hệ thống khớp học sinh:</div>
            <ol class="small muted" style="margin:0;padding-left:18px;line-height:1.8">
                <li>Theo <b>mã học sinh</b> (chính xác nhất)</li>
                <li>Theo <b>họ tên</b> đã bỏ dấu, không phân biệt hoa thường</li>
                <li>Khớp mờ khi tên trong tệp là một phần của họ tên đầy đủ</li>
            </ol>
        </div>
    </div>
</div>
