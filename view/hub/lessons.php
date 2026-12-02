<?php /** @var array $lessons @var string $level @var string $class @var array $classes @var array $levels */ ?>

<section class="hub-hero" style="padding:40px 0 32px">
    <div class="hub-wrap">
        <span class="eyebrow"><i class="fa-solid fa-chalkboard-user"></i> Tài liệu buổi học</span>
        <h1 style="font-size:clamp(24px,3vw,32px)">Tài liệu đội tuyển Tin học</h1>
        <p class="lead" style="margin-bottom:0">
            Slide, phiếu bài tập và đề luyện theo từng buổi. Xem trực tiếp trên web hoặc tải bản gốc
            (PDF, Word, PowerPoint) về máy.
        </p>
    </div>
</section>

<section class="hub-section tight">
    <div class="hub-wrap">
        <div class="flex gap-8 wrap mb-24">
            <a class="btn btn-sm <?= $level === '' && $class === '' ? 'btn-primary' : 'btn-ghost' ?>" href="/bai-giang">Tất cả</a>
            <?php foreach ($levels as $key => $label): ?>
                <a class="btn btn-sm <?= $level === $key ? 'btn-primary' : 'btn-ghost' ?>"
                   href="/bai-giang?level=<?= urlencode($key) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
            <?php foreach ($classes as $name): ?>
                <a class="btn btn-sm <?= $class === $name ? 'btn-primary' : 'btn-ghost' ?>"
                   href="/bai-giang?class=<?= urlencode($name) ?>"><?= e($name) ?></a>
            <?php endforeach; ?>
        </div>

        <?php if (!$lessons): ?>
            <div class="card empty"><i class="fa-solid fa-book"></i><p>Chưa có tài liệu buổi học nào.</p></div>
        <?php else: ?>
            <div class="grid grid-2">
                <?php foreach ($lessons as $lesson): ?>
                    <div class="card lesson-card">
                        <div class="lesson-head">
                            <div class="lesson-session">
                                <?php if ((int) $lesson['session_no'] > 0): ?>
                                    BUỔI<b><?= (int) $lesson['session_no'] ?></b>
                                <?php else: ?>
                                    <i class="fa-solid fa-folder-open" style="font-size:16px"></i>
                                <?php endif; ?>
                            </div>
                            <div style="flex:1;min-width:0">
                                <div class="flex gap-8 items-center wrap mb-8">
                                    <span class="tag tag-brand"><?= e($levels[$lesson['level']] ?? $lesson['level']) ?></span>
                                    <?php if ($lesson['class_name']): ?>
                                        <span class="tag"><?= e($lesson['class_name']) ?></span>
                                    <?php endif; ?>
                                    <span class="small muted"><?= count($lesson['files']) ?> tài liệu</span>
                                </div>
                                <h3 style="margin:0 0 5px;font-size:16px"><?= e($lesson['title']) ?></h3>
                                <p class="small muted mb-0"><?= e(mb_substr($lesson['summary'], 0, 150)) ?></p>
                            </div>
                        </div>

                        <?php if ($lesson['files']): ?>
                            <div class="lesson-files">
                                <?php foreach ($lesson['files'] as $file): ?>
                                    <div class="lesson-file">
                                        <span class="ft <?= e($file['file_type']) ?>"><?= e($file['file_type']) ?></span>
                                        <span class="nm"><?= e($file['title']) ?></span>
                                        <span class="acts">
                                            <?php if ($file['view_path']): ?>
                                                <a href="/bai-giang/<?= (int) $file['id'] ?>/xem" title="Xem online">
                                                    <i class="fa-regular fa-eye"></i> Xem
                                                </a>
                                            <?php endif; ?>
                                            <a href="/bai-giang/<?= (int) $file['id'] ?>/tai" title="Tải bản gốc">
                                                <i class="fa-solid fa-download"></i>
                                            </a>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($lesson['external_url']): ?>
                            <div class="lesson-files">
                                <a class="lesson-file" href="<?= e($lesson['external_url']) ?>" target="_blank" rel="noopener">
                                    <span class="ft"><i class="fa-solid fa-link"></i></span>
                                    <span class="nm">Mở liên kết ngoài</span>
                                    <span class="acts"><a href="<?= e($lesson['external_url']) ?>" target="_blank">Mở</a></span>
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
