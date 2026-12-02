/* ============================================================
   Slide Studio — xem AI dựng slide trực tiếp và sửa tại chỗ
   Dùng trong /admin/ai/chat
   ============================================================ */
(function () {
    'use strict';

    var THEMES = {
        aurora:  { bg: '#0B1020', bg2: '#1E1B4B', accent: '#6366F1', accent2: '#22D3EE', ink: '#F8FAFC', soft: '#A5B4FC' },
        sunrise: { bg: '#1A0F0A', bg2: '#451A03', accent: '#F97316', accent2: '#FBBF24', ink: '#FFFBF5', soft: '#FDBA74' },
        forest:  { bg: '#06140F', bg2: '#064E3B', accent: '#10B981', accent2: '#A3E635', ink: '#F0FDF4', soft: '#6EE7B7' },
        paper:   { bg: '#FFFFFF', bg2: '#F8FAFC', accent: '#2563EB', accent2: '#0EA5E9', ink: '#0F172A', soft: '#475569' }
    };

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /* ---------------- Vẽ 1 slide ---------------- */
    function renderSlide(slide, idx, total, theme) {
        var t = THEMES[theme] || THEMES.aurora;
        var layout = slide.layout || 'content';
        var isCover = layout === 'cover';
        var isSection = layout === 'section';
        var dark = theme !== 'paper';

        var wrap = document.createElement('div');
        wrap.className = 'sld';
        wrap.dataset.index = idx;
        wrap.style.cssText = [
            'aspect-ratio:16/9',
            'border-radius:12px',
            'padding:' + (isCover ? '34px 38px' : '24px 28px'),
            'display:flex', 'flex-direction:column',
            'justify-content:' + (isCover || isSection || layout === 'quote' ? 'center' : 'flex-start'),
            'background:' + (isCover || isSection || layout === 'quote'
                ? 'linear-gradient(135deg,' + t.bg + ' 0%,' + t.bg2 + ' 100%)'
                : t.bg),
            'color:' + t.ink,
            'border:1px solid rgba(148,163,184,.22)',
            'position:relative', 'overflow:hidden',
            'font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif'
        ].join(';');

        // Vòng tròn trang trí
        if (isCover || isSection || layout === 'quote') {
            var blob = document.createElement('span');
            blob.style.cssText = 'position:absolute;right:-60px;top:-60px;width:210px;height:210px;' +
                'border-radius:50%;background:' + t.accent + ';opacity:.22;pointer-events:none';
            wrap.appendChild(blob);
        }

        var num = document.createElement('div');
        num.style.cssText = 'position:absolute;right:10px;bottom:8px;font-size:10px;color:' + t.soft;
        num.textContent = (idx + 1) + '/' + total;
        wrap.appendChild(num);

        if (isCover) {
            wrap.innerHTML +=
                '<div style="font-size:11px;font-weight:700;color:' + t.accent2 +
                ';letter-spacing:.06em;margin-bottom:10px">MAI HUY HOẠT</div>' +
                '<div class="sld-title" style="font-size:clamp(16px,2.2vw,26px);font-weight:800;line-height:1.22">' +
                esc(slide.title) + '</div>' +
                '<div style="width:60px;height:3px;background:' + t.accent + ';margin:10px 0"></div>' +
                '<div class="sld-sub" style="font-size:12.5px;color:' + t.soft + '">' + esc(slide.subtitle) + '</div>';
        } else if (isSection) {
            wrap.innerHTML +=
                '<div style="font-size:clamp(30px,4vw,46px);font-weight:800;color:' + t.accent +
                ';line-height:1;margin-bottom:10px">' + String(idx + 1).padStart(2, '0') + '</div>' +
                '<div class="sld-title" style="font-size:clamp(15px,2vw,22px);font-weight:800;margin-bottom:6px">' +
                esc(slide.title) + '</div>' +
                '<div class="sld-sub" style="font-size:12px;color:' + t.soft + '">' + esc(slide.subtitle) + '</div>';
        } else if (layout === 'quote') {
            wrap.innerHTML +=
                '<div style="width:4px;height:52px;background:' + t.accent + ';border-radius:2px;margin-bottom:14px"></div>' +
                '<div class="sld-title" style="font-size:clamp(13px,1.7vw,19px);font-style:italic;line-height:1.5">' +
                esc(slide.text || slide.title) + '</div>' +
                (slide.subtitle ? '<div style="font-size:11.5px;color:' + t.soft + ';margin-top:10px">— ' +
                    esc(slide.subtitle) + '</div>' : '');
        } else if (layout === 'stats') {
            var stats = (slide.stats || []).slice(0, 3);
            var cards = stats.map(function (st) {
                return '<div style="background:' + (dark ? 'rgba(255,255,255,.06)' : t.bg2) +
                    ';border-radius:9px;padding:12px;border-top:3px solid ' + t.accent + '">' +
                    '<div style="font-size:clamp(16px,2vw,22px);font-weight:800;color:' + t.accent2 + '">' +
                    esc(st.value) + '</div>' +
                    '<div style="font-size:10.5px;color:' + t.soft + ';margin-top:3px">' + esc(st.label) + '</div></div>';
            }).join('');
            wrap.innerHTML +=
                '<div class="sld-title" style="font-size:clamp(14px,1.9vw,20px);font-weight:800;margin-bottom:14px">' +
                esc(slide.title) + '</div>' +
                '<div style="display:grid;grid-template-columns:repeat(' + Math.max(1, stats.length) +
                ',1fr);gap:10px">' + cards + '</div>';
        } else {
            var bullets = (slide.bullets || []).map(function (b) {
                return '<li style="margin-bottom:5px">' + esc(b) + '</li>';
            }).join('');
            wrap.innerHTML +=
                '<div class="sld-title" style="font-size:clamp(14px,1.9vw,20px);font-weight:800;margin-bottom:4px">' +
                esc(slide.title) + '</div>' +
                '<div style="width:52px;height:3px;background:' + t.accent2 + ';margin:8px 0 12px"></div>' +
                '<ul class="sld-bullets" style="margin:0;padding-left:18px;font-size:clamp(11px,1.3vw,13.5px);' +
                'line-height:1.8">' + bullets + '</ul>' +
                (slide.text ? '<div style="font-size:11px;color:' + t.soft + ';margin-top:6px">' +
                    esc(slide.text) + '</div>' : '');
        }

        return wrap;
    }

    window.SlideStudio = {
        THEMES: THEMES,
        esc: esc,
        renderSlide: renderSlide,

        /**
         * Tạo khung xem trước có thể sửa.
         * @param {object} outline {title, subtitle, slides[]}
         * @param {string} theme
         * @param {function} onChange gọi khi người dùng sửa nội dung
         */
        createEditor: function (outline, theme, onChange) {
            var box = document.createElement('div');
            box.className = 'sld-studio';

            var head = document.createElement('div');
            head.className = 'sld-head';
            head.innerHTML =
                '<div style="display:flex;align-items:center;gap:8px">' +
                '<i class="fa-solid fa-wand-magic-sparkles" style="color:#4f46e5"></i>' +
                '<b style="font-size:13.5px">Slide đã tạo</b>' +
                '<span class="sld-count" style="font-size:11.5px;color:#64748b">' +
                (outline.slides || []).length + ' slide</span>' +
                '</div>' +
                '<div style="display:flex;gap:6px">' +
                '<button type="button" class="sld-toggle" title="Sửa nội dung">' +
                '<i class="fa-solid fa-pen"></i> Sửa</button>' +
                '<button type="button" class="sld-resave" title="Xuất lại tệp sau khi sửa" style="display:none">' +
                '<i class="fa-solid fa-rotate"></i> Xuất lại</button>' +
                '</div>';
            box.appendChild(head);

            var grid = document.createElement('div');
            grid.className = 'sld-grid';
            box.appendChild(grid);

            var editing = false;
            var draft = JSON.parse(JSON.stringify(outline));

            function paint() {
                grid.innerHTML = '';
                (draft.slides || []).forEach(function (s, i) {
                    var cell = document.createElement('div');
                    cell.className = 'sld-cell';

                    var slideEl = renderSlide(s, i, (draft.slides || []).length, theme);
                    cell.appendChild(slideEl);

                    // Form sửa (ẩn mặc định)
                    var form = document.createElement('div');
                    form.className = 'sld-form';
                    form.style.display = editing ? 'block' : 'none';
                    form.innerHTML =
                        '<label>Tiêu đề</label>' +
                        '<input class="sld-in sld-f-title" value="' + esc(s.title || '') + '">' +
                        '<label>Nội dung (mỗi dòng một ý)</label>' +
                        '<textarea class="sld-in sld-f-body" rows="4">' +
                        esc((s.bullets && s.bullets.length ? s.bullets : [s.text || s.subtitle || '']).join('\n')) +
                        '</textarea>';
                    cell.appendChild(form);

                    form.querySelector('.sld-f-title').addEventListener('input', function (e) {
                        draft.slides[i].title = e.target.value;
                        // cập nhật ngay phần hiển thị
                        var t = slideEl.querySelector('.sld-title');
                        if (t) { t.textContent = e.target.value; }
                        if (onChange) { onChange(draft); }
                    });
                    form.querySelector('.sld-f-body').addEventListener('input', function (e) {
                        var lines = e.target.value.split('\n').filter(function (l) { return l.trim() !== ''; });
                        if (draft.slides[i].bullets) {
                            draft.slides[i].bullets = lines;
                        } else {
                            draft.slides[i].text = lines[0] || '';
                            draft.slides[i].subtitle = lines[0] || '';
                        }
                        var ul = slideEl.querySelector('.sld-bullets');
                        if (ul) {
                            ul.innerHTML = lines.map(function (l) {
                                return '<li style="margin-bottom:5px">' + esc(l) + '</li>';
                            }).join('');
                        }
                        if (onChange) { onChange(draft); }
                    });

                    grid.appendChild(cell);
                });
            }

            paint();

            head.querySelector('.sld-toggle').addEventListener('click', function () {
                editing = !editing;
                grid.querySelectorAll('.sld-form').forEach(function (f) {
                    f.style.display = editing ? 'block' : 'none';
                });
                this.innerHTML = editing
                    ? '<i class="fa-solid fa-eye"></i> Xong'
                    : '<i class="fa-solid fa-pen"></i> Sửa';
                head.querySelector('.sld-resave').style.display = editing ? 'inline-flex' : 'none';
            });

            box.getDraft = function () { return draft; };
            box.markSaved = function () {
                editing = false;
                grid.querySelectorAll('.sld-form').forEach(function (f) { f.style.display = 'none'; });
                head.querySelector('.sld-toggle').innerHTML = '<i class="fa-solid fa-pen"></i> Sửa';
                head.querySelector('.sld-resave').style.display = 'none';
            };

            return box;
        }
    };
})();
