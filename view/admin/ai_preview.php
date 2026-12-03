<?php
/** @var array $doc @var array $outline @var array $theme */

/**
 * Render markdown nhẹ cho nội dung văn bản (đậm, nghiêng, code inline).
 * AI sinh nội dung có **đậm** và `code`, nếu chỉ htmlspecialchars thì hiện literal.
 */
if (!function_exists('aiInline')) {
    function aiInline(string $text): string
    {
        $safe = e($text);
        $safe = preg_replace('~\*\*(.+?)\*\*~u', '<strong>$1</strong>', $safe) ?? $safe;
        $safe = preg_replace('~(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])~u',
            '<em>$1</em>', $safe) ?? $safe;
        $safe = preg_replace('~`([^`]+)`~u', '<code>$1</code>', $safe) ?? $safe;
        return $safe;
    }
}
$isPptx = $doc['kind'] === 'pptx';
$slides  = (array) ($outline['slides'] ?? []);
$blocks  = (array) ($outline['blocks'] ?? []);
$count   = $isPptx ? count($slides) : count($blocks);
?>
<link rel="stylesheet" href="<?= asset('/assets/css/ai-preview.css') ?>">

<!-- ============ Thanh công cụ ============ -->
<div class="prev-bar">
    <div class="prev-bar-left">
        <a class="prev-back" href="/admin/ai/chat">
            <i class="fa-solid fa-arrow-left"></i> Trợ lý AI
        </a>
        <div class="prev-title-wrap">
            <h1 class="prev-title"><?= e($doc['title']) ?></h1>
            <div class="prev-meta">
                <span><i class="fa-regular <?= $isPptx ? 'fa-file-powerpoint' : 'fa-file-word' ?>"></i>
                    <?= $isPptx ? 'Bài trình bày' : 'Văn bản' ?></span>
                <span><i class="fa-solid fa-palette"></i> <?= e($theme['label']) ?></span>
                <span><i class="fa-solid fa-layer-group"></i> <?= $count ?> <?= $isPptx ? 'slide' : 'khối' ?></span>
                <span><i class="fa-solid fa-database"></i>
                    <?= number_format((int) $doc['size_bytes'] / 1024, 1) ?> KB</span>
            </div>
        </div>
    </div>
    <div class="prev-bar-right">
        <?php if ($isPptx): ?>
            <button class="prev-btn" type="button" id="pv-grid" title="Xem dạng lưới">
                <i class="fa-solid fa-table-cells-large"></i>
            </button>
            <button class="prev-btn" type="button" id="pv-list" title="Xem từng slide lớn">
                <i class="fa-solid fa-square"></i>
            </button>
        <?php endif; ?>
        <a class="prev-btn prev-btn-primary" href="/admin/ai/file/<?= (int) $doc['id'] ?>">
            <i class="fa-solid fa-download"></i> Tải về
        </a>
    </div>
</div>

