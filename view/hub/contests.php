<?php /** @var array $contests @var array $stats @var ContestRepository $repo */ ?>

<section class="hub-hero" style="padding:40px 0 32px">
    <div class="hub-wrap">
        <span class="eyebrow"><i class="fa-solid fa-paper-plane"></i> Nộp bài trực tuyến</span>
        <h1 style="font-size:clamp(24px,3vw,32px)">Kỳ thi &amp; bài nộp của học sinh</h1>
        <p class="lead" style="margin-bottom:0">
            Hệ thống nhận bài thi cho các kỳ thi học sinh giỏi và tuyển chọn cấp trường.
            Bài nộp được lưu theo từng học sinh, giáo viên chấm điểm và phản hồi ngay trên hub.
        </p>
    </div>
</section>

<section class="hub-section tight">
    <div class="hub-wrap">
        <?php if (!$contests): ?>
            <div class="card empty"><i class="fa-regular fa-calendar"></i><p>Chưa có kỳ thi nào được tạo.</p></div>
        <?php else: ?>
            <div class="grid grid-2">
                <?php foreach ($contests as $contest): ?>
                    <?php
                    $accepting = $repo->isAccepting($contest);
                    [$dueText, $dueClass] = due_label($contest['due_at']);
                    $stat = $stats[$contest['id']] ?? ['total' => 0, 'students' => 0];
                    ?>
                    <div class="card card-hover">
                        <div class="flex spread items-center mb-8">
                            <span class="tag tag-brand"><?= e($contest['class_name'] ?: 'Mọi lớp') ?></span>
                            <?php if ($accepting): ?>
                                <span class="tag tag-green">Đang mở</span>
                            <?php else: ?>
                                <span class="tag tag-red">Đã đóng</span>
                            <?php endif; ?>
                        </div>
                        <h3 style="margin:0 0 6px;font-size:17px"><?= e($contest['title']) ?></h3>
                        <p class="small muted" style="min-height:38px"><?= e(mb_substr($contest['description'], 0, 130)) ?></p>
                        <div class="flex gap-16 small muted mb-16">
                            <span><i class="fa-regular fa-clock"></i> <?= vn_date($contest['due_at']) ?></span>
                            <span class=" <?= $dueClass ?>"><?= e($dueText) ?></span>
                        </div>
                        <div class="flex spread items-center">
                            <span class="small muted"><?= (int) $stat['students'] ?> học sinh đã nộp</span>
                            <a class="btn <?= $accepting ? 'btn-primary' : 'btn-ghost' ?> btn-sm"
                               href="/ky-thi/<?= (int) $contest['id'] ?>">
                                <?= $accepting ? 'Nộp bài' : 'Xem' ?>
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
