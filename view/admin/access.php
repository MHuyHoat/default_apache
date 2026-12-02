<?php /** @var array $groups @var array $levels */ ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Phân quyền truy cập</h1>
        <p class="muted small mb-0">Chọn nhóm chức năng nào công khai, nhóm nào chỉ giáo viên đã đăng nhập.</p>
    </div>
    <a class="btn btn-ghost btn-sm" href="/"><i class="fa-solid fa-arrow-up-right-from-square"></i> Xem trang công khai</a>
</div>

<div class="flash flash-info mb-24">
    <b>Gợi ý:</b> Trợ lý AI, thành tích và công cụ nội bộ nên để <b>Chỉ giáo viên</b>.
    Nộp bài, chấm code, tài liệu buổi học, kho tài nguyên và blog nên để <b>Công khai</b>
    cho học sinh và phụ huynh truy cập.
</div>

<form method="post" action="/admin/access/save">
    <?= Security::csrfField() ?>

    <div class="table-wrap mb-24">
        <table class="hub-table">
            <thead>
                <tr>
                    <th>Nhóm chức năng</th>
                    <th>Đường dẫn</th>
                    <th style="width:340px">Ai được truy cập</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($groups as $key => $meta): ?>
                    <?php $level = $levels[$key] ?? 'public'; ?>
                    <tr>
                        <td>
                            <b><?= e($meta['label']) ?></b>
                        </td>
                        <td class="small mono muted">
                            <?= e(implode(', ', $meta['paths'])) ?>
                        </td>
                        <td>
                            <div class="flex gap-8 wrap">
                                <label class="access-opt <?= $level === 'public' ? 'is-on' : '' ?>">
                                    <input type="radio" name="level_<?= e($key) ?>" value="public"
                                           <?= $level === 'public' ? 'checked' : '' ?>>
                                    <span><i class="fa-solid fa-earth-asia"></i> Công khai</span>
                                </label>
                                <label class="access-opt <?= $level === 'auth' ? 'is-on' : '' ?>">
                                    <input type="radio" name="level_<?= e($key) ?>" value="auth"
                                           <?= $level === 'auth' ? 'checked' : '' ?>>
                                    <span><i class="fa-solid fa-lock"></i> Chỉ giáo viên</span>
                                </label>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <button class="btn btn-primary" type="submit">
        <i class="fa-solid fa-floppy-disk"></i> Lưu phân quyền
    </button>
</form>

<script>
document.querySelectorAll('.access-opt input[type="radio"]').forEach(function (input) {
    input.addEventListener('change', function () {
        var group = input.closest('td');
        group.querySelectorAll('.access-opt').forEach(function (label) {
            var radio = label.querySelector('input');
            label.classList.toggle('is-on', radio.checked);
        });
    });
});
</script>