<?php if ($isPptx): ?>
    <?php
    $t = $theme;
    $grad = 'linear-gradient(135deg,#' . e($t['bg']) . ' 0%,#' . e($t['bg2']) . ' 100%)';
    ?>

    <div class="prev-stage" id="prev-stage" data-view="grid">
        <?php foreach ($slides as $i => $s): ?>
            <?php
            $lay      = (string) ($s['layout'] ?? 'content');
            $isCover  = $lay === 'cover';
            $isSect   = $lay === 'section';
            $isQuote  = $lay === 'quote';
            $isStats  = $lay === 'stats';
            $dark     = $lay !== 'content' || true;
            ?>
            <div class="sl" data-index="<?= $i ?>">
                <div class="sl-canvas" style="background:<?= ($isCover || $isSect || $isQuote) ? $grad : '#' . e($t['bg']) ?>;color:#<?= e($t['ink']) ?>">

                    <?php if ($isCover || $isSect || $isQuote): ?>
                        <span class="sl-blob" style="background:#<?= e($t['accent']) ?>"></span>
                    <?php endif; ?>

                    <?php if ($lay === 'content'): ?>
                        <span class="sl-topline" style="background:#<?= e($t['accent']) ?>"></span>
                    <?php endif; ?>

                    <span class="sl-num" style="color:#<?= e($t['ink_soft']) ?>">
                        <?= $i + 1 ?>/<?= count($slides) ?>
                    </span>

                    <?php if ($isCover): ?>
                        <span class="sl-chip" style="background:#<?= e($t['surface']) ?>;color:#<?= e($t['accent2']) ?>">
                            MAI HUY HOẠT
                        </span>
                        <div class="sl-h1"><?= e((string) ($s['title'] ?? '')) ?></div>
                        <span class="sl-rule" style="background:#<?= e($t['accent']) ?>"></span>
                        <div class="sl-sub" style="color:#<?= e($t['ink_soft']) ?>"><?= e((string) ($s['subtitle'] ?? '')) ?></div>

                    <?php elseif ($isSect): ?>
                        <div class="sl-bignum" style="color:#<?= e($t['accent']) ?>">
                            <?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?>
                        </div>
                        <span class="sl-rule" style="background:#<?= e($t['accent2']) ?>"></span>
                        <div class="sl-h2"><?= e((string) ($s['title'] ?? '')) ?></div>
                        <div class="sl-sub" style="color:#<?= e($t['ink_soft']) ?>"><?= e((string) ($s['subtitle'] ?? '')) ?></div>

                    <?php elseif ($isQuote): ?>
                        <span class="sl-quote-bar" style="background:#<?= e($t['accent']) ?>">
                            <i style="background:#<?= e($t['accent2']) ?>"></i>
                        </span>
                        <div class="sl-quote"><?= e((string) ($s['text'] ?? $s['title'] ?? '')) ?></div>
                        <?php if (!empty($s['subtitle'])): ?>
                            <div class="sl-quote-by" style="color:#<?= e($t['ink_soft']) ?>">
                                <span style="background:#<?= e($t['accent2']) ?>"></span>
                                <?= e((string) $s['subtitle']) ?>
                            </div>
                        <?php endif; ?>

                    <?php elseif ($isStats): ?>
                        <div class="sl-h2" style="margin-bottom:18px"><?= e((string) ($s['title'] ?? '')) ?></div>
                        <div class="sl-stats">
                            <?php foreach ((array) ($s['stats'] ?? []) as $st): ?>
                                <div class="sl-stat" style="background:#<?= e($t['surface']) ?>;border-top-color:#<?= e($t['accent']) ?>">
                                    <b style="color:#<?= e($t['accent2']) ?>"><?= e((string) ($st['value'] ?? '')) ?></b>
                                    <i style="color:#<?= e($t['ink_soft']) ?>"><?= e((string) ($st['label'] ?? '')) ?></i>
                                </div>
                            <?php endforeach; ?>
                        </div>

                    <?php else: ?>
                        <div class="sl-h2"><?= e((string) ($s['title'] ?? '')) ?></div>
                        <span class="sl-rule-sm" style="background:#<?= e($t['accent2']) ?>"></span>
                        <div class="sl-card" style="background:#<?= e($t['surface']) ?>;border-left-color:#<?= e($t['accent']) ?>">
                            <ul>
                                <?php foreach ((array) ($s['bullets'] ?? []) as $b): ?>
                                    <li style="--dot:#<?= e($t['accent2']) ?>"><?= aiInline((string) $b) ?></li>
                                <?php endforeach; ?>
                                <?php if (!empty($s['text'])): ?>
                                    <li style="--dot:#<?= e($t['ink_soft']) ?>"><?= aiInline((string) $s['text']) ?></li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <span class="sl-brand" style="color:#<?= e($t['ink_soft']) ?>">Mai Huy Hoạt</span>
                </div>
                <div class="sl-caption">
                    <b><?= $i + 1 ?>.</b> <?= e((string) ($s['title'] ?? $s['text'] ?? 'Slide')) ?>
                    <span class="sl-tag"><?= e($lay) ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

