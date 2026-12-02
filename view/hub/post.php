<?php /** @var array $post */ ?>

<section class="hub-section">
    <div class="hub-wrap" style="max-width:760px">
        <a class="small muted" href="/blog" style="display:inline-block;margin-bottom:14px">&larr; Góc viết</a>
        <div class="flex gap-12 items-center mb-8">
            <span class="tag"><?= e($post['tag'] ?: 'Ghi chú') ?></span>
            <span class="small muted"><?= vn_date($post['created_at']) ?></span>
        </div>
        <h1 style="font-size:clamp(24px,3vw,32px);margin:0 0 20px"><?= e($post['title']) ?></h1>
        <?php if (trim((string) $post['excerpt']) !== ''): ?>
            <p class="lead" style="color:var(--ink-soft);font-size:16px;margin:0 0 20px"><?= e($post['excerpt']) ?></p>
        <?php endif; ?>
        <div class="prose card" style="padding:28px">
            <?= $post['content'] ?>
        </div>
    </div>
</section>
