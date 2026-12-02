<?php /** @var array $grid @var array $weekdays @var array $classes */ ?>

<section class="hub-hero" style="padding:40px 0 32px">
    <div class="hub-wrap">
        <span class="eyebrow"><i class="fa-regular fa-calendar-days"></i> Thời khoá biểu</span>
        <h1 style="font-size:clamp(24px,3vw,32px)">Lịch học đội tuyển &amp; lớp Tin học</h1>
        <p class="lead" style="margin-bottom:0">
            Xem lịch học theo tuần để không bỏ lỡ buổi nào. Mọi thay đổi được cập nhật trực tiếp tại đây.
        </p>
    </div>
</section>

<section class="hub-section tight">
    <div class="hub-wrap">
        <?php if (!$grid): ?>
            <div class="card empty">
                <i class="fa-regular fa-calendar"></i>
                <p>Thời khoá biểu đang được cập nhật.</p>
            </div>
        <?php else: ?>
            <div class="tt-grid">
                <?php foreach ($weekdays as $dayNumber => $dayLabel): ?>
                    <div class="tt-day">
                        <div class="tt-day-head"><?= e($dayLabel) ?></div>
                        <?php if (empty($grid[$dayNumber])): ?>
                            <div class="tt-empty">Không có lịch</div>
                        <?php else: ?>
                            <?php foreach ($grid[$dayNumber] as $slot): ?>
                                <div class="tt-slot">
                                    <div class="tt-time">
                                        <?= e(substr($slot['start_time'], 0, 5)) ?> – <?= e(substr($slot['end_time'], 0, 5)) ?>
                                    </div>
                                    <div class="tt-class"><?= e($slot['class_name'] ?: 'Lớp học') ?></div>
                                    <?php if ($slot['topic']): ?>
                                        <div class="tt-topic"><?= e($slot['topic']) ?></div>
                                    <?php endif; ?>
                                    <?php if ($slot['room']): ?>
                                        <div class="tt-room"><i class="fa-solid fa-location-dot"></i> <?= e($slot['room']) ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($classes): ?>
                <div class="card mt-24">
                    <h2 style="font-size:16px;margin:0 0 14px">Các lớp đang dạy</h2>
                    <div class="grid grid-3">
                        <?php foreach ($classes as $class): ?>
                            <div>
                                <b><?= e($class['name']) ?></b>
                                <div class="small muted">
                                    <?= (int) $class['student_count'] ?> học sinh
                                    <?php if ($class['room']): ?> · Phòng <?= e($class['room']) ?><?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
