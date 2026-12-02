<?php /** @var array $items @var ?array $edit */ ?>
<?php $isEdit = $edit !== null; ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <h1 style="font-size:22px;margin:0">Tài nguyên</h1>
    <a class="btn btn-ghost btn-sm" href="/admin/resources"><i class="fa-solid fa-plus"></i> Thêm mới</a>
</div>

<div class="grid" style="grid-template-columns:1fr 380px;align-items:start">
    <div class="table-wrap">
        <table class="hub-table">
            <thead>
                <tr><th>Tên</th><th>Nhóm</th><th>Lượt mở</th><th>Trạng thái</th><th></th></tr>
            </thead>
            <tbody>
                <?php if (!$items): ?>
                    <tr><td colspan="5" class="muted">Chưa có tài nguyên nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <b><?= e($item['title']) ?></b>
                            <div class="small muted mono" style="max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                                <?= e($item['url']) ?>
                            </div>
                        </td>
                        <td><span class="tag"><?= e($item['category']) ?></span></td>
                        <td><?= (int) $item['click_count'] ?></td>
                        <td>
                            <?php if ((int) $item['is_public'] === 1): ?>
                                <span class="tag tag-green">Công khai</span>
                            <?php else: ?>
                                <span class="tag">Ẩn</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right nowrap">
                            <a class="btn btn-ghost btn-sm" href="/admin/resources?edit=<?= (int) $item['id'] ?>">Sửa</a>
                            <form method="post" action="/admin/resources/delete" style="display:inline"
                                  onsubmit="return confirm('Xoá tài nguyên này?')">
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
        <h2 style="font-size:15px;margin:0 0 16px"><?= $isEdit ? 'Sửa tài nguyên' : 'Thêm tài nguyên' ?></h2>
        <form method="post" action="/admin/resources/save">
            <?= Security::csrfField() ?>
            <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

            <div class="field">
                <label>Tên <span style="color:var(--red)">*</span></label>
                <input class="input" name="title" required maxlength="160" value="<?= e($edit['title'] ?? '') ?>">
            </div>
            <div class="field">
                <label>Đường dẫn</label>
                <input class="input" name="url" placeholder="https://..." value="<?= e($edit['url'] ?? '') ?>">
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Nhóm</label>
                    <select class="select" name="category">
                        <?php foreach (['tool' => 'Công cụ', 'web' => 'Website', 'document' => 'Tài liệu', 'course' => 'Khóa học', 'channel' => 'Kênh'] as $k => $v): ?>
                            <option value="<?= $k ?>" <?= ($edit['category'] ?? '') === $k ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Thứ tự</label>
                    <input class="input" type="number" name="sort_order" value="<?= (int) ($edit['sort_order'] ?? 0) ?>">
                </div>
            </div>
            <div class="field">
                <label>Mô tả</label>
                <textarea class="textarea" name="description" style="min-height:80px"><?= e($edit['description'] ?? '') ?></textarea>
            </div>
            <div class="field">
                <label>Icon (Font Awesome)</label>
                <input class="input" name="icon" placeholder="fa-solid fa-link" value="<?= e($edit['icon'] ?? 'fa-solid fa-link') ?>">
                <div class="hint">Ví dụ: <code>fa-solid fa-globe</code>, <code>fa-brands fa-github</code></div>
            </div>
            <div class="field">
                <label>Hiển thị</label>
                <select class="select" name="is_public">
                    <option value="1" <?= (int) ($edit['is_public'] ?? 1) === 1 ? 'selected' : '' ?>>Công khai</option>
                    <option value="0" <?= (int) ($edit['is_public'] ?? 1) === 0 ? 'selected' : '' ?>>Ẩn</option>
                </select>
            </div>
            <button class="btn btn-primary full" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Thêm tài nguyên' ?></button>
        </form>
    </div>
</div>
