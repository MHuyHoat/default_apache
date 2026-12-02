<?php /** @var array $grouped @var array $classes @var string $class @var int $total */ ?>

<section class="hub-hero" style="padding:40px 0 32px">
    <div class="hub-wrap">
        <span class="eyebrow"><i class="fa-solid fa-medal"></i> Bảng vàng thành tích</span>
        <h1 style="font-size:clamp(24px,3vw,32px)"><?= (int) $total ?> giải thưởng của học sinh</h1>
        <p class="lead" style="margin-bottom:0">
            Tổng hợp kết quả đội tuyển Tin học qua các kỳ thi cấp Xã, Thành phố và Quốc gia —
            minh chứng cho quá trình bồi dưỡng học sinh giỏi.
        </p>
    </div>
</section>

<section class="hub-section tight">
    <div class="hub-wrap">
        <div class="flex gap-8 wrap mb-24">
            <a class="btn btn-sm <?= $class === '' ? 'btn-primary' : 'btn-ghost' ?>" href="/thanh-tich">Tất cả lớp</a>
            <?php foreach ($classes as $name): ?>
                <a class="btn btn-sm <?= $class === $name ? 'btn-primary' : 'btn-ghost' ?>"
                   href="/thanh-tich?class=<?= urlencode($name) ?>"><?= e($name) ?></a>
            <?php endforeach; ?>
        </div>

        <?php if (!$grouped): ?>
            <div class="card empty"><i class="fa-solid fa-medal"></i><p>Chưa có dữ liệu thành tích.</p></div>
        <?php else: ?>
            <div class="grid grid-2">
                <?php foreach ($grouped as $studentKey => $awards): ?>
                    <div class="card">
                        <div class="flex spread items-center mb-16">
                            <div class="flex gap-12 items-center">
                                <div class="icon" style="width:40px;height:40px;border-radius:50%;background:var(--amber-soft);color:var(--amber);display:grid;place-items:center">
                                    <i class="fa-solid fa-user-graduate"></i>
                                </div>
                                <div>
                                    <b><?= e($studentKey) ?></b>
                                    <div class="small muted"><?= array_sum(array_column($awards, 'quantity')) ?> giải thưởng</div>
                                </div>
                            </div>
                        </div>
                        <?php foreach ($awards as $award): ?>
                            <div class="flex gap-12 items-center" style="padding:9px 0;border-top:1px dashed var(--line)">
                                <span class="tag tag-amber nowrap">
                                    <?= e($award['award']) ?><?php if ((int) $award['quantity'] > 1): ?> ×<?= (int) $award['quantity'] ?><?php endif; ?>
                                </span>
                                <div class="small">
                                    <?= e($award['contest']) ?>
                                    <?php if ($award['round_name']): ?><span class="muted">· <?= e($award['round_name']) ?></span><?php endif; ?>
                                    <?php if ($award['subject']): ?><span class="muted">· <?= e($award['subject']) ?></span><?php endif; ?>
                                    <?php if ($award['year']): ?><span class="muted">· <?= e($award['year']) ?></span><?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
