<?php /** @var array $resources @var string $category @var array $categories */ ?>

<section class="hub-hero" style="padding:40px 0 32px">
    <div class="hub-wrap">
        <span class="eyebrow"><i class="fa-solid fa-layer-group"></i> Kho tài nguyên</span>
        <h1 style="font-size:clamp(24px,3vw,32px)">Mọi website, công cụ và tài liệu tôi dùng</h1>
        <p class="lead" style="margin-bottom:0">
            Một chỗ duy nhất để mở nhanh các hệ thống tôi vận hành: máy chấm DMOJ, kho tài liệu, kênh bài giảng,
            công cụ nội bộ và các trang web đang chạy.
        </p>
    </div>
</section>

<section class="hub-section tight">
    <div class="hub-wrap">
        <div class="flex gap-8 wrap mb-24">
            <a class="btn btn-sm <?= $category === '' ? 'btn-primary' : 'btn-ghost' ?>" href="/tai-nguyen">Tất cả</a>
            <?php foreach ($categories as $cat): ?>
                <a class="btn btn-sm <?= $category === $cat['category'] ? 'btn-primary' : 'btn-ghost' ?>"
                   href="/tai-nguyen?category=<?= urlencode($cat['category']) ?>">
                    <?= e(ucfirst($cat['category'])) ?>
                    <span class="tag" style="margin-left:2px"><?= (int) $cat['total'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if (!$resources): ?>
            <div class="card empty">
                <i class="fa-regular fa-folder-open"></i>
                <p>Chưa có tài nguyên trong nhóm này.</p>
            </div>
        <?php else: ?>
            <div class="grid grid-3">
                <?php foreach ($resources as $item): ?>
                    <?php View::partial('hub/resource_card', ['item' => $item]); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
document.querySelectorAll('[data-resource-id]').forEach(function (el) {
    el.addEventListener('click', function () {
        fetch('/api/resources/click', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({id: el.dataset.resourceId}),
            keepalive: true
        }).catch(function () {});
    });
});
</script>
