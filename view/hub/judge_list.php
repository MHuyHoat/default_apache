<?php
/** @var array $problems @var bool $available @var array $topics @var string $topic
 *  @var array $byDifficulty @var int $total */
?>
<section class="hub-hero" style="padding:40px 0 32px">
    <div class="hub-wrap">
        <span class="eyebrow"><i class="fa-solid fa-terminal"></i> Luyện tập &amp; chấm code</span>
        <h1 style="font-size:clamp(24px,3vw,32px)">Luyện thuật toán cùng máy chấm</h1>
        <p class="lead" style="margin-bottom:0">
            Viết code Python, hệ thống chạy với bộ test và trả kết quả AC / WA / TLE / RTE ngay lập tức.
            Code chạy trong sandbox cách ly — không mạng, không đọc được file hệ thống.
        </p>

        <?php if ($total > 0): ?>
            <div class="flex gap-16 wrap mt-24">
                <div class="progress-chip">
                    <span class="dot" style="background:var(--green)"></span>
                    <b><?= (int) $byDifficulty['easy'] ?></b> bài dễ
                </div>
                <div class="progress-chip">
                    <span class="dot" style="background:var(--amber)"></span>
                    <b><?= (int) $byDifficulty['medium'] ?></b> trung bình
                </div>
                <div class="progress-chip">
                    <span class="dot" style="background:var(--red)"></span>
                    <b><?= (int) $byDifficulty['hard'] ?></b> khó
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="hub-section tight">
    <div class="hub-wrap">
        <?php if (!$available): ?>
            <div class="flash flash-error">
                Máy chấm chưa sẵn sàng trên server này (cần <code>bubblewrap</code> và <code>prlimit</code>).
                Bạn vẫn xem được đề bài nhưng chưa chấm được.
            </div>
        <?php endif; ?>

        <?php if ($topics): ?>
            <div class="flex gap-8 wrap mb-24">
                <a class="btn btn-sm <?= $topic === '' ? 'btn-primary' : 'btn-ghost' ?>" href="/judge">Tất cả</a>
                <?php foreach ($topics as $t): ?>
                    <a class="btn btn-sm <?= $topic === $t ? 'btn-primary' : 'btn-ghost' ?>"
                       href="/judge?topic=<?= urlencode($t) ?>"><?= e($t) ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!$problems): ?>
            <div class="card empty"><i class="fa-solid fa-code"></i><p>Chưa có bài tập nào.</p></div>
        <?php else: ?>
            <div class="grid grid-3">
                <?php foreach ($problems as $problem): ?>
                    <a class="card card-hover" href="/judge/<?= e($problem['code']) ?>" style="color:inherit">
                        <div class="flex spread items-center mb-8">
                            <span class="mono small muted"><?= e($problem['code']) ?></span>
                            <?php
                            $diffClass = match ($problem['difficulty']) {
                                'easy' => 'tag-green', 'medium' => 'tag-amber', 'hard' => 'tag-red', default => 'tag'
                            };
                            $diffLabel = match ($problem['difficulty']) {
                                'easy' => 'Dễ', 'medium' => 'Trung bình', 'hard' => 'Khó', default => $problem['difficulty']
                            };
                            ?>
                            <span class="tag <?= $diffClass ?>"><?= e($diffLabel) ?></span>
                        </div>
                        <h3 style="margin:0 0 6px;font-size:16px"><?= e($problem['title']) ?></h3>
                        <p class="small muted mb-0"><?= e(mb_substr($problem['statement'], 0, 90)) ?></p>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
