<?php /** @var array $items @var ?array $edit */ ?>
<?php $isEdit = $edit !== null; ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <h1 style="font-size:22px;margin:0">Kỳ thi</h1>
    <a class="btn btn-ghost btn-sm" href="/admin/contests"><i class="fa-solid fa-plus"></i> Tạo mới</a>
</div>

<div class="grid" style="grid-template-columns:1fr 400px;align-items:start">
    <div class="table-wrap">
        <table class="hub-table">
            <thead>
                <tr><th>Kỳ thi</th><th>Lớp</th><th>Hạn nộp</th><th>Trạng thái</th><th></th></tr>
            </thead>
            <tbody>
                <?php if (!$items): ?>
                    <tr><td colspan="5" class="muted">Chưa có kỳ thi nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <b><?= e($item['title']) ?></b>
                            <?php $count = (int) Database::scalar('SELECT COUNT(*) FROM submissions WHERE contest_id = ?', [$item['id']], 0); ?>
                            <div class="small muted"><?= $count ?> bài nộp</div>
                        </td>
                        <td><span class="tag"><?= e($item['class_name'] ?: 'Mọi lớp') ?></span></td>
                        <td class="small nowrap"><?= vn_date($item['due_at']) ?></td>
                        <td>
                            <?php if ((int) $item['is_open'] === 1): ?>
                                <span class="tag tag-green">Mở</span>
                            <?php else: ?>
                                <span class="tag tag-red">Đóng</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right nowrap">
                            <a class="btn btn-ghost btn-sm" href="/admin/submissions?contest=<?= (int) $item['id'] ?>">Bài nộp</a>
                            <a class="btn btn-ghost btn-sm" href="/admin/contests?edit=<?= (int) $item['id'] ?>">Sửa</a>
                            <form method="post" action="/admin/contests/delete" style="display:inline"
                                  onsubmit="return confirm('Xoá kỳ thi này cùng toàn bộ bài nộp?')">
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
        <h2 style="font-size:15px;margin:0 0 16px"><?= $isEdit ? 'Sửa kỳ thi' : 'Tạo kỳ thi' ?></h2>
        <form method="post" action="/admin/contests/save">
            <?= Security::csrfField() ?>
            <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

            <div class="field">
                <label>Tên kỳ thi <span style="color:var(--red)">*</span></label>
                <input class="input" name="title" required maxlength="160"
                       placeholder="Thi học sinh giỏi cấp trường - Vòng 1"
                       value="<?= e($edit['title'] ?? '') ?>">
            </div>
            <div class="field">
                <label>Lớp</label>
                <input class="input" name="class_name" placeholder="Để trống nếu mọi lớp"
                       value="<?= e($edit['class_name'] ?? '') ?>">
            </div>
            <div class="field">
                <label>Mô tả / Yêu cầu</label>
                <textarea class="textarea" name="description" style="min-height:90px"><?= e($edit['description'] ?? '') ?></textarea>
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Mở lúc</label>
                    <input class="input" type="datetime-local" name="opens_at"
                           value="<?= !empty($edit['opens_at']) ? date('Y-m-d\TH:i', strtotime($edit['opens_at'])) : '' ?>">
                </div>
                <div class="field">
                    <label>Hạn nộp</label>
                    <input class="input" type="datetime-local" name="due_at"
                           value="<?= !empty($edit['due_at']) ? date('Y-m-d\TH:i', strtotime($edit['due_at'])) : '' ?>">
                </div>
            </div>
            <div class="field">
                <label>Trạng thái</label>
                <select class="select" name="is_open">
                    <option value="1" <?= (int) ($edit['is_open'] ?? 1) === 1 ? 'selected' : '' ?>>Đang mở</option>
                    <option value="0" <?= (int) ($edit['is_open'] ?? 1) === 0 ? 'selected' : '' ?>>Đóng</option>
                </select>
            </div>
            <button class="btn btn-primary full" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Tạo kỳ thi' ?></button>
        </form>
    </div>
</div>
