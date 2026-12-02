<?php /** @var array $items @var ?array $edit */ ?>
<?php $isEdit = $edit !== null; ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Lịch thi</h1>
        <p class="muted small mb-0">Công bố lịch thi cho học sinh tại <a href="/lich-thi" target="_blank">/lich-thi</a>.</p>
    </div>
    <a class="btn btn-ghost btn-sm" href="/admin/exams"><i class="fa-solid fa-plus"></i> Thêm kỳ thi</a>
</div>

<div class="grid" style="grid-template-columns:1fr 380px;align-items:start">
    <div class="table-wrap">
        <table class="hub-table">
            <thead><tr><th>Kỳ thi</th><th>Lớp</th><th>Thời gian</th><th>Phòng</th><th></th></tr></thead>
            <tbody>
                <?php if (!$items): ?>
                    <tr><td colspan="5" class="muted">Chưa có lịch thi nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td><b><?= e($item['title']) ?></b></td>
                        <td><span class="tag"><?= e($item['class_name'] ?: '—') ?></span></td>
                        <td class="small nowrap">
                            <?= vn_date($item['exam_date']) ?>
                            <div class="muted"><?= (int) $item['duration_min'] ?> phút</div>
                        </td>
                        <td class="small"><?= e($item['room'] ?: '—') ?></td>
                        <td class="text-right nowrap">
                            <a class="btn btn-ghost btn-sm" href="/admin/exams?edit=<?= (int) $item['id'] ?>">Sửa</a>
                            <form method="post" action="/admin/exams/delete" style="display:inline"
                                  onsubmit="return confirm('Xoá lịch thi này?')">
                                <?= Security::csrfField() ?>
                                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                <button class="btn btn-danger btn-sm" type="submit">Xoá</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2 style="font-size:15px;margin:0 0 16px"><?= $isEdit ? 'Sửa lịch thi' : 'Thêm lịch thi' ?></h2>
        <form method="post" action="/admin/exams/save">
            <?= Security::csrfField() ?>
            <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

            <div class="field">
                <label>Tên kỳ thi <span style="color:var(--red)">*</span></label>
                <input class="input" name="title" required
                       placeholder="Khảo sát chất lượng giữa kỳ II"
                       value="<?= e($edit['title'] ?? '') ?>">
            </div>
            <div class="field">
                <label>Lớp</label>
                <input class="input" name="class_name" value="<?= e($edit['class_name'] ?? '') ?>">
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Ngày giờ thi <span style="color:var(--red)">*</span></label>
                    <input class="input" type="datetime-local" name="exam_date" required
                           value="<?= !empty($edit['exam_date']) ? date('Y-m-d\TH:i', strtotime($edit['exam_date'])) : '' ?>">
                </div>
                <div class="field">
                    <label>Thời lượng (phút)</label>
                    <input class="input" type="number" min="5" name="duration_min"
                           value="<?= (int) ($edit['duration_min'] ?? 90) ?>">
                </div>
            </div>
            <div class="field">
                <label>Phòng thi</label>
                <input class="input" name="room" value="<?= e($edit['room'] ?? '') ?>">
            </div>
            <div class="field">
                <label>Ghi chú</label>
                <textarea class="textarea" name="note" style="min-height:70px"><?= e($edit['note'] ?? '') ?></textarea>
            </div>
            <button class="btn btn-primary full" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Thêm lịch thi' ?></button>
        </form>
    </div>
</div>
