<?php /** @var array $rows @var bool $signedIn @var bool $isStudent @var bool $showNames @var string $siteUrl @var bool $up */ ?>

<section class="hub-section" style="padding-top:28px">
    <div class="hub-wrap">
        <a class="small muted" href="/dmoj">&larr; Luyện code</a>
        <h1 style="font-size:24px;margin:8px 0 4px">
            <?= $isStudent ? 'Bài nộp của tôi' : 'Bài nộp trên DMOJ' ?>
        </h1>
        <p class="small muted">
            Đọc trực tiếp từ cơ sở dữ liệu DMOJ —
            <a href="<?= e($siteUrl) ?>/submissions/">xem trên DMOJ</a>
        </p>

        <?php if (!$signedIn): ?>
            <div class="flash flash-info">
                Đang xem <b>bài nộp công khai</b> trên DMOJ.
                <a href="/login" style="font-weight:700">Đăng nhập</a> để xem bài nộp của riêng bạn.
            </div>
        <?php endif; ?>

        <?php if (!$rows): ?>
            <div class="card empty">
                <i class="fa-solid fa-paper-plane"></i>
                <p>Chưa có bài nộp nào.</p>
                <a class="btn btn-primary btn-sm mt-16" href="<?= e($siteUrl) ?>/problems/">Làm bài ngay</a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="hub-table">
                    <thead>
                        <tr>
                            <th>Nộp lúc</th><th>Bài</th>
                            <?php if (!$isStudent && $showNames): ?><th>Học sinh</th><?php endif; ?>
                            <th>Ngôn ngữ</th><th>Kết quả</th><th class="text-right">Điểm</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td class="small nowrap"><?= vn_date($row['date'] ?? null) ?></td>
                                <td>
                                    <a class="mono small" href="<?= e($siteUrl) ?>/problem/<?= urlencode((string) $row['code']) ?>">
                                        <?= e((string) $row['code']) ?>
                                    </a>
                                    <div class="small muted"><?= e((string) ($row['problem_name'] ?? '')) ?></div>
                                </td>
                                <?php if (!$isStudent && $showNames): ?>
                                    <td class="small"><?= e($row['full_name'] ?: $row['username'] ?: '—') ?></td>
                                <?php endif; ?>
                                <td><span class="tag"><?= e((string) ($row['language'] ?? '—')) ?></span></td>
                                <td>
                                    <b class="verdict verdict-<?= e((string) $row['result']) ?>">
                                        <?= e((string) ($row['result'] ?: 'Đang chờ')) ?>
                                    </b>
                                </td>
                                <td class="text-right">
                                    <?= $row['points'] !== null ? (float) $row['points'] : '—' ?>
                                    <?php if ($row['time'] !== null): ?>
                                        <div class="small muted mono"><?= number_format((float) $row['time'], 2) ?>s</div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
