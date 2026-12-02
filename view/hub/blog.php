<?php /** @var array $posts */ ?>

<section class="hub-hero" style="padding:40px 0 32px">
    <div class="hub-wrap">
        <span class="eyebrow"><i class="fa-solid fa-graduation-cap"></i> Góc học tập</span>
        <h1 style="font-size:clamp(24px,3vw,32px)">Bài học, thuật toán &amp; ghi chép nghề dạy</h1>
        <p class="lead" style="margin-bottom:0">
            Kinh nghiệm dạy lập trình, phân tích thuật toán và những ghi chép khi xây hệ thống cho trường học.
        </p>
    </div>
</section>

<section class="hub-section tight">
    <div class="hub-wrap">
        <?php if (!$posts): ?>
            <div class="card empty"><i class="fa-regular fa-pen-to-square"></i><p>Chưa có bài viết nào.</p></div>
        <?php else: ?>
            <div class="grid grid-2">
                <?php foreach ($posts as $post): ?>
                    <a class="card card-hover" href="/blog/<?= e($post['slug']) ?>" style="color:inherit">
                        <div class="flex spread items-center mb-8">
                            <span class="tag"><?= e($post['tag'] ?: 'Ghi chú') ?></span>
                            <span class="small muted"><?= vn_date($post['created_at'], 'd/m/Y') ?></span>
                        </div>
                        <h3 style="margin:0 0 8px;font-size:17px"><?= e($post['title']) ?></h3>
                        <p class="small muted mb-0"><?= e(mb_substr($post['excerpt'], 0, 160)) ?></p>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
