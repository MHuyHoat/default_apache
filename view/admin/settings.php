<?php /** @var array $settings @var array $integrations @var string $httpHost */ ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Cài đặt hệ thống</h1>
        <p class="muted small mb-0">Tên miền, liên kết website/tool bên ngoài và menu hiển thị.</p>
    </div>
    <a class="btn btn-ghost btn-sm" href="/" target="_blank">
        <i class="fa-solid fa-arrow-up-right-from-square"></i> Xem trang công khai
    </a>
</div>

<!-- ================= TÊN MIỀN ================= -->
<form method="post" action="/admin/settings/domain" id="ten-mien">
    <?= Security::csrfField() ?>

    <div class="card mb-24">
        <h2 style="font-size:15px;margin:0 0 4px"><i class="fa-solid fa-globe"></i> Tên miền</h2>
        <p class="muted small" style="margin:0 0 18px">
            Dùng khi triển khai online. Hub và DMOJ là hai hệ thống riêng nên có tên miền riêng.
        </p>

        <div class="grid" style="grid-template-columns:1fr 1fr;gap:18px">
            <div class="field">
                <label>Tên website</label>
                <input class="input" name="site_name" value="<?= e($settings['site_name'] ?? 'Mai Huy Hoạt') ?>"
                       placeholder="Mai Huy Hoạt">
            </div>
            <div class="field">
                <label>Tên miền hub</label>
                <input class="input" name="site_url" value="<?= e($settings['site_url'] ?? '') ?>"
                       placeholder="https://maihuyhoat.io.vn">
                <div class="hint">Trang bạn đang quản trị. Ví dụ: <code>https://maihuyhoat.io.vn</code></div>
            </div>
        </div>

        <hr style="border:none;border-top:1px solid var(--line);margin:20px 0">

        <h3 style="font-size:14px;margin:0 0 12px"><i class="fa-solid fa-server"></i> Hệ thống chấm code (DMOJ)</h3>

        <div class="grid" style="grid-template-columns:1fr 1fr;gap:18px">
            <div class="field">
                <label>Tên miền DMOJ</label>
                <input class="input" name="dmoj_site_url" value="<?= e($settings['dmoj_site_url'] ?? '') ?>"
                       placeholder="https://code.maihuyhoat.io.vn">
                <div class="hint">Nơi học sinh làm bài &amp; chấm code.</div>
            </div>
            <div class="field">
                <label>WebSocket realtime</label>
                <input class="input" name="dmoj_event_ws" value="<?= e($settings['dmoj_event_ws'] ?? '') ?>"
                       placeholder="wss://code.maihuyhoat.io.vn/ws/">
                <div class="hint">Để trống nếu chưa cấu hình reverse proxy → dùng mặc định nội bộ.</div>
            </div>
        </div>

        <div class="field">
            <label>Long-poll dự phòng</label>
            <input class="input" name="dmoj_event_poll" value="<?= e($settings['dmoj_event_poll'] ?? '') ?>"
                   placeholder="https://code.maihuyhoat.io.vn/channels/">
            <div class="hint">
                Dùng khi trình duyệt chặn WebSocket. Để trống nếu không cần.
            </div>
        </div>

        <div class="flash flash-info" style="margin-top:16px">
            <b>Bạn đang truy cập qua:</b> <code><?= e($httpHost ?: 'không xác định') ?></code>
            <?php if ($httpHost !== ''): ?>
                — <a href="/admin/settings/use-current?host=<?= e(rawurlencode($httpHost)) ?>"
                     onclick="return fillCurrent(this)" style="font-weight:700">Dùng tên miền này cho hub</a>
            <?php endif; ?>
        </div>
    </div>

    <button class="btn btn-primary" type="submit">
        <i class="fa-solid fa-floppy-disk"></i> Lưu cấu hình tên miền
    </button>
</form>

<script>
function fillCurrent(a) {
    var url = a.getAttribute('href').split('host=')[1];
    // Giữ scheme hiện tại của trình duyệt
    document.querySelector('input[name="site_url"]').value =
        window.location.protocol + '//' + decodeURIComponent(url).replace(/%3A.*/, '');
    return false;
}
</script>

