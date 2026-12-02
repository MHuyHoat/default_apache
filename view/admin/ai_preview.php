<?php /** @var array $doc @var array $outline @var array $theme */ ?>

<div class="flex spread items-center mb-16 wrap gap-12">
    <div>
        <a class="small muted" href="/admin/ai/chat">&larr; Trợ lý AI</a>
        <h1 style="font-size:20px;margin:6px 0 3px"><?= e($doc['title']) ?></h1>
        <p class="muted small mb-0">
            <?= $doc['kind'] === 'pptx' ? 'Bài trình bày' : 'Văn bản' ?> ·
            bộ màu <?= e($theme['label']) ?> ·
            <?= number_format((int) $doc['size_bytes'] / 1024, 1) ?> KB
        </p>
    </div>
    <a class="btn btn-primary" href="/admin/ai/file/<?= (int) $doc['id'] ?>">
        <i class="fa-solid fa-download"></i> Tải về
    </a>
</div>

<?php if ($doc['kind'] === 'pptx'): ?>
    <?php $slides = $outline['slides'] ?? []; ?>
    <div class="flash flash-info mb-16">
        Xem trước <?= count($slides) ?> slide. Bản tải về là PowerPoint thật, mở được bằng
        PowerPoint/Google Slides để chỉnh sửa tiếp.
    </div>

    <div style="display:grid;gap:18px">
        <?php foreach ($slides as $i => $s): ?>
            <?php
            $layout = (string) ($s['layout'] ?? 'content');
            $isCover = $layout === 'cover';
            $isSection = $layout === 'section';
            ?>
            <div style="
                aspect-ratio:16/9;
                border-radius:14px;
                padding:<?= $isCover ? '46px' : '30px' ?>;
                display:flex;flex-direction:column;
                justify-content:<?= $isCover || $isSection ? 'center' : 'flex-start' ?>;
                background:<?= $isCover || $isSection
                    ? 'linear-gradient(135deg, #' . e($theme['bg']) . ' 0%, #' . e($theme['bg2']) . ' 100%)'
                    : '#' . e($theme['bg']) ?>;
                color:#<?= e($theme['ink']) ?>;
                border:1px solid rgba(148,163,184,.22);
                position:relative;overflow:hidden;
                box-shadow:0 10px 30px rgba(15,23,42,.10);
            ">
                <?php if ($isCover || $isSection): ?>
                    <span style="position:absolute;right:-70px;top:-70px;width:260px;height:260px;border-radius:50%;
                        background:#<?= e($theme['accent']) ?>;opacity:.22"></span>
                <?php endif; ?>

                <div style="position:absolute;right:14px;bottom:10px;font-size:11px;
                     color:#<?= e($theme['ink_soft']) ?>"><?= $i + 1 ?>/<?= count($slides) ?></div>

                <?php if ($isCover): ?>
                    <div style="font-size:12px;font-weight:700;color:#<?= e($theme['accent2']) ?>;
                         letter-spacing:.06em;margin-bottom:14px">MAI HUY HOẠT</div>
                    <div style="font-size:28px;font-weight:800;line-height:1.22;margin-bottom:10px">
                        <?= e((string) ($s['title'] ?? '')) ?>
                    </div>
                    <div style="width:70px;height:3px;background:#<?= e($theme['accent']) ?>;margin:12px 0"></div>
                    <div style="font-size:14px;color:#<?= e($theme['ink_soft']) ?>">
                        <?= e((string) ($s['subtitle'] ?? '')) ?>
                    </div>

                <?php elseif ($isSection): ?>
                    <div style="font-size:52px;font-weight:800;color:#<?= e($theme['accent']) ?>;
                         line-height:1;margin-bottom:14px"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></div>
                    <div style="font-size:24px;font-weight:800;margin-bottom:8px">
                        <?= e((string) ($s['title'] ?? '')) ?>
                    </div>
                    <div style="font-size:13px;color:#<?= e($theme['ink_soft']) ?>">
                        <?= e((string) ($s['subtitle'] ?? '')) ?>
                    </div>

                <?php elseif ($layout === 'quote'): ?>
                    <div style="font-size:22px;font-style:italic;line-height:1.5">
                        <?= e((string) ($s['text'] ?? $s['title'] ?? '')) ?>
                    </div>
                    <?php if (!empty($s['subtitle'])): ?>
                        <div style="font-size:13px;margin-top:16px;color:#<?= e($theme['ink_soft']) ?>">
                            — <?= e((string) $s['subtitle']) ?>
                        </div>
                    <?php endif; ?>

                <?php elseif ($layout === 'stats'): ?>
                    <div style="font-size:21px;font-weight:800;margin-bottom:20px">
                        <?= e((string) ($s['title'] ?? '')) ?>
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(<?= max(1, count((array) ($s['stats'] ?? []))) ?>,1fr);gap:14px">
                        <?php foreach ((array) ($s['stats'] ?? []) as $st): ?>
                            <div style="background:#<?= e($theme['surface']) ?>;border-radius:12px;padding:16px;
                                 border-top:3px solid #<?= e($theme['accent']) ?>">
                                <div style="font-size:26px;font-weight:800;color:#<?= e($theme['accent2']) ?>">
                                    <?= e((string) ($st['value'] ?? '')) ?>
                                </div>
                                <div style="font-size:12px;color:#<?= e($theme['ink_soft']) ?>;margin-top:4px">
                                    <?= e((string) ($st['label'] ?? '')) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                <?php else: ?>
                    <div style="font-size:21px;font-weight:800;margin-bottom:6px">
                        <?= e((string) ($s['title'] ?? '')) ?>
                    </div>
                    <div style="width:60px;height:3px;background:#<?= e($theme['accent2']) ?>;margin:10px 0 18px"></div>
                    <ul style="margin:0;padding-left:20px;font-size:14px;line-height:1.85">
                        <?php foreach ((array) ($s['bullets'] ?? []) as $b): ?>
                            <li><?= e((string) $b) ?></li>
                        <?php endforeach; ?>
                        <?php if (!empty($s['text'])): ?>
                            <li style="color:#<?= e($theme['ink_soft']) ?>"><?= e((string) $s['text']) ?></li>
                        <?php endif; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

