<?php /** @var array $rows @var bool $up @var string $siteUrl */ ?>

<section class="hub-section" style="padding-top:28px">
    <div class="hub-wrap" style="max-width:820px">
        <a class="small muted" href="/dmoj">&larr; Luyện code</a>
        <div class="flex spread items-center wrap gap-12 mt-8">
            <h1 style="font-size:24px;margin:0">
                <i class="fa-solid fa-ranking-star" style="color:var(--amber)"></i> Bảng xếp hạng
            </h1>
            <a class="btn btn-ghost btn-sm" href="<?= e($siteUrl) ?>/users/">
                Xem trên DMOJ <i class="fa-solid fa-arrow-up-right-from-square"></i>
            </a>
        </div>
        <p class="small muted">Số liệu đọc trực tiếp từ cơ sở dữ liệu của DMOJ site.</p>

        <?php if (!$up): ?>
            <div class="flash flash-error">Máy chủ DMOJ đang tắt nên số liệu có thể chưa cập nhật.</div>
        <?php endif; ?>

        <?php if (!$rows): ?>
            <div class="card empty">
                <i class="fa-solid fa-ranking-star"></i>
                <p>Chưa có ai giải bài. Hãy là người đầu tiên!</p>
                <a class="btn btn-primary btn-sm mt-16" href="<?= e($siteUrl) ?>/problems/">Vào luyện code</a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="hub-table">
                    <thead>
                        <tr>
                            <th style="width:56px">#</th>
                            <th>Học sinh</th>
                            <th class="text-right">Bài giải</th>
                            <th class="text-right">Lượt AC</th>
                            <th class="text-right">Lượt nộp</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $i => $row): ?>
                            <tr>
                                <td>
                                    <?php if ($i === 0): ?><span style="font-size:17px">🥇</span>
                                    <?php elseif ($i === 1): ?><span style="font-size:17px">🥈</span>
                                    <?php elseif ($i === 2): ?><span style="font-size:17px">🥉</span>
                                    <?php else: ?><span class="muted"><?= $i + 1 ?></span><?php endif; ?>
                                </td>
                                <td>
                                    <b><?= e($row['full_name'] ?: $row['username']) ?></b>
                                    <div class="small muted mono"><?= e($row['username']) ?></div>
                                </td>
                                <td class="text-right"><b style="color:var(--brand)"><?= (int) $row['solved'] ?></b></td>
                                <td class="text-right"><?= (int) $row['accepted'] ?></td>
                                <td class="text-right muted"><?= (int) $row['attempts'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
