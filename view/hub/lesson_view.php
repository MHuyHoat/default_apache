<?php /** @var array $file @var array $lesson @var string $inlineUrl @var bool $canInline */ ?>

<section class="hub-section" style="padding-top:24px">
    <div class="hub-wrap">
        <div class="flex spread items-center mb-16 wrap gap-12">
            <a class="small muted" href="/bai-giang">&larr; Tất cả tài liệu</a>
            <div class="flex gap-8 wrap">
                <a class="btn btn-primary btn-sm" href="/bai-giang/<?= (int) $file['id'] ?>/tai">
                    <i class="fa-solid fa-download"></i> Tải bản gốc (.<?= e($file['file_type']) ?>)
                </a>
                <?php if ($canInline): ?>
                    <a class="btn btn-ghost btn-sm" href="<?= e($inlineUrl) ?>" target="_blank">
                        <i class="fa-solid fa-arrow-up-right-from-square"></i> Mở tab mới
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="flex spread items-center mb-16 wrap gap-8">
            <div>
                <h1 style="font-size:20px;margin:0 0 4px"><?= e($file['title']) ?></h1>
                <div class="small muted">
                    <?php if ($lesson): ?>
                        <?= e($lesson['title']) ?>
                        <?php if ((int) $lesson['session_no'] > 0): ?> · Buổi <?= (int) $lesson['session_no'] ?><?php endif; ?>
                        <?php if ($lesson['class_name']): ?> · <?= e($lesson['class_name']) ?><?php endif; ?>
                    <?php endif; ?>
                    · <?= round($file['file_size'] / 1024) ?> KB
                </div>
            </div>
        </div>

        <?php $ext = strtolower(pathinfo($file['view_path'], PATHINFO_EXTENSION)); ?>

        <?php if ($ext === 'pdf'): ?>
            <iframe class="viewer-frame" src="<?= e($inlineUrl) ?>#toolbar=1&view=FitH" title="<?= e($file['title']) ?>"></iframe>
        <?php elseif (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true)): ?>
            <img class="viewer-img" src="<?= e($inlineUrl) ?>" alt="<?= e($file['title']) ?>">
        <?php elseif ($ext === 'html'): ?>
            <iframe class="viewer-frame" src="<?= e($inlineUrl) ?>" style="background:#fff"></iframe>
        <?php else: ?>
            <div class="card empty">
                <i class="fa-regular fa-file"></i>
                <p>Tài liệu này chưa xem trực tiếp được trên web.</p>
                <a class="btn btn-primary btn-sm mt-16" href="/bai-giang/<?= (int) $file['id'] ?>/tai">
                    <i class="fa-solid fa-download"></i> Tải về máy
                </a>
            </div>
        <?php endif; ?>
    </div>
</section>
