<?php /** @var array $upcoming @var array $past */ ?>

<section class="hub-hero" style="padding:40px 0 32px">
    <div class="hub-wrap">
        <span class="eyebrow"><i class="fa-solid fa-clipboard-list"></i> Lịch thi</span>
        <h1 style="font-size:clamp(24px,3vw,32px)">Lịch thi &amp; kiểm tra</h1>
        <p class="lead" style="margin-bottom:0">
            Toàn bộ kỳ thi sắp tới: thời gian, phòng thi và thời lượng. Nhớ có mặt trước 15 phút.
        </p>
    </div>
</section>

<section class="hub-section tight">
    <div class="hub-wrap">
        <div class="section-head">
            <div><h2>Kỳ thi sắp tới</h2></div>
            <a class="btn btn-primary btn-sm" href="/ky-thi"><i class="fa-solid fa-paper-plane"></i> Nộp bài</a>
        </div>

        <?php if (!$upcoming): ?>
            <div class="card empty">
                <i class="fa-regular fa-calendar-check"></i>
                <p>Chưa có kỳ thi nào được lên lịch.</p>
            </div>
        <?php else: ?>
            <div class="grid" style="gap:12px">
                <?php foreach ($upcoming as $exam): ?>
                    <?php
                    $ts = strtotime($exam['exam_date']);
                    $days = (int) floor(($ts - time()) / 86400);
                    ?>
                    <div class="card exam-row">
                        <div class="exam-date">
                            <div class="d"><?= date('d', $ts) ?></div>
                            <div class="m">Th<?= date('n', $ts) ?></div>
                        </div>
                        <div style="flex:1;min-width:0">
                            <div class="flex gap-8 items-center wrap mb-8">
                                <b><?= e($exam['title']) ?></b>
                                <?php if ($exam['class_name']): ?>
                                    <span class="tag tag-brand"><?= e($exam['class_name']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="flex gap-16 small muted wrap">
                                <span><i class="fa-regular fa-clock"></i> <?= date('H:i', $ts) ?> · <?= (int) $exam['duration_min'] ?> phút</span>
                                <?php if ($exam['room']): ?>
                                    <span><i class="fa-solid fa-location-dot"></i> <?= e($exam['room']) ?></span>
                                <?php endif; ?>
                                <span class="<?= $days <= 2 ? 'text-danger' : '' ?>" style="<?= $days <= 2 ? 'color:var(--red)' : '' ?>">
                                    <?= $days <= 0 ? 'Hôm nay' : "Còn $days ngày" ?>
                                </span>
                            </div>
                            <?php if ($exam['note']): ?>
                                <p class="small muted mb-0 mt-8"><?= e($exam['note']) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($past): ?>
            <div class="section-head mt-24">
                <div><h2 style="font-size:18px">Đã diễn ra</h2></div>
            </div>
            <div class="table-wrap">
                <table class="hub-table">
                    <thead><tr><th>Kỳ thi</th><th>Lớp</th><th>Ngày</th><th>Phòng</th></tr></thead>
                    <tbody>
                        <?php foreach ($past as $exam): ?>
                            <tr>
                                <td><?= e($exam['title']) ?></td>
                                <td class="small"><?= e($exam['class_name'] ?: '—') ?></td>
                                <td class="small nowrap"><?= vn_date($exam['exam_date'], 'd/m/Y') ?></td>
                                <td class="small"><?= e($exam['room'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
