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
<link rel="stylesheet" href="<?= asset('/assets/css/ai-chat.css') ?>">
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
    <div class="prev-stage" id="prev-stage" data-view="grid">
        <div class="prev-loading"><i class="fa-solid fa-spinner fa-spin"></i> Đang vẽ slide…</div>
    </div>

    <script>
    window.PREVIEW_DOC = {
        id: <?= (int) $doc['id'] ?>,
        theme: <?= json_encode((string) $doc['theme']) ?>,
        slides: <?= json_encode($slides, JSON_UNESCAPED_UNICODE) ?>
    };
    </script>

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

<script src="<?= asset('/assets/js/ai-slides.js') ?>"></script>
<script>
(function () {
    var stage = document.getElementById('prev-stage');
    var gridBtn = document.getElementById('pv-grid');
    var listBtn = document.getElementById('pv-list');

    function setView(v) {
        if (stage) { stage.dataset.view = v; }
        if (gridBtn) { gridBtn.classList.toggle('is-on', v === 'grid'); }
        if (listBtn) { listBtn.classList.toggle('is-on', v === 'list'); }
        try { localStorage.setItem('pv-view', v); } catch (e) {}
    }

    var saved = 'grid';
    try { saved = localStorage.getItem('pv-view') || 'grid'; } catch (e) {}
    setView(saved);

    gridBtn && gridBtn.addEventListener('click', function () { setView('grid'); });
    listBtn && listBtn.addEventListener('click', function () { setView('list'); });

    var doc = window.PREVIEW_DOC;
    if (!stage || !doc || !window.SlideStudio) { return; }

    stage.innerHTML = '';
    (doc.slides || []).forEach(function (s, i) {
        var cell = document.createElement('div');
        cell.className = 'sl-cell';

        var canvas = window.SlideStudio.renderSlide(s, i, doc.slides.length, doc.theme, {});
        cell.appendChild(canvas);

        var cap = document.createElement('div');
        cap.className = 'sl-caption';
        cap.innerHTML = '<b>' + (i + 1) + '.</b> '
            + String(s.title || s.text || 'Slide').replace(/\*\*/g, '')
            + '<span class="sl-tag">' + window.SlideStudio.esc(
                (window.SlideStudio.LAYOUT_LABEL || {})[s.layout] || s.layout || 'content') + '</span>';
        cell.appendChild(cap);

        canvas.addEventListener('click', function () {
            var big = cell.classList.contains('is-zoom');
            stage.querySelectorAll('.sl-cell.is-zoom').forEach(function (x) { x.classList.remove('is-zoom'); });
            if (!big) {
                cell.classList.add('is-zoom');
                cell.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
        });

        stage.appendChild(cell);
    });
})();
</script>
