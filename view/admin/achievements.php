<?php /** @var array $items @var ?array $edit */ ?>
<?php $isEdit = $edit !== null; ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <h1 style="font-size:22px;margin:0">Thành tích</h1>
    <a class="btn btn-ghost btn-sm" href="/admin/achievements"><i class="fa-solid fa-plus"></i> Thêm mới</a>
</div>

<div class="grid" style="grid-template-columns:1fr 380px;align-items:start">
    <div class="table-wrap">
        <table class="hub-table">
            <thead>
                <tr><th>Học sinh</th><th>Giải</th><th>Kỳ thi</th><th></th></tr>
            </thead>
            <tbody>
                <?php if (!$items): ?>
                    <tr><td colspan="4" class="muted">Chưa có thành tích nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <b><?= e($item['student'] ?: '—') ?></b>
                            <?php if ($item['class_name']): ?><div class="small muted"><?= e($item['class_name']) ?></div><?php endif; ?>
                        </td>
                        <td><span class="tag tag-amber"><?= e($item['award']) ?></span></td>
                        <td class="small">
                            <?= e($item['contest']) ?>
                            <?php if ($item['year']): ?><div class="muted"><?= e($item['year']) ?></div><?php endif; ?>
                        </td>
                        <td class="text-right nowrap">
                            <a class="btn btn-ghost btn-sm" href="/admin/achievements?edit=<?= (int) $item['id'] ?>">Sửa</a>
                            <form method="post" action="/admin/achievements/delete" style="display:inline"
                                  onsubmit="return confirm('Xoá thành tích này?')">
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
        <h2 style="font-size:15px;margin:0 0 16px"><?= $isEdit ? 'Sửa thành tích' : 'Thêm thành tích' ?></h2>
        <form method="post" action="/admin/achievements/save">
            <?= Security::csrfField() ?>
            <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

            <div class="form-row">
                <div class="field">
                    <label>Học sinh</label>
                    <input class="input" name="student" value="<?= e($edit['student'] ?? '') ?>">
                </div>
                <div class="field">
                    <label>Lớp</label>
                    <input class="input" name="class_name" value="<?= e($edit['class_name'] ?? '') ?>">
                </div>
            </div>
            <div class="field">
                <label>Giải thưởng <span style="color:var(--red)">*</span></label>
                <input class="input" name="award" required placeholder="Ví dụ: Giải Nhất" value="<?= e($edit['award'] ?? '') ?>">
            </div>
            <div class="field">
                <label>Kỳ thi</label>
                <input class="input" name="contest" placeholder="Tin học trẻ TP. Hà Nội" value="<?= e($edit['contest'] ?? '') ?>">
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Vòng thi</label>
                    <input class="input" name="round_name" value="<?= e($edit['round_name'] ?? '') ?>">
                </div>
                <div class="field">
                    <label>Môn</label>
                    <input class="input" name="subject" value="<?= e($edit['subject'] ?? '') ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Cấp</label>
                    <select class="select" name="level">
                        <?php foreach (['school' => 'Trường', 'commune' => 'Xã', 'city' => 'Thành phố', 'national' => 'Quốc gia'] as $k => $v): ?>
                            <option value="<?= $k ?>" <?= ($edit['level'] ?? '') === $k ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Năm</label>
                    <input class="input" name="year" placeholder="2025" value="<?= e($edit['year'] ?? '') ?>">
                </div>
            </div>
            <div class="field">
                <label>Thứ tự</label>
                <input class="input" type="number" name="sort_order" value="<?= (int) ($edit['sort_order'] ?? 0) ?>">
            </div>
            <button class="btn btn-primary full" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Thêm thành tích' ?></button>
        </form>
    </div>
</div>