<!-- ================= TÍCH HỢP NGOÀI ================= -->
<div class="card mb-24" id="tich-hop" style="margin-top:28px">
    <div class="flex spread items-center wrap gap-12 mb-16">
        <div>
            <h2 style="font-size:15px;margin:0 0 4px"><i class="fa-solid fa-puzzle-piece"></i> Tích hợp website &amp; tool bên ngoài</h2>
            <p class="muted small" style="margin:0">
                Thêm link sang hệ thống khác (DMOJ, tool tự viết, trang ngoài…).
                Chọn <b>Menu chính</b> để hiện trên thanh điều hướng của hub.
            </p>
        </div>
        <form method="post" action="/admin/settings/integrations/seed" style="margin:0">
            <?= Security::csrfField() ?>
            <button class="btn btn-ghost btn-sm" type="submit">
                <i class="fa-solid fa-rotate"></i> Nạp liên kết mặc định
            </button>
        </form>
    </div>

    <?php if (!$integrations): ?>
        <div class="card empty" style="box-shadow:none">
            <i class="fa-solid fa-link"></i>
            <p>Chưa có liên kết nào. Thêm ở form bên dưới.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap mb-24">
            <table class="hub-table">
                <thead>
                    <tr>
                        <th style="width:44px"></th>
                        <th>Tên</th>
                        <th>URL</th>
                        <th style="width:130px">Vị trí</th>
                        <th style="width:80px">Thứ tự</th>
                        <th style="width:110px">Trạng thái</th>
                        <th style="width:130px"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($integrations as $item): ?>
                        <tr>
                            <td><i class="<?= e($item['icon']) ?>" style="font-size:16px;color:var(--brand)"></i></td>
                            <td>
                                <b><?= e($item['name']) ?></b>
                                <?php if ((int) $item['is_builtin'] === 1): ?>
                                    <span class="tag" style="font-size:10px">hệ thống</span>
                                <?php endif; ?>
                            </td>
                            <td class="small mono muted" style="max-width:320px;overflow:hidden;text-overflow:ellipsis">
                                <?= e($item['url'] ?: '—') ?>
                            </td>
                            <td class="small">
                                <?= match ($item['menu_group']) {
                                    'main'   => '<span class="tag tag-green">Menu chính</span>',
                                    'admin'  => '<span class="tag">Chỉ admin</span>',
                                    default  => '<span class="tag">Ẩn</span>',
                                } ?>
                            </td>
                            <td class="small mono"><?= (int) $item['sort_order'] ?></td>
                            <td>
                                <span class="tag <?= (int) $item['is_active'] === 1 ? 'tag-green' : 'tag-red' ?>">
                                    <?= (int) $item['is_active'] === 1 ? 'Bật' : 'Tắt' ?>
                                </span>
                            </td>
                            <td>
                                <div class="flex gap-8">
                                    <a class="btn btn-ghost btn-sm"
                                       href="/admin/settings?edit=<?= (int) $item['id'] ?>#form-tich-hop">
                                        <i class="fa-solid fa-pen"></i>
                                    </a>
                                    <?php if ((int) $item['is_builtin'] === 0): ?>
                                        <form method="post" action="/admin/settings/integrations/delete"
                                              onsubmit="return confirm('Xoá liên kết này?')" style="margin:0">
                                            <?= Security::csrfField() ?>
                                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                            <button class="btn btn-ghost btn-sm" type="submit">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php
    $edit = null;
    if (isset($_GET['edit'])) {
        foreach ($integrations as $item) {
            if ((int) $item['id'] === (int) $_GET['edit']) {
                $edit = $item;
                break;
            }
        }
    }
    ?>

    <form method="post" action="/admin/settings/integrations/save" id="form-tich-hop"
          style="border-top:1px solid var(--line);padding-top:20px">
        <?= Security::csrfField() ?>
        <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">

        <h3 style="font-size:14px;margin:0 0 14px">
            <?= $edit ? 'Sửa liên kết: ' . e($edit['name']) : 'Thêm liên kết mới' ?>
        </h3>

        <div class="grid" style="grid-template-columns:1fr 1fr;gap:18px">
            <div class="field">
                <label>Tên hiển thị <span style="color:#dc2626">*</span></label>
                <input class="input" name="name" required maxlength="80"
                       value="<?= e($edit['name'] ?? '') ?>" placeholder="VD: Luyện code DMOJ">
            </div>
            <div class="field">
                <label>URL <span style="color:#dc2626">*</span></label>
                <input class="input" name="url" required
                       value="<?= e($edit['url'] ?? '') ?>" placeholder="https://code.maihuyhoat.io.vn">
                <div class="hint">Tự thêm <code>https://</code> nếu bạn quên.</div>
            </div>
        </div>

        <div class="grid" style="grid-template-columns:1fr 1fr 1fr;gap:18px">
            <div class="field">
                <label>Icon (Font Awesome)</label>
                <input class="input" name="icon" value="<?= e($edit['icon'] ?? 'fa-solid fa-link') ?>"
                       placeholder="fa-solid fa-code">
                <div class="hint">VD: <code>fa-solid fa-code</code>, <code>fa-brands fa-github</code></div>
            </div>
            <div class="field">
                <label>Vị trí menu</label>
                <select class="select" name="menu_group">
                    <?php foreach (['main' => 'Menu chính (nav hub)', 'admin' => 'Chỉ trong admin', 'hidden' => 'Ẩn'] as $val => $label): ?>
                        <option value="<?= $val ?>" <?= ($edit['menu_group'] ?? 'main') === $val ? 'selected' : '' ?>>
                            <?= $label ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Thứ tự</label>
                <input class="input" type="number" name="sort_order" min="0" max="999"
                       value="<?= (int) ($edit['sort_order'] ?? 50) ?>">
            </div>
        </div>

        <div class="flex gap-24 wrap" style="margin-top:4px">
            <label class="access-opt <?= (int) ($edit['is_active'] ?? 1) === 1 ? 'is-on' : '' ?>">
                <input type="checkbox" name="is_active" value="1"
                       <?= (int) ($edit['is_active'] ?? 1) === 1 ? 'checked' : '' ?>>
                <span><i class="fa-solid fa-toggle-on"></i> Đang bật</span>
            </label>
            <label class="access-opt <?= (int) ($edit['open_new'] ?? 1) === 1 ? 'is-on' : '' ?>">
                <input type="checkbox" name="open_new" value="1"
                       <?= (int) ($edit['open_new'] ?? 1) === 1 ? 'checked' : '' ?>>
                <span><i class="fa-solid fa-arrow-up-right-from-square"></i> Mở tab mới</span>
            </label>
        </div>

        <div class="flex gap-8" style="margin-top:20px">
            <button class="btn btn-primary" type="submit">
                <i class="fa-solid fa-floppy-disk"></i>
                <?= $edit ? 'Cập nhật liên kết' : 'Thêm liên kết' ?>
            </button>
            <?php if ($edit): ?>
                <a class="btn btn-ghost" href="/admin/settings#tich-hop">Huỷ</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<script>
document.querySelectorAll('.access-opt input[type="checkbox"]').forEach(function (input) {
    input.addEventListener('change', function () {
        input.closest('.access-opt').classList.toggle('is-on', input.checked);
    });
});
</script>
