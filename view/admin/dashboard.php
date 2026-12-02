<?php /** @var array $stats @var array $recentSubmissions @var array $recentRuns */ ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:24px;margin:0 0 4px">Tổng quan</h1>
        <p class="muted small mb-0">Toàn bộ hoạt động của hub trong một màn hình.</p>
    </div>
    <div class="flex gap-8 wrap">
        <a class="btn btn-primary btn-sm" href="/admin/contests"><i class="fa-solid fa-plus"></i> Kỳ thi mới</a>
        <a class="btn btn-ghost btn-sm" href="/admin/problems"><i class="fa-solid fa-code"></i> Bài tập mới</a>
    </div>
</div>

<div class="grid grid-4 mb-24">
    <?php
    $cards = [
        ['Bài chờ chấm', $stats['ungraded'], 'fa-solid fa-inbox', 'amber', '/admin/submissions'],
        ['Tổng bài nộp', $stats['submissions'], 'fa-solid fa-paper-plane', 'brand', '/admin/submissions'],
        ['Lượt chấm code', $stats['runs'], 'fa-solid fa-terminal', 'green', '/admin/problems'],
        ['Kỳ thi', $stats['contests'], 'fa-regular fa-calendar-check', 'brand', '/admin/contests'],
    ];
    foreach ($cards as [$label, $value, $icon, $tone, $href]):
    ?>
        <a class="card card-hover stat-card" href="<?= $href ?>" style="color:inherit">
            <div class="stat-icon tone-<?= $tone ?>"><i class="<?= $icon ?>"></i></div>
            <div class="stat-value"><?= (int) $value ?></div>
            <div class="stat-label"><?= e($label) ?></div>
        </a>
    <?php endforeach; ?>
</div>

<div class="grid grid-2 mb-24">
    <div class="card">
        <div class="flex spread items-center mb-16">
            <h2 style="font-size:16px;margin:0">Bài nộp gần đây</h2>
            <a class="small" href="/admin/submissions">Xem tất cả</a>
        </div>
        <?php if (!$recentSubmissions): ?>
            <div class="empty" style="padding:24px"><p class="small">Chưa có bài nộp nào.</p></div>
        <?php else: ?>
            <?php foreach ($recentSubmissions as $sub): ?>
                <div class="flex spread items-center gap-12" style="padding:10px 0;border-top:1px solid var(--line)">
                    <div style="min-width:0">
                        <b class="small"><?= e($sub['student_name']) ?></b>
                        <div class="small muted" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                            <?= e($sub['contest_title'] ?? '—') ?>
                        </div>
                    </div>
                    <div class="flex gap-8 items-center nowrap">
                        <span class="small muted"><?= count($sub['files']) ?> tệp</span>
                        <?php if ($sub['score'] === null): ?>
                            <span class="tag tag-amber">Chờ chấm</span>
                        <?php else: ?>
                            <span class="tag tag-green"><?= e((string) $sub['score']) ?> đ</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="flex spread items-center mb-16">
            <h2 style="font-size:16px;margin:0">Lượt chấm code gần đây</h2>
            <a class="small" href="/admin/problems">Quản lý bài</a>
        </div>
        <?php if (!$recentRuns): ?>
            <div class="empty" style="padding:24px"><p class="small">Chưa có lượt chấm nào.</p></div>
        <?php else: ?>
            <?php foreach ($recentRuns as $run): ?>
                <div class="flex spread items-center gap-12" style="padding:10px 0;border-top:1px solid var(--line)">
                    <div style="min-width:0">
                        <b class="small mono"><?= e($run['code'] ?? '—') ?></b>
                        <div class="small muted"><?= e($run['student'] ?: 'Khách') ?></div>
                    </div>
                    <div class="flex gap-8 items-center nowrap">
                        <span class="verdict verdict-<?= e($run['verdict']) ?> small"><?= e($run['verdict']) ?></span>
                        <span class="small muted"><?= (int) $run['passed'] ?>/<?= (int) $run['total'] ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-4">
    <?php
    $smallCards = [
        ['Tài nguyên', $stats['resources'], '/admin/resources'],
        ['Thành tích', $stats['achievements'], '/admin/achievements'],
        ['Bài giảng', $stats['lessons'], '/admin/lessons'],
        ['Bài viết', $stats['posts'], '/admin/posts'],
    ];
    foreach ($smallCards as [$label, $value, $href]):
    ?>
        <a class="card card-hover" href="<?= $href ?>" style="color:inherit;text-align:center;padding:18px">
            <div style="font-size:22px;font-weight:800"><?= (int) $value ?></div>
            <div class="small muted"><?= e($label) ?></div>
        </a>
    <?php endforeach; ?>
</div>
