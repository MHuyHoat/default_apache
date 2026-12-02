<?php /** @var array $item */ ?>
<a class="card card-hover resource-card" href="<?= e($item['url'] ?: '#') ?>"
   target="_blank" rel="noopener noreferrer"
   data-resource-id="<?= (int) $item['id'] ?>">
    <div class="icon"><i class="<?= e($item['icon'] ?: 'fa-solid fa-link') ?>"></i></div>
    <h3><?= e($item['title']) ?></h3>
    <p><?= e($item['description']) ?></p>
    <div class="meta">
        <span class="tag"><?= e(ucfirst($item['category'])) ?></span>
        <?php if ((int) $item['click_count'] > 0): ?>
            <span><i class="fa-regular fa-eye"></i> <?= (int) $item['click_count'] ?></span>
        <?php endif; ?>
        <span style="margin-left:auto;color:var(--brand)">Mở <i class="fa-solid fa-arrow-up-right-from-square"></i></span>
    </div>
</a>
