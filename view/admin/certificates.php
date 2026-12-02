<?php /** @var array $items @var ?array $edit */ ?>
<?php $isEdit = $edit !== null; ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Chứng nhận số</h1>
        <p class="muted small mb-0">Cấp mã chứng nhận để phụ huynh tra cứu tại <a href="/chung-nhan" target="_blank">/chung-nhan</a>.</p>
    </div>
    <a class="btn btn-ghost btn-sm" href="/admin/certificates"><i class="fa-solid fa-plus"></i> Cấp mới</a>
</div>

<div class="grid" style="grid-template-columns:1fr 400px;align-items:start">
    <div class="table-wrap">
        <table class="hub-table">
            <thead><tr><th>Mã</th><th>Học sinh</th><th>Chứng nhận</th><th>Ngày cấp</th><th></th></tr></thead>
            <tbody>
                <?php if (!$items): ?>
                    <tr><td colspan="5" class="muted">Chưa có chứng nhận nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td class="mono small"><?= e($item['code']) ?></td>
                        <td><b><?= e($item['student_name']) ?></b></td>
                        <td class="small">
                            <?= e($item['title']) ?>
                            <?php if ($item['score']): ?><div class="muted"><?= e($item['score']) ?></div><?php endif; ?>
                        </td>
                        <td class="small nowrap"><?= vn_date($item['issued_on'], 'd/m/Y') ?></td>
                        <td class="text-right nowrap">
                            <a class="btn btn-ghost btn-sm" href="/chung-nhan?code=<?= urlencode($item['code']) ?>" target="_blank">Xem</a>
                            <a class="btn btn-ghost btn-sm" href="/admin/certificates?edit=<?= (int) $item['id'] ?>">Sửa</a>
                            <form method="post" action="/admin/certificates/delete" style="display:inline"
                                  onsubmit="return confirm('Xoá chứng nhận này?')">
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
        <h2 style="font-size:15px;margin:0 0 16px"><?= $isEdit ? 'Sửa chứng nhận' : 'Cấp chứng nhận' ?></h2>
        <form method="post" action="/admin/certificates/save">
            <?= Security::csrfField() ?>
            <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

            <div class="field">
                <label>Mã chứng nhận</label>
                <input class="input mono" name="code" placeholder="Để trống để tự sinh"
                       value="<?= e($edit['code'] ?? '') ?>">
                <div class="hint">Học sinh dùng mã này để tra cứu.</div>
            </div>
            <div class="field">
                <label>Học sinh <span style="color:var(--red)">*</span></label>
                <input class="input" name="student_name" required value="<?= e($edit['student_name'] ?? '') ?>">
            </div>
            <div class="field">
                <label>Tên chứng nhận <span style="color:var(--red)">*</span></label>
                <input class="input" name="title" required
                       placeholder="Chứng nhận tham gia khóa bồi dưỡng"
                       value="<?= e($edit['title'] ?? '') ?>">
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Đơn vị cấp</label>
                    <input class="input" name="issuer" value="<?= e($edit['issuer'] ?? 'Trường TH & THCS Newton 5') ?>">
                </div>
                <div class="field">
                    <label>Ngày cấp</label>
                    <input class="input" type="date" name="issued_on"
                           value="<?= e($edit['issued_on'] ?? date('Y-m-d')) ?>">
                </div>
            </div>
            <div class="field">
                <label>Kết quả</label>
                <input class="input" name="score" placeholder="Giải Nhì / 9.5 / Hoàn thành"
                       value="<?= e($edit['score'] ?? '') ?>">
            </div>
            <div class="field">
                <label>Ghi chú</label>
                <textarea class="textarea" name="note" style="min-height:60px"><?= e($edit['note'] ?? '') ?></textarea>
            </div>
            <div class="field">
                <label>Tra cứu công khai</label>
                <select class="select" name="is_public">
                    <option value="1" <?= (int) ($edit['is_public'] ?? 1) === 1 ? 'selected' : '' ?>>Cho phép tra cứu</option>
                    <option value="0" <?= (int) ($edit['is_public'] ?? 1) === 0 ? 'selected' : '' ?>>Tạm ẩn</option>
                </select>
            </div>
            <button class="btn btn-primary full" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Cấp chứng nhận' ?></button>
        </form>
    </div>
</div>
