<?php
/** @var array $students @var array $classes @var string $class @var string $q
 *  @var array $stats @var array $issued @var ?array $edit */
$isEdit = $edit !== null;
?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Tài khoản học sinh</h1>
        <p class="muted small mb-0">
            <?= (int) $stats['total'] ?> học sinh · <?= (int) $stats['active'] ?> đang hoạt động
            · <?= (int) $stats['classes'] ?> lớp
        </p>
    </div>
    <div class="flex gap-8 wrap">
        <a class="btn btn-ghost btn-sm" href="/admin/students/export<?= $class ? '?class=' . urlencode($class) : '' ?>">
            <i class="fa-solid fa-file-csv"></i> Xuất CSV
        </a>
    </div>
</div>

<?php if ($issued): ?>
    <div class="card mb-24" style="border-color:#abefc6;background:var(--green-soft)">
        <div class="flex spread items-center mb-16 wrap gap-8">
            <h2 style="font-size:15px;margin:0;color:#027a48">
                <i class="fa-solid fa-key"></i> Thông tin đăng nhập vừa cấp
                (<?= count($issued) ?>)
            </h2>
            <button class="btn btn-ghost btn-sm" onclick="copyCredentials()">
                <i class="fa-regular fa-copy"></i> Sao chép tất cả
            </button>
        </div>
        <p class="small" style="color:#027a48;margin:0 0 12px">
            Hãy gửi cho học sinh ngay — mật khẩu không hiển thị lại được.
        </p>
        <div class="table-wrap" style="background:#fff">
            <table class="hub-table" style="font-size:13px" id="credTable">
                <thead><tr><th>Họ tên</th><th>Lớp</th><th>Tên đăng nhập</th><th>Mật khẩu</th><th>Mã HS</th></tr></thead>
                <tbody>
                    <?php foreach ($issued as $acc): ?>
                        <tr>
                            <td><b><?= e($acc['full_name']) ?></b></td>
                            <td><?= e($acc['class_name'] ?? '—') ?></td>
                            <td class="mono"><?= e($acc['username']) ?></td>
                            <td class="mono" style="color:var(--brand);font-weight:700"><?= e($acc['password']) ?></td>
                            <td class="mono"><?= e($acc['student_code'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="grid" style="grid-template-columns:1fr 400px;align-items:start">
    <div>
        <div class="card mb-16">
            <form method="get" class="flex gap-8 wrap items-end">
                <div class="field" style="margin:0">
                    <label>Lớp</label>
                    <select class="select" name="class" style="width:auto;min-width:150px" onchange="this.form.submit()">
                        <option value="">Tất cả lớp</option>
                        <?php foreach ($classes as $name): ?>
                            <option value="<?= e($name) ?>" <?= $class === $name ? 'selected' : '' ?>>
                                <?= e($name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field" style="margin:0">
                    <label>Tìm kiếm</label>
                    <input class="input" name="q" value="<?= e($q) ?>" placeholder="Tên, mã HS, username..." style="width:220px">
                </div>
                <button class="btn btn-ghost btn-sm" type="submit">Lọc</button>
            </form>
        </div>

        <div class="table-wrap">
            <table class="hub-table">
                <thead>
                    <tr><th>Họ tên</th><th>Lớp</th><th>Tài khoản</th><th>Mã HS</th><th>Trạng thái</th><th></th></tr>
                </thead>
                <tbody>
                    <?php if (!$students): ?>
                        <tr><td colspan="6" class="muted">Chưa có học sinh nào. Cấp tài khoản ở khung bên phải.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($students as $s): ?>
                        <tr>
                            <td><b><?= e($s['full_name']) ?></b>
                                <?php if (!empty($s['email'])): ?>
                                    <div class="small muted"><?= e($s['email']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="tag"><?= e($s['class_name'] ?: '—') ?></span></td>
                            <td class="mono small"><?= e($s['username']) ?></td>
                            <td class="mono small"><?= e($s['student_code'] ?? '—') ?></td>
                            <td>
                                <?php if ((int) $s['is_active'] === 1): ?>
                                    <span class="tag tag-green">Hoạt động</span>
                                <?php else: ?>
                                    <span class="tag tag-red">Đã khoá</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right nowrap">
                                <a class="btn btn-ghost btn-sm" href="/admin/students?edit=<?= (int) $s['id'] ?>">Sửa</a>
                                <form method="post" action="/admin/students/reset" style="display:inline"
                                      onsubmit="return confirm('Đặt lại mật khẩu cho <?= e($s['full_name']) ?>?')">
                                    <?= Security::csrfField() ?>
                                    <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                    <button class="btn btn-ghost btn-sm" type="submit" title="Reset mật khẩu">
                                        <i class="fa-solid fa-key"></i>
                                    </button>
                                </form>
                                <form method="post" action="/admin/students/delete" style="display:inline"
                                      onsubmit="return confirm('Xoá tài khoản này?')">
                                    <?= Security::csrfField() ?>
                                    <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                    <button class="btn btn-ghost btn-sm" type="submit" style="color:var(--red)">
                                        <i class="fa-regular fa-trash-can"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div>
        <?php if ($isEdit): ?>
            <div class="card mb-16">
                <h2 style="font-size:15px;margin:0 0 16px">Sửa: <?= e($edit['full_name']) ?></h2>
                <form method="post" action="/admin/students/update">
                    <?= Security::csrfField() ?>
                    <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
                    <div class="field">
                        <label>Họ và tên</label>
                        <input class="input" name="full_name" required value="<?= e($edit['full_name']) ?>">
                    </div>
                    <div class="form-row">
                        <div class="field">
                            <label>Lớp</label>
                            <input class="input" name="class_name" value="<?= e($edit['class_name']) ?>" list="classList">
                        </div>
                        <div class="field">
                            <label>Trạng thái</label>
                            <select class="select" name="is_active">
                                <option value="1" <?= (int) $edit['is_active'] === 1 ? 'selected' : '' ?>>Hoạt động</option>
                                <option value="0" <?= (int) $edit['is_active'] === 0 ? 'selected' : '' ?>>Khoá</option>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label>Email</label>
                        <input class="input" type="email" name="email" value="<?= e($edit['email']) ?>">
                    </div>
                    <div class="field">
                        <label>Tài khoản DMOJ (nếu có)</label>
                        <input class="input" name="dmoj_username" value="<?= e($edit['dmoj_username'] ?? '') ?>">
                        <div class="hint">Dùng để liên kết bài nộp trên DMOJ với học sinh.</div>
                    </div>
                    <div class="flex gap-8">
                        <button class="btn btn-primary" type="submit">Lưu thay đổi</button>
                        <a class="btn btn-ghost" href="/admin/students">Huỷ</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="card mb-16">
            <h2 style="font-size:15px;margin:0 0 4px">Cấp tài khoản mới</h2>
            <p class="small muted mb-16">Để trống tên đăng nhập/mật khẩu để hệ thống tự sinh.</p>
            <form method="post" action="/admin/students/create">
                <?= Security::csrfField() ?>
                <div class="field">
                    <label>Họ và tên <span style="color:var(--red)">*</span></label>
                    <input class="input" name="full_name" required placeholder="Nguyễn Đan Chi">
                </div>
                <div class="field">
                    <label>Lớp</label>
                    <input class="input" name="class_name" placeholder="8ICT" list="classList">
                </div>
                <div class="form-row">
                    <div class="field">
                        <label>Tên đăng nhập</label>
                        <input class="input" name="username" placeholder="(tự sinh)">
                    </div>
                    <div class="field">
                        <label>Mật khẩu</label>
                        <input class="input" name="password" placeholder="(tự sinh)">
                    </div>
                </div>
                <div class="field">
                    <label>Email</label>
                    <input class="input" type="email" name="email">
                </div>
                <button class="btn btn-primary full" type="submit">
                    <i class="fa-solid fa-user-plus"></i> Cấp tài khoản
                </button>
            </form>
        </div>

        <div class="card">
            <h2 style="font-size:15px;margin:0 0 4px">Import danh sách từ Excel</h2>
            <p class="small muted mb-16">
                Cần cột <b>"Họ và tên"</b>; có thể thêm cột <b>Lớp</b>, <b>Email</b>, <b>Mã học sinh</b>.
                 Hệ thống tự dò tiêu đề, không cần đúng thứ tự cột.
            </p>
            <form method="post" action="/admin/students/import" enctype="multipart/form-data">
                <?= Security::csrfField() ?>
                <div class="field">
                    <label>Tệp Excel/CSV</label>
                    <input class="input" type="file" name="file" accept=".xlsx,.xls,.csv" required>
                </div>
                <div class="field">
                    <label>Lớp mặc định (nếu tệp không có cột lớp)</label>
                    <input class="input" name="class_name" placeholder="8ICT" list="classList">
                </div>
                <button class="btn btn-primary full" type="submit">
                    <i class="fa-solid fa-file-import"></i> Import &amp; cấp tài khoản
                </button>
            </form>
        </div>
    </div>
</div>

<datalist id="classList">
    <?php foreach ($classes as $name): ?><option value="<?= e($name) ?>"><?php endforeach; ?>
</datalist>

<script>
function copyCredentials() {
    var lines = [];
    document.querySelectorAll('#credTable tbody tr').forEach(function (tr) {
        var cells = tr.querySelectorAll('td');
        lines.push(Array.from(cells).map(function (c) { return c.textContent.trim(); }).join('\t'));
    });
    navigator.clipboard.writeText(lines.join('\n')).then(function () {
        alert('Đã sao chép ' + lines.length + ' tài khoản.');
    });
}
</script>
