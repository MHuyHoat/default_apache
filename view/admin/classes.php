<?php /** @var array $items @var ?array $edit */ ?>
<?php $isEdit = $edit !== null;
$levels = ['tieu-hoc' => 'Tiểu học', 'thcs' => 'THCS', 'thpt' => 'THPT', 'khac' => 'Khác']; ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Lớp học</h1>
        <p class="muted small mb-0">Lớp dùng cho thời khoá biểu và điểm danh.</p>
    </div>
    <a class="btn btn-ghost btn-sm" href="/admin/classes"><i class="fa-solid fa-plus"></i> Thêm lớp</a>
</div>

<div class="grid" style="grid-template-columns:1fr 380px;align-items:start">
    <div class="table-wrap">
        <table class="hub-table">
            <thead><tr><th>Lớp</th><th>Khối</th><th>Phòng</th><th>Học sinh</th><th></th></tr></thead>
            <tbody>
                <?php if (!$items): ?>
                    <tr><td colspan="5" class="muted">Chưa có lớp nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <b><?= e($item['name']) ?></b>
                            <?php if ((int) $item['is_active'] !== 1): ?>
                                <span class="tag">Ẩn</span>
                            <?php endif; ?>
                            <?php if ($item['teacher']): ?>
                                <div class="small muted"><?= e($item['teacher']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="tag"><?= e($levels[$item['level']] ?? $item['level']) ?></span></td>
                        <td class="small"><?= e($item['room'] ?: '—') ?></td>
                        <td><?= (int) $item['student_count'] ?></td>
                        <td class="text-right nowrap">
                            <a class="btn btn-ghost btn-sm" href="/admin/attendance?class=<?= (int) $item['id'] ?>">Điểm danh</a>
                            <a class="btn btn-ghost btn-sm" href="/admin/classes?edit=<?= (int) $item['id'] ?>">Sửa</a>
                            <form method="post" action="/admin/classes/delete" style="display:inline"
                                  onsubmit="return confirm('Xoá lớp này cùng thời khoá biểu và điểm danh?')">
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
        <h2 style="font-size:15px;margin:0 0 16px"><?= $isEdit ? 'Sửa lớp' : 'Thêm lớp' ?></h2>
        <form method="post" action="/admin/classes/save">
            <?= Security::csrfField() ?>
            <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

            <div class="field">
                <label>Tên lớp <span style="color:var(--red)">*</span></label>
                <input class="input" name="name" required placeholder="8ICT" value="<?= e($edit['name'] ?? '') ?>">
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Khối</label>
                    <select class="select" name="level">
                        <?php foreach ($levels as $k => $v): ?>
                            <option value="<?= $k ?>" <?= ($edit['level'] ?? 'thcs') === $k ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Phòng</label>
                    <input class="input" name="room" value="<?= e($edit['room'] ?? '') ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Giáo viên</label>
                    <input class="input" name="teacher" value="<?= e($edit['teacher'] ?? 'Mai Huy Hoạt') ?>">
                </div>
                <div class="field">
                    <label>Sĩ số</label>
                    <input class="input" type="number" min="0" name="student_count"
                           value="<?= (int) ($edit['student_count'] ?? 0) ?>">
                </div>
            </div>
            <div class="field">
                <label>Ghi chú</label>
                <textarea class="textarea" name="note" style="min-height:70px"><?= e($edit['note'] ?? '') ?></textarea>
            </div>
            <div class="field">
                <label>Trạng thái</label>
                <select class="select" name="is_active">
                    <option value="1" <?= (int) ($edit['is_active'] ?? 1) === 1 ? 'selected' : '' ?>>Đang dạy</option>
                    <option value="0" <?= (int) ($edit['is_active'] ?? 1) === 0 ? 'selected' : '' ?>>Tạm dừng</option>
                </select>
            </div>
            <button class="btn btn-primary full" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Thêm lớp' ?></button>
        </form>
    </div>
</div>
