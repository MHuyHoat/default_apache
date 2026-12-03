/* ============================================================
   Slide Studio — xem trước, duyệt kịch bản, sửa và xuất slide
   Dùng trong /admin/ai/chat

   Bộ render này cố ý vẽ ĐÚNG bố cục như service/Ai/PptxBuilder.php
   (cùng tỉ lệ, cùng vị trí) để người dùng thấy trước tệp .pptx sẽ ra sao.
   ============================================================ */
(function () {
    'use strict';

    /* Bảng màu — đồng bộ service/Ai/Theme.php (chỉ các trường cần cho CSS) */
    var THEMES = {
        midnight: { mode: 'dark', bg: '#0E2438', bg2: '#123A52', surface: '#17334A', surface2: '#1E405A', accent: '#2DD4BF', accent2: '#38BDF8', accent3: '#A78BFA', ink: '#FFFFFF', soft: '#A9C2D6', line: '#2A4A63', grad: 'linear-gradient(135deg,#0E2438 0%,#2DD4BF 130%)' },
        aurora:   { mode: 'dark', bg: '#0B1020', bg2: '#1E1B4B', surface: '#161B33', surface2: '#1E2545', accent: '#6366F1', accent2: '#22D3EE', accent3: '#F472B6', ink: '#F8FAFC', soft: '#A5B4FC', line: '#2A3358', grad: 'linear-gradient(135deg,#6366F1 0%,#22D3EE 100%)' },
        ocean:    { mode: 'dark', bg: '#071C33', bg2: '#0C2E4F', surface: '#10314F', surface2: '#164068', accent: '#38BDF8', accent2: '#818CF8', accent3: '#34D399', ink: '#F0F9FF', soft: '#9FC4DE', line: '#1E4468', grad: 'linear-gradient(135deg,#38BDF8 0%,#818CF8 100%)' },
        sunrise:  { mode: 'dark', bg: '#1A0F0A', bg2: '#451A03', surface: '#2A1408', surface2: '#3A1C0B', accent: '#F97316', accent2: '#FBBF24', accent3: '#FB7185', ink: '#FFFBF5', soft: '#FDBA74', line: '#4A2710', grad: 'linear-gradient(135deg,#F97316 0%,#FBBF24 100%)' },
        forest:   { mode: 'dark', bg: '#06140F', bg2: '#064E3B', surface: '#0B241B', surface2: '#123024', accent: '#10B981', accent2: '#A3E635', accent3: '#22D3EE', ink: '#F0FDF4', soft: '#6EE7B7', line: '#17402F', grad: 'linear-gradient(135deg,#10B981 0%,#A3E635 100%)' },
        rose:     { mode: 'dark', bg: '#1A0714', bg2: '#4C0519', surface: '#2A0C1E', surface2: '#3A1028', accent: '#F43F5E', accent2: '#FB923C', accent3: '#C084FC', ink: '#FFF1F2', soft: '#FDA4AF', line: '#4A1226', grad: 'linear-gradient(135deg,#F43F5E 0%,#FB923C 100%)' },
        graphite: { mode: 'dark', bg: '#0B0B0D', bg2: '#1C1C22', surface: '#16161B', surface2: '#22222A', accent: '#FACC15', accent2: '#F8FAFC', accent3: '#94A3B8', ink: '#FAFAFA', soft: '#A1A1AA', line: '#2C2C36', grad: 'linear-gradient(135deg,#FACC15 0%,#A3A3A3 100%)' },
        canvas:   { mode: 'light', bg: '#FFFBF3', bg2: '#FBEEDC', surface: '#FFF3E2', surface2: '#F7E4CC', accent: '#E4572E', accent2: '#1E7A6B', accent3: '#C2410C', ink: '#1F2937', soft: '#6B5B4B', line: '#E7D8C3', grad: 'linear-gradient(135deg,#E4572E 0%,#1E7A6B 100%)' },
        paper:    { mode: 'light', bg: '#FFFFFF', bg2: '#F8FAFC', surface: '#F1F5F9', surface2: '#E2E8F0', accent: '#2563EB', accent2: '#0EA5E9', accent3: '#7C3AED', ink: '#0F172A', soft: '#475569', line: '#E2E8F0', grad: 'linear-gradient(135deg,#2563EB 0%,#0EA5E9 100%)' },
        sky:      { mode: 'light', bg: '#F2F8FF', bg2: '#E0EFFE', surface: '#FFFFFF', surface2: '#DBEAFE', accent: '#0284C7', accent2: '#0F766E', accent3: '#6366F1', ink: '#0C2A44', soft: '#4A6B85', line: '#D5E5F5', grad: 'linear-gradient(135deg,#0284C7 0%,#0F766E 100%)' }
    };

    var LAYOUT_LABEL = {
        cover: 'Bìa', image: 'Ảnh lớn', content: 'Nội dung', split: 'Ảnh + chữ',
        stats: 'Số liệu', cards: '3 thẻ', steps: 'Các bước', gallery: 'Thư viện ảnh',
        compare: 'Đối chiếu', timeline: 'Lộ trình', agenda: 'Mục lục',
        section: 'Chuyển mục', quote: 'Trích dẫn', closing: 'Kết'
    };

    /* Slide gốc 16:9 = 960 x 540 px khi xem; mọi kích thước tính theo % nên
       khung co giãn thế nào cũng đúng tỉ lệ như bản .pptx. */
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /** Bóc **từ khoá** thành <b> tô màu nhấn, giống run trong PPTX. */
    function rich(text, accent) {
        var s = esc(text || '');
        s = s.replace(/\*\*(.+?)\*\*/g, function (m, inner) {
            return '<b style="color:' + accent + '">' + inner + '</b>';
        });
        s = s.replace(/\*\*(?:)/g, '');
        return s;
    }

    /** Chia chữ thành dòng ước lượng để canh giữa khối (như bản pptx). */
    function estLines(text, charsPerLine) {
        return Math.max(1, Math.ceil(String(text || '').length / Math.max(8, charsPerLine)));
    }

    function imgUrl(file) {
        return file ? '/admin/ai/image/' + file : '';
    }

    /** Ảnh nền phủ kín khung, có lớp phủ gradient như bản pptx. */
    function bgImage(file, overlay) {
        var u = imgUrl(file);
        if (!u) { return ''; }
        return '<span class="sl-img" style="background-image:url(\'' + u + '\')"></span>'
            + '<span class="sl-scrim" style="background:' + overlay + '"></span>';
    }

    /* ---------------- Vẽ 1 slide ---------------- */
    function renderSlide(slide, idx, total, theme, opts) {
        opts = opts || {};
        var t = THEMES[theme] || THEMES.midnight;
        var layout = slide.layout || 'content';
        var brand = opts.brand || 'Mai Huy Hoạt';
        var file = slide.image_file || '';

        var el = document.createElement('div');
        el.className = 'sl';
        el.dataset.index = idx;
        el.dataset.layout = layout;
        el.style.color = t.ink;
        el.style.background = t.bg;
        el.style.fontFamily = 'system-ui,-apple-system,"Segoe UI",Roboto,sans-serif';

        // Khớp PptxBuilder::scrim(): tối bên trái, có thêm lớp tối đều 24%
        var scrimLeft = 'linear-gradient(90deg,rgba(0,0,0,.72) 0%,rgba(0,0,0,.40) 58%,rgba(0,0,0,.24) 100%)';
        var scrimFull = 'rgba(0,0,0,.6)';
        var scrimBottom = 'linear-gradient(0deg,rgba(0,0,0,.72) 0%,rgba(0,0,0,.1) 45%,rgba(0,0,0,0) 100%)';
        var html = '';

        switch (layout) {
            case 'cover':
                html += bgImage(file, scrimLeft) || '<span class="sl-blob" style="background:' + t.accent + ';opacity:.18"></span>';
                html += '<div class="sl-brand-chip" style="color:' + t.accent + '">' + esc(brand).toUpperCase() + '</div>';
                html += '<div class="sl-cover-title" style="color:' + t.ink + '">' + rich(slide.title, t.accent) + '</div>';
                html += '<div class="sl-rule" style="background:' + t.accent + '"></div>';
                if (slide.subtitle) {
                    html += '<div class="sl-cover-sub" style="color:' + t.soft + '">' + esc(slide.subtitle) + '</div>';
                }
                break;

            case 'image':
                html += imagePlacement(slide, t, file, scrimLeft);
                break;

            case 'portrait':
                html += '<span class="sl-blob" style="background:' + t.accent + ';opacity:.10;left:-18%;top:auto;bottom:-24%"></span>'
                    + '<div class="sl-portrait">'
                    + '<div class="sl-portrait-fig">'
                    + '<span class="sl-portrait-ring" style="background:' + t.accent + '"></span>'
                    + '<span class="sl-portrait-img" style="background:'
                        + (file ? 'url(\'' + imgUrl(file) + '\') center/cover' : t.surface) + '"></span>'
                    + '</div>'
                    + '<div class="sl-portrait-body">'
                    + (slide.subtitle ? '<span class="sl-portrait-kicker" style="color:' + t.accent + '">'
                        + esc(slide.subtitle).toUpperCase() + '</span>' : '')
                    + '<span class="sl-h1" style="color:' + t.ink + '">' + rich(slide.title, t.accent) + '</span>'
                    + '<span class="sl-rule-sm" style="background:' + t.accent2 + '"></span>'
                    + bulletsHtml(slide.bullets, t, 1.55)
                    + '</div></div>';
                break;

            case 'photo-cards':
                html += '<div class="sl-h2" style="color:' + t.ink + '">' + rich(slide.title, t.accent) + '</div>';
                html += '<div class="sl-rule-sm" style="background:' + t.accent2 + '"></div>';
                var pcards = (slide.cards || []).slice(0, 3);
                html += '<div class="sl-pcard-row">';
                pcards.forEach(function (c, i) {
                    var f = c.image_file || slide['image_file' + (i === 0 ? '1' : String(i + 1))] || '';
                    html += '<div class="sl-pcard" style="background:' + t.surface + '">'
                        + '<div class="sl-pcard-img" style="background:'
                            + (f ? 'url(\'' + imgUrl(f) + '\') center/cover' : t.surface2) + '">'
                            + (f ? '' : '<span class="sl-blob" style="background:' + t.accent + ';opacity:.16"></span>')
                        + '</div>'
                        + '<div class="sl-pcard-body">'
                        + (c.title ? '<b style="color:' + t.ink + '">' + rich(c.title, t.accent2) + '</b>' : '')
                        + (c.text ? '<i style="color:' + t.soft + '">' + esc(c.text) + '</i>' : '')
                        + '</div></div>';
                });
                html += '</div>';
                break;

            case 'split':
                html += '<div class="sl-split">'
                    + '<div class="sl-split-media">'
                    + (file ? '<span class="sl-img" style="background-image:url(\'' + imgUrl(file) + '\')"></span>'
                            : '<span class="sl-blob" style="background:' + t.accent + ';opacity:.16"></span>')
                    + '</div>'
                    + '<div class="sl-split-body" style="background:' + t.bg + ';border-left:3px solid ' + t.accent + '">'
                    + '<div class="sl-split-title" style="color:' + t.ink + '">' + rich(slide.title, t.accent) + '</div>'
                    + '<div class="sl-rule-sm" style="background:' + t.accent2 + '"></div>'
                    + bulletsHtml(slide.bullets, t, 1.95)
                    + '</div></div>';
                break;

            case 'stats':
                html += file ? bgImage(file, scrimFull) : '';
                html += '<div class="sl-topline" style="background:' + t.accent + '"></div>';
                html += '<div class="sl-h2" style="color:' + t.ink + '">' + rich(slide.title, t.accent) + '</div>';
                var statList = (slide.stats || []).slice(0, 4);
                html += '<div class="sl-stat-row' + (statList.length >= 4 ? ' is-4' : '') + '">';
                statList.forEach(function (st) {
                    html += '<div class="sl-stat" style="background:' + t.surface + '">'
                        + '<span class="sl-stat-bar" style="background:' + t.accent + '"></span>'
                        + '<b style="color:' + t.accent + '">' + esc(st.value) + '</b>'
                        + '<i style="color:' + t.soft + '">' + esc(st.label) + '</i></div>';
                });
                html += '</div>';
                break;

            case 'cards':
                html += '<div class="sl-h2" style="color:' + t.ink + '">' + rich(slide.title, t.accent) + '</div>';
                html += '<div class="sl-rule-sm" style="background:' + t.accent2 + '"></div>';
                var cards = (slide.cards && slide.cards.length ? slide.cards : (slide.items || [])).slice(0, 3);
                if (!cards.length && slide.bullets) {
                    cards = slide.bullets.map(function (b) { return { title: '', text: b }; });
                }
                var denseCard = cards.length >= 3 ? '' : ' is-roomy';
                html += '<div class="sl-card-row' + denseCard + '">';
                cards.slice(0, 3).forEach(function (c, i) {
                    html += '<div class="sl-card" style="background:' + t.surface + '">'
                        + '<span class="sl-num" style="background:' + t.accent + '22;color:' + t.accent + '">'
                        + String(i + 1).padStart(2, '0') + '</span>'
                        + (c.title ? '<b style="color:' + t.ink + '">' + rich(c.title, t.accent2) + '</b>' : '')
                        + (c.text ? '<i style="color:' + t.soft + '">' + esc(c.text) + '</i>' : '')
                        + '</div>';
                });
                html += '</div>';
                break;

            case 'steps':
                if (file) { html += bgImage(file, scrimLeft); }
                html += '<div class="sl-h2" style="color:' + t.ink + '">' + rich(slide.title, t.accent) + '</div>';
                var steps = (slide.steps && slide.steps.length ? slide.steps : (slide.bullets || []).map(function (b) { return { text: b }; })).slice(0, 5);
                var dense = steps.length >= 5 ? ' is-dense' : (steps.length === 4 ? ' is-compact' : '');
                html += '<div class="sl-steps' + dense + '">';
                steps.forEach(function (s, i) {
                    var label = typeof s === 'string' ? s : (s.text || s.title || '');
                    var desc = typeof s === 'string' ? '' : (s.desc || '');
                    html += '<div class="sl-step">'
                        + '<span class="sl-step-dot" style="background:' + t.accent + '"></span>'
                        + '<span class="sl-step-i" style="color:' + t.accent + '">' + (i + 1) + '</span>'
                        + '<span class="sl-step-txt"><b style="color:' + t.ink + '">' + esc(label) + '</b>'
                        + (desc ? '<i style="color:' + t.soft + '">' + esc(desc) + '</i>' : '') + '</span>'
                        + '</div>';
                });
                html += '</div>';
                break;

            case 'gallery':
                html += '<div class="sl-h2" style="color:' + t.ink + '">' + rich(slide.title, t.accent) + '</div>';
                var items = (slide.items && slide.items.length ? slide.items : (slide.cards || [])).slice(0, 3);
                if (!items.length) {
                    items = (slide.bullets || []).map(function (b) { return { caption: b }; });
                }
                html += '<div class="sl-gal-row">';
                items.slice(0, 3).forEach(function (it, i) {
                    var f = it.image_file || slide['image_file' + (i === 0 ? '1' : String(i + 1))] || '';
                    html += '<div class="sl-gal">'
                        + '<div class="sl-gal-img" style="background:' + (f ? 'url(\'' + imgUrl(f) + '\') center/cover' : t.surface) + '">'
                        + (f ? '' : '<span class="sl-blob" style="background:' + t.accent + ';opacity:.15"></span>')
                        + '</div>'
                        + '<span style="color:' + t.ink + '">' + rich(it.caption || it.title || it.text || '', t.accent) + '</span>'
                        + '</div>';
                });
                html += '</div>';
                break;

            case 'compare':
                html += '<div class="sl-h2" style="color:' + t.ink + '">' + rich(slide.title, t.accent) + '</div>';
                var cmp = (slide.cards || []).slice(0, 2);
                if (cmp.length < 2) {
                    var half = Math.ceil((slide.bullets || []).length / 2);
                    cmp = [
                        { title: 'Hiện tại', bullets: (slide.bullets || []).slice(0, half) },
                        { title: 'Sau khi áp dụng', bullets: (slide.bullets || []).slice(half) }
                    ];
                }
                html += '<div class="sl-cmp-row">';
                cmp.slice(0, 2).forEach(function (c, i) {
                    var acc = i === 0 ? t.accent2 : t.accent;
                    html += '<div class="sl-cmp" style="background:' + t.surface + ';border-top:3px solid ' + acc + '">'
                        + '<b style="color:' + acc + '">' + esc(c.title || (i ? 'Sau' : 'Trước')) + '</b>';
                    var list = c.bullets || (c.text ? [c.text] : []);
                    if (list.length) {
                        html += '<ul style="color:' + t.ink + '">' + list.map(function (b) {
                            var txt = typeof b === 'string' ? b : (b.text || '');
                            return '<li style="--dot:' + acc + '">' + esc(txt) + '</li>';
                        }).join('') + '</ul>';
                    }
                    html += '</div>';
                });
                html += '</div>';
                break;

            case 'timeline':
                html += '<div class="sl-h2" style="color:' + t.ink + '">' + rich(slide.title, t.accent) + '</div>';
                var tl = (slide.steps && slide.steps.length ? slide.steps : (slide.bullets || []).map(function (b) { return { text: b }; })).slice(0, 4);
                html += '<div class="sl-tl" style="--line:' + t.line + '">';
                tl.forEach(function (s) {
                    var when = typeof s === 'string' ? '' : (s.when || s.title || '');
                    var what = typeof s === 'string' ? s : (s.text || s.desc || '');
                    html += '<div class="sl-tl-item">'
                        + '<span class="sl-tl-when" style="color:' + t.accent + '">' + esc(when) + '</span>'
                        + '<span class="sl-tl-dot" style="background:' + t.accent + ';box-shadow:0 0 0 4px ' + t.bg + '"></span>'
                        + '<span class="sl-tl-what" style="color:' + t.soft + '">' + esc(what) + '</span>'
                        + '</div>';
                });
                html += '</div>';
                break;

            case 'agenda':
                html += '<span class="sl-blob" style="background:' + t.accent + ';opacity:.12;left:auto;right:-16%;top:-28%"></span>';
                html += '<div class="sl-h1" style="color:' + t.ink + ';text-align:left">' + rich(slide.title || 'Nội dung', t.accent) + '</div>';
                html += '<div class="sl-rule-sm" style="background:' + t.accent2 + '"></div>';
                var ag = (slide.items && slide.items.length ? slide.items : (slide.bullets || []).map(function (b) { return { text: b }; })).slice(0, 6);
                html += '<div class="sl-agenda-list">';
                ag.forEach(function (it, i) {
                    var label = typeof it === 'string' ? it : (it.text || it.title || '');
                    html += '<div class="sl-agenda-row" style="border-bottom:1px solid ' + t.line + '">'
                        + '<span style="color:' + t.accent + '">' + String(i + 1).padStart(2, '0') + '</span>'
                        + '<b style="color:' + t.ink + '">' + esc(label) + '</b></div>';
                });
                html += '</div>';
                break;

            case 'section':
                if (file) { html += bgImage(file, scrimLeft); }
                else {
                    html += '<span class="sl-blob" style="background:' + t.accent + ';opacity:.14"></span>';
                    html += '<span class="sl-blob" style="background:' + t.accent2 + ';opacity:.10;left:auto;right:-14%;top:auto;bottom:-30%"></span>';
                }
                html += '<div class="sl-bignum" style="color:' + t.accent + '">'
                    + String(slide._section_no || (idx + 1)).padStart(2, '0') + '</div>';
                html += '<div class="sl-rule" style="background:' + t.accent2 + ';width:11%"></div>';
                html += '<div class="sl-h1" style="color:' + t.ink + ';text-align:left">' + rich(slide.title, t.accent) + '</div>';
                if (slide.subtitle) {
                    html += '<div class="sl-cover-sub" style="color:' + t.soft + '">' + esc(slide.subtitle) + '</div>';
                }
                break;

            case 'quote':
                if (file) { html += bgImage(file, scrimFull); }
                else {
                    html += '<span class="sl-blob" style="background:' + t.accent + ';opacity:.12;left:-16%;top:auto;bottom:-30%"></span>';
                    html += '<span class="sl-blob" style="background:' + t.accent2 + ';opacity:.10;right:-12%;top:-24%"></span>';
                }
                html += '<div class="sl-quote-in">'
                    + '<span class="sl-quote-bar" style="background:' + t.accent + '"></span>'
                    + '<span class="sl-quote-label" style="color:' + t.soft + '">TRÍCH DẪN</span>'
                    + '<span class="sl-quote-text" style="color:' + t.ink + '">'
                    + rich(slide.text || slide.title, t.accent) + '</span>'
                    + (slide.subtitle ? '<span class="sl-quote-by" style="color:' + t.accent2 + '">— '
                        + esc(slide.subtitle) + '</span>' : '')
                    + '</div>';
                break;

            case 'closing':
                if (file) { html += bgImage(file, scrimFull); }
                else {
                    html += '<span class="sl-blob" style="background:' + t.accent + ';opacity:.18;left:auto;right:-14%;top:-26%"></span>';
                    html += '<span class="sl-blob" style="background:' + t.accent2 + ';opacity:.12;left:-14%;top:auto;bottom:-30%"></span>';
                }
                html += '<div class="sl-closing">'
                    + '<span class="sl-h1" style="color:' + t.ink + '">' + rich(slide.title || 'Xin cảm ơn!', t.accent) + '</span>'
                    + '<span class="sl-rule" style="background:' + t.accent + ';margin:1.4% auto"></span>'
                    + (slide.subtitle ? '<span class="sl-cover-sub" style="color:' + t.soft + '">' + esc(slide.subtitle) + '</span>' : '')
                    + '</div>';
                break;

            default: /* content */
                html += '<div class="sl-topline" style="background:' + t.accent + '"></div>';
                var hasImg = !!file;
                if (hasImg) {
                    html += '<div class="sl-hero-img" style="background:url(\'' + imgUrl(file) + '\') center/cover;border-radius:14px"></div>';
                }
                html += '<div class="sl-h2' + (hasImg ? ' sl-h2-narrow' : '') + '" style="color:' + t.ink + '">'
                    + rich(slide.title, t.accent) + '</div>';
                html += '<div class="sl-rule-sm' + (hasImg ? ' sl-narrow' : '') + '" style="background:' + t.accent2 + '"></div>';
                var hasCode = slide.code && slide.text;
                html += bulletsHtml(slide.bullets, t, hasCode ? 1.7 : (hasImg ? 1.68 : 1.95), hasImg);
                if (hasCode) {
                    html += codeHtml(slide.text, t);
                } else if (!slide.bullets || !slide.bullets.length) {
                    if (slide.text) {
                        html += '<div class="sl-body' + (hasImg ? ' sl-narrow' : '') + '" style="color:' + t.soft + '">'
                            + esc(slide.text) + '</div>';
                    }
                }
                break;
        }

        html += '<span class="sl-foot" style="color:' + t.soft + '">' + esc(brand) + '</span>'
            + '<span class="sl-page" style="color:' + t.soft + '">' + (idx + 1) + '</span>';

        var inner = document.createElement('div');
        inner.className = 'sl-in sl-' + layout;
        inner.innerHTML = html;
        el.appendChild(inner);
        return el;
    }

    /**
     * Vẽ slide ảnh theo `image_side` do AI chọn.
     * Phải khớp vùng [x,y,w,h] trong PptxBuilder::imageRegions().
     */
    function imagePlacement(slide, t, file, scrim) {
        var place = slide.image_side || (file ? 'right' : 'full');
        if (!file) { place = 'full'; }

        var imgStyle = function (extra) {
            return 'background:' + (file ? 'url(\'' + imgUrl(file) + '\') center/cover' : t.surface) + ';' + extra;
        };
        var body = '<div class="sl-place-body">'
            + '<div class="sl-place-title" style="color:' + t.ink + '">' + rich(slide.title, t.accent) + '</div>'
            + '<span class="sl-rule-sm" style="background:' + t.accent2 + '"></span>'
            + bulletsHtml(slide.bullets, t, 1.6)
            + ((!slide.bullets || !slide.bullets.length) && slide.text
                ? '<div class="sl-body" style="color:' + t.soft + '">' + esc(slide.text) + '</div>' : '')
            + '</div>';

        if (place === 'full') {
            return bgImage(file, scrim) + '<div class="sl-full-body">'
                + '<div class="sl-img-title" style="color:' + t.ink + '">' + rich(slide.title, t.accent) + '</div>'
                + bulletsHtml(slide.bullets, t, slide.bullets && slide.bullets.length >= 5 ? 2.05 : 2.35)
                + '</div>';
        }

        if (place === 'circle') {
            return '<div class="sl-circle-fig"><span class="sl-circle-ring" style="background:' + t.accent
                + '"></span><span class="sl-circle-img" style="' + imgStyle('') + '"></span></div>' + body;
        }

        return '<div class="sl-place" data-place="' + place + '">'
            + '<div class="sl-place-media" style="' + imgStyle('')
            + (file ? '' : ';display:grid;place-items:center') + '"></div>'
            + body + '</div>';
    }

    /** Khối mã nguồn — giống codeBlock() của PptxBuilder. */
    function codeHtml(code, t) {
        if (!code) { return ''; }
        var lines = String(code).replace(/\s+$/, '').split('\n');
        var shown = lines.slice(0, 12);
        var more = lines.length > shown.length;
        return '<pre class="sl-code" style="background:' + t.surface + ';border-left:3px solid ' + t.accent
            + ';color:' + t.ink + '">' + esc(shown.join('\n'))
            + (more ? '<i style="color:' + t.soft + '">\n…</i>' : '') + '</pre>';
    }

    function bulletsHtml(bullets, t, sizeEm, narrow) {
        if (!bullets || !bullets.length) { return ''; }
        return '<ul class="sl-bul" style="color:' + t.ink + ';--dot:' + t.accent2
            + ';font-size:' + sizeEm + 'em' + (narrow ? ';max-width:56%' : '') + '">'
            + bullets.map(function (b) {
                return '<li>' + rich(b, t.accent) + '</li>';
            }).join('') + '</ul>';
    }

    /* ============================================================
       Khung soạn kịch bản (duyệt → sửa → xuất)
       ============================================================ */
    function createStudio(outline, theme, handlers) {
        handlers = handlers || {};
        var box = document.createElement('div');
        box.className = 'sld-studio';
        var draft = JSON.parse(JSON.stringify(outline));
        var editing = false;

        box.innerHTML =
            '<div class="sld-head">' +
            '  <div class="sld-head-left">' +
            '    <i class="fa-solid fa-wand-magic-sparkles"></i>' +
            '    <b>Kịch bản slide</b>' +
            '    <span class="sld-count"></span>' +
            '  </div>' +
            '  <div class="sld-head-right">' +
            '    <button type="button" class="sld-btn" data-act="edit"><i class="fa-solid fa-pen"></i> Sửa nội dung</button>' +
            '    <button type="button" class="sld-btn" data-act="expand"><i class="fa-solid fa-up-right-and-down-left-from-center"></i> Mở rộng</button>' +
            '  </div>' +
            '</div>' +
            '<div class="sld-body"><div class="sld-grid"></div></div>';

        var grid = box.querySelector('.sld-grid');
        var countEl = box.querySelector('.sld-count');

        function updateCount() {
            countEl.textContent = (draft.slides || []).length + ' slide';
        }

        function paint() {
            grid.innerHTML = '';
            (draft.slides || []).forEach(function (s, i) {
                var cell = document.createElement('div');
                cell.className = 'sld-cell';

                var canvas = renderSlide(s, i, draft.slides.length, theme, handlers);
                cell.appendChild(canvas);

                var bar = document.createElement('div');
                bar.className = 'sld-cell-bar';
                bar.innerHTML = '<span class="sld-cell-no">' + (i + 1) + '</span>'
                    + '<span class="sld-cell-lay">' + esc(LAYOUT_LABEL[s.layout] || s.layout) + '</span>'
                    + (handlers.onEditSlide ? '<button type="button" class="sld-mini" title="Sửa slide này">'
                        + '<i class="fa-solid fa-pen"></i></button>' : '');
                if (handlers.onEditSlide) {
                    bar.querySelector('.sld-mini').addEventListener('click', function () {
                        handlers.onEditSlide(i);
                    });
                }
                cell.appendChild(bar);

                if (editing) {
                    cell.appendChild(formFor(s, i));
                }

                grid.appendChild(cell);
            });
            updateCount();
        }

        function formFor(s, i) {
            var form = document.createElement('div');
            form.className = 'sld-form';
            var body = s.bullets && s.bullets.length
                ? s.bullets.join('\n')
                : (s.text || s.subtitle || '');
            form.innerHTML =
                '<label>Tiêu đề</label>'
                + '<input class="sld-in" data-f="title" value="' + esc(s.title || '') + '">'
                + '<label>Nội dung (mỗi dòng một ý)</label>'
                + '<textarea class="sld-in" data-f="body" rows="4">' + esc(body) + '</textarea>';

            form.querySelector('[data-f="title"]').addEventListener('input', function (e) {
                draft.slides[i].title = e.target.value;
                var tEl = grid.children[i].querySelector('.sl-h1, .sl-h2, .sl-cover-title, .sl-img-title, .sl-split-title');
                if (tEl) { tEl.innerHTML = rich(e.target.value, (THEMES[theme] || THEMES.midnight).accent); }
                if (handlers.onChange) { handlers.onChange(draft); }
            });

            form.querySelector('[data-f="body"]').addEventListener('input', function (e) {
                var lines = e.target.value.split('\n').filter(function (l) { return l.trim() !== ''; });
                if (draft.slides[i].bullets && draft.slides[i].bullets.length) {
                    draft.slides[i].bullets = lines;
                    var ul = grid.children[i].querySelector('.sl-bul');
                    if (ul) {
                        ul.innerHTML = lines.map(function (l) {
                            return '<li>' + rich(l, (THEMES[theme] || THEMES.midnight).accent) + '</li>';
                        }).join('');
                    }
                } else {
                    draft.slides[i].text = lines[0] || '';
                    draft.slides[i].subtitle = lines[0] || '';
                    var q = grid.children[i].querySelector('.sl-quote-text, .sl-cover-sub');
                    if (q) { q.textContent = lines[0] || ''; }
                }
                if (handlers.onChange) { handlers.onChange(draft); }
            });

            return form;
        }

        paint();

        box.querySelector('[data-act="edit"]').addEventListener('click', function () {
            editing = !editing;
            this.innerHTML = editing
                ? '<i class="fa-solid fa-check"></i> Xong'
                : '<i class="fa-solid fa-pen"></i> Sửa nội dung';
            paint();
        });

        box.querySelector('[data-act="expand"]').addEventListener('click', function () {
            var on = box.classList.toggle('is-expanded');
            this.innerHTML = on
                ? '<i class="fa-solid fa-compress"></i> Thu gọn'
                : '<i class="fa-solid fa-up-right-and-down-left-from-center"></i> Mở rộng';
        });

        box.getDraft = function () { return draft; };
        box.setDraft = function (next) {
            draft = JSON.parse(JSON.stringify(next));
            paint();
        };
        box.setTheme = function (name) {
            theme = name;
            paint();
        };
        box.setEditing = function (on) {
            editing = !!on;
            paint();
        };
        return box;
    }

    window.SlideStudio = {
        THEMES: THEMES,
        LAYOUT_LABEL: LAYOUT_LABEL,
        esc: esc,
        rich: rich,
        imgUrl: imgUrl,
        renderSlide: renderSlide,
        codeHtml: codeHtml,
        imagePlacement: imagePlacement,
        createStudio: createStudio,
        /* Giữ API cũ để code hiện tại không vỡ */
        createEditor: function (outline, theme, onChange) {
            return createStudio(outline, theme, { onChange: onChange });
        }
    };
})();