<?php else: ?>
    <!-- ============ Văn bản Word ============ -->
    <div class="prev-paper-wrap">
        <div class="prev-paper">
            <div class="prev-paper-head">
                <h2><?= e((string) ($outline['title'] ?? $doc['title'])) ?></h2>
                <?php if (!empty($outline['subtitle'])): ?>
                    <p><?= e((string) $outline['subtitle']) ?></p>
                <?php endif; ?>
            </div>

            <?php foreach ($blocks as $b): ?>
                <?php
                $type = (string) ($b['type'] ?? 'p');
                $text = (string) ($b['text'] ?? '');
                ?>
                <?php if ($type === 'h1'): ?>
                    <h3 class="pp-h1" style="color:#<?= e($theme['accent']) ?>"><?= aiInline($text) ?></h3>
                <?php elseif ($type === 'h2'): ?>
                    <h4 class="pp-h2"><?= aiInline($text) ?></h4>
                <?php elseif ($type === 'h3'): ?>
                    <h5 class="pp-h3"><?= aiInline($text) ?></h5>
                <?php elseif ($type === 'bullet'): ?>
                    <div class="pp-li"><span>•</span><span><?= aiInline($text) ?></span></div>
                <?php elseif ($type === 'number'): ?>
                    <div class="pp-li pp-num"><span>–</span><span><?= aiInline($text) ?></span></div>
                <?php elseif ($type === 'quote'): ?>
                    <blockquote class="pp-quote" style="border-left-color:#<?= e($theme['accent']) ?>">
                        <?= aiInline($text) ?>
                    </blockquote>
                <?php elseif ($type === 'code'): ?>
                    <pre class="pp-code"><?= e($text) ?></pre>
                <?php elseif ($type === 'table'): ?>
                    <table class="pp-table">
                        <?php foreach ((array) ($b['rows'] ?? []) as $ri => $row): ?>
                            <tr>
                                <?php foreach ((array) $row as $cell): ?>
                                    <?php if ($ri === 0): ?>
                                        <th style="background:#<?= e($theme['accent']) ?>"><?= e((string) $cell) ?></th>
                                    <?php else: ?>
                                        <td><?= e((string) $cell) ?></td>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php elseif ($type === 'pagebreak'): ?>
                    <hr class="pp-break">
                <?php else: ?>
                    <p class="pp-p"><?= aiInline($text) ?></p>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<script>
(function () {
    var stage = document.getElementById('prev-stage');
    var gridBtn = document.getElementById('pv-grid');
    var listBtn = document.getElementById('pv-list');
    if (!stage) { return; }

    function setView(v) {
        stage.dataset.view = v;
        if (gridBtn) { gridBtn.classList.toggle('is-on', v === 'grid'); }
        if (listBtn) { listBtn.classList.toggle('is-on', v === 'list'); }
        try { localStorage.setItem('pv-view', v); } catch (e) {}
    }

    var saved = 'grid';
    try { saved = localStorage.getItem('pv-view') || 'grid'; } catch (e) {}
    setView(saved);

    gridBtn && gridBtn.addEventListener('click', function () { setView('grid'); });
    listBtn && listBtn.addEventListener('click', function () { setView('list'); });

    // Bấm slide để phóng to / thu nhỏ
    stage.querySelectorAll('.sl-canvas').forEach(function (c) {
        c.addEventListener('click', function () {
            var cell = c.parentElement;
            var big = cell.classList.contains('is-zoom');
            stage.querySelectorAll('.sl.is-zoom').forEach(function (x) { x.classList.remove('is-zoom'); });
            if (!big) {
                cell.classList.add('is-zoom');
                cell.scrollIntoView({block: 'center', behavior: 'smooth'});
            }
        });
    });
})();
</script>
