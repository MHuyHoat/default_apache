<?php
/** @var array $stats @var ?array $featured @var array $openContests @var array $lessons
 *  @var array $problems @var string $heroTitle @var string $heroSubtitle
 *  @var string $bannerNote @var bool $signedIn */
?>

<section class="hub-hero">
    <div class="hub-wrap hub-hero-inner">
        <div>
            <span class="eyebrow"><i class="fa-solid fa-graduation-cap"></i> Giáo viên Tin học · Backend Developer</span>
            <h1><?= e($heroTitle) ?></h1>
            <p class="lead"><?= nl2br(e($heroSubtitle)) ?></p>
            <div class="hero-actions">
                <a class="btn btn-primary" href="/ky-thi"><i class="fa-solid fa-paper-plane"></i> Nộp bài ngay</a>
                <a class="btn btn-ghost" href="/dmoj"><i class="fa-solid fa-code"></i> Luyện code Python</a>
                <a class="btn btn-ghost" href="/cv"><i class="fa-solid fa-file-lines"></i> Xem CV</a>
            </div>
        </div>
        <div class="hero-card">
            <h3>Hoạt động của hub</h3>
            <div class="stat-row"><span>Kỳ thi đang mở</span><b><?= (int) $stats['open_contests'] ?></b></div>
            <div class="stat-row"><span>Bài đã nộp</span><b><?= (int) $stats['submissions'] ?></b></div>
            <div class="stat-row"><span>Bài tập chấm code</span><b><?= (int) $stats['problems'] ?></b></div>
            <div class="stat-row"><span>Lượt chấm code</span><b><?= (int) $stats['judge_runs'] ?></b></div>
            <div class="stat-row"><span>Giải thưởng đã ghi nhận</span><b><?= (int) $stats['achievements'] ?></b></div>
        </div>
    </div>
</section>

<?php if ($bannerNote !== ''): ?>
    <div class="hub-wrap" style="padding-top:16px">
        <div class="flash flash-info" style="margin:0">
            <i class="fa-solid fa-bullhorn"></i> <?= e($bannerNote) ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($featured): ?>
<?php
    [$dueText, $dueClass] = due_label($featured['due_at']);
    $accepting = (new ContestRepository())->isAccepting($featured);
?>
<section class="hub-section tight" style="padding-top:24px">
    <div class="hub-wrap">
        <div class="card featured-exam">
            <div class="flex spread items-center wrap gap-16">
                <div style="flex:1;min-width:260px">
                    <div class="flex gap-8 items-center wrap mb-8">
                        <span class="tag tag-amber"><i class="fa-solid fa-star"></i> Kỳ thi nổi bật</span>
                        <span class="tag tag-brand"><?= e($featured['class_name'] ?: 'Mọi lớp') ?></span>
                        <?php if ($accepting): ?>
                            <span class="tag tag-green">Đang nhận bài</span>
                        <?php else: ?>
                            <span class="tag tag-red">Đã đóng</span>
                        <?php endif; ?>
                    </div>
                    <h2 style="font-size:21px;margin:0 0 8px"><?= e($featured['title']) ?></h2>
                    <p class="small muted" style="margin:0">
                        <?= e(mb_substr($featured['description'], 0, 160)) ?>
                    </p>
                    <div class="flex gap-16 small mt-16 wrap">
                        <span><i class="fa-regular fa-clock"></i> Hạn nộp: <b><?= vn_date($featured['due_at']) ?></b></span>
                        <span class="<?= $dueClass ?>"><?= e($dueText) ?></span>
                    </div>
                </div>
                <div style="flex-shrink:0">
                    <?php if ($accepting): ?>
                        <a class="btn btn-primary" href="/ky-thi/<?= (int) $featured['id'] ?>">
                            <i class="fa-solid fa-paper-plane"></i> Nộp bài ngay
                        </a>
                    <?php else: ?>
                        <a class="btn btn-ghost" href="/ky-thi/<?= (int) $featured['id'] ?>">Xem lại</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if ($openContests): ?>