<?php else: ?>
    <?php $blocks = $outline['blocks'] ?? []; ?>
    <div class="flash flash-info mb-16">
        Xem trước <?= count($blocks) ?> khối nội dung. Bản tải về là Word thật (.docx).
    </div>
    <div style="max-width:820px;background:#fff;border:1px solid var(--line);border-radius:14px;padding:48px 52px;
                box-shadow:0 10px 30px rgba(15,23,42,.06);line-height:1.75">
        <div style="text-align:center;margin-bottom:34px">
            <div style="font-size:26px;font-weight:800;margin-bottom:6px"><?= e((string) ($outline['title'] ?? '')) ?></div>
            <?php if (!empty($outline['subtitle'])): ?>
                <div style="font-size:13px;color:#64748b"><?= e((string) $outline['subtitle']) ?></div>
            <?php endif; ?>
        </div>

        <?php foreach ($blocks as $b): ?>
            <?php
            $type = (string) ($b['type'] ?? 'p');
            $text = (string) ($b['text'] ?? '');
            ?>
            <?php if ($type === 'h1'): ?>
                <h2 style="font-size:19px;margin:24px 0 10px;color:#<?= e($theme['accent']) ?>"><?= e($text) ?></h2>
            <?php elseif ($type === 'h2'): ?>
                <h3 style="font-size:16.5px;margin:20px 0 8px"><?= e($text) ?></h3>
            <?php elseif ($type === 'h3'): ?>
                <h4 style="font-size:15px;margin:16px 0 6px"><?= e($text) ?></h4>
            <?php elseif ($type === 'bullet'): ?>
                <div style="padding-left:22px;position:relative;margin-bottom:6px">
                    <span style="position:absolute;left:6px">•</span><?= e($text) ?>
                </div>
            <?php elseif ($type === 'number'): ?>
                <div style="padding-left:22px;position:relative;margin-bottom:6px">
                    <span style="position:absolute;left:2px;color:#94a3b8">–</span><?= e($text) ?>
                </div>
            <?php elseif ($type === 'quote'): ?>
                <blockquote style="border-left:3px solid #<?= e($theme['accent']) ?>;margin:14px 0;
                        padding:4px 0 4px 16px;color:#475569;font-style:italic"><?= e($text) ?></blockquote>
            <?php elseif ($type === 'code'): ?>
                <pre style="background:#0f172a;color:#e2e8f0;padding:14px 16px;border-radius:9px;
                     overflow-x:auto;font-size:13px"><?= e($text) ?></pre>
            <?php elseif ($type === 'table'): ?>
                <table style="width:100%;border-collapse:collapse;margin:14px 0;font-size:13.5px">
                    <?php foreach ((array) ($b['rows'] ?? []) as $ri => $row): ?>
                        <tr>
                            <?php foreach ((array) $row as $cell): ?>
                                <?php if ($ri === 0): ?>
                                    <th style="border:1px solid var(--line);padding:8px 11px;
                                        background:#<?= e($theme['accent']) ?>;color:#fff;text-align:left">
                                        <?= e((string) $cell) ?></th>
                                <?php else: ?>
                                    <td style="border:1px solid var(--line);padding:8px 11px">
                                        <?= e((string) $cell) ?></td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php elseif ($type === 'pagebreak'): ?>
                <hr style="border:none;border-top:1px dashed var(--line);margin:26px 0">
            <?php else: ?>
                <p style="margin:0 0 12px"><?= e($text) ?></p>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