<section class="hub-section tight">
    <div class="hub-wrap">
        <div class="section-head">
            <div>
                <h2>Kỳ thi đang mở</h2>
                <p>Học sinh nộp bài trực tuyến, giáo viên chấm và phản hồi ngay trên hub.</p>
            </div>
            <a class="btn btn-ghost btn-sm" href="/ky-thi">Xem tất cả</a>
        </div>
        <div class="grid grid-3">
            <?php foreach ($openContests as $contest): ?>
                <?php [$dueText, $dueClass] = due_label($contest['due_at']); ?>
                <div class="card card-hover">
                    <div class="flex spread items-center mb-8">
                        <span class="tag tag-brand"><?= e($contest['class_name'] ?: 'Mọi lớp') ?></span>
                        <span class="small <?= $dueClass ?>"><?= e($dueText) ?></span>
                    </div>
                    <h3 style="margin:0 0 6px;font-size:16px"><?= e($contest['title']) ?></h3>
                    <p class="small muted mb-16"><?= e(mb_substr($contest['description'], 0, 110)) ?></p>
                    <a class="btn btn-primary btn-sm" href="/ky-thi/<?= (int) $contest['id'] ?>">Nộp bài</a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="hub-section">
    <div class="hub-wrap">
        <div class="section-head">
            <div>
                <h2>Tài liệu buổi học</h2>
                <p>Slide và phiếu bài tập của các buổi gần nhất — xem online ngay trên web.</p>
            </div>
            <a class="btn btn-ghost btn-sm" href="/bai-giang">Tất cả tài liệu</a>
        </div>

        <?php if (!$lessons): ?>
            <div class="card empty">
                <i class="fa-solid fa-book"></i>
                <p>Tài liệu buổi học đang được cập nhật.</p>
            </div>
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
                                    <span class="tag tag-brand"><?= e($lesson['class_name'] ?: mb_strtoupper($lesson['level'])) ?></span>
                                    <span class="small muted"><?= count($lesson['files']) ?> tài liệu</span>
                                </div>
                                <h3 style="margin:0 0 5px;font-size:16px"><?= e($lesson['title']) ?></h3>
                                <p class="small muted mb-0"><?= e(mb_substr($lesson['summary'], 0, 120)) ?></p>
                            </div>
                        </div>
                        <?php if ($lesson['files']): ?>
                            <div class="lesson-files">
                                <?php foreach (array_slice($lesson['files'], 0, 3) as $file): ?>
                                    <div class="lesson-file">
                                        <span class="ft <?= e($file['file_type']) ?>"><?= e($file['file_type']) ?></span>
                                        <span class="nm"><?= e($file['title']) ?></span>
                                        <span class="acts">
                                            <?php if ($file['view_path']): ?>
                                                <a href="/bai-giang/<?= (int) $file['id'] ?>/xem"><i class="fa-regular fa-eye"></i> Xem</a>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php if ($problems): ?>
<section class="hub-section tight">
    <div class="hub-wrap">
        <div class="section-head">
            <div>
                <h2>Bài luyện code tiêu biểu</h2>
                <p>Chấm bằng DMOJ judge-server — cùng hệ thống với các kỳ thi tin học.</p>
            </div>
            <a class="btn btn-ghost btn-sm" href="/dmoj">Tất cả bài</a>
        </div>

        <div class="grid grid-3">
            <?php foreach ($problems as $problem): ?>
                <a class="card card-hover" href="/dmoj/<?= e($problem['code']) ?>" style="color:inherit">
                    <div class="flex spread items-center mb-8">
                        <span class="mono small muted"><?= e($problem['code']) ?></span>
                        <?php
                        $tone = match ($problem['difficulty']) {
                            'easy' => 'tag-green', 'medium' => 'tag-amber', 'hard' => 'tag-red', default => 'tag'
                        };
                        $label = match ($problem['difficulty']) {
                            'easy' => 'Dễ', 'medium' => 'Trung bình', 'hard' => 'Khó', default => $problem['difficulty']
                        };
                        ?>
                        <span class="tag <?= $tone ?>"><?= e($label) ?></span>
                    </div>
                    <b style="font-size:15px"><?= e($problem['title']) ?></b>
                    <p class="small muted mb-0 mt-8"><?= e($problem['topic']) ?></p>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>
