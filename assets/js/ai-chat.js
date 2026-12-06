/* ============================================================
   Trợ lý AI — chat admin (stream SSE, tệp, giọng nói, tạo tài liệu)
   ============================================================ */
(function () {
    'use strict';

    var root = document.getElementById('aic');
    if (!root) { return; }

    var cfg = window.AIC_CONFIG || {};
    var csrf = cfg.csrf || root.dataset.csrf || '';

    var el = {
        thread: document.getElementById('aic-thread'),
        hero: document.getElementById('aic-hero'),
        scroll: document.getElementById('aic-scroll'),
        input: document.getElementById('aic-input'),
        send: document.getElementById('aic-send'),
        attach: document.getElementById('aic-attach'),
        fileInput: document.getElementById('aic-file-input'),
        files: document.getElementById('aic-files'),
        mic: document.getElementById('aic-mic'),
        speak: document.getElementById('aic-speak'),
        list: document.getElementById('aic-list'),
        newBtn: document.getElementById('aic-new'),
        provider: document.getElementById('aic-provider'),
        model: document.getElementById('aic-model'),
        rag: document.getElementById('aic-rag'),
        graph: document.getElementById('aic-graph'),
        chipRag: document.getElementById('chip-rag'),
        chipGraph: document.getElementById('chip-graph'),
        hint: document.getElementById('aic-hint')
    };

    var state = {
        convId: 0,
        busy: false,
        attachments: [],
        speaking: false,
        lastBotText: ''
    };

    /* ---------------- Tiện ích ---------------- */

    function escHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /** Markdown tối giản: code fence, inline code, đậm, nghiêng, list, heading, link, bảng. */
    function md(src) {
        if (!src) { return ''; }
        var blocks = [];
        // Tách code fence trước để không bị escape
        var text = String(src).replace(/```(\w*)\n?([\s\S]*?)```/g, function (_, lang, code) {
            blocks.push('<pre><code>' + escHtml(code.replace(/\n$/, '')) + '</code></pre>');
            return '\u0000BLOCK' + (blocks.length - 1) + '\u0000';
        });

        text = escHtml(text);

        // Bảng markdown
        text = text.replace(/((?:^\|.*\|\s*$\n?)+)/gm, function (tbl) {
            var rows = tbl.trim().split('\n').filter(function (r) { return r.trim() !== ''; });
            if (rows.length < 2) { return tbl; }
            var html = '<table><thead><tr>';
            var head = rows[0].split('|').slice(1, -1);
            head.forEach(function (h) { html += '<th>' + h.trim() + '</th>'; });
            html += '</tr></thead><tbody>';
            rows.slice(2).forEach(function (r) {
                var cells = r.split('|').slice(1, -1);
                html += '<tr>';
                cells.forEach(function (c) { html += '<td>' + c.trim() + '</td>'; });
                html += '</tr>';
            });
            return html + '</tbody></table>';
        });

        text = text
            .replace(/^###### (.*)$/gm, '<h3>$1</h3>')
            .replace(/^#### (.*)$/gm, '<h3>$1</h3>')
            .replace(/^### (.*)$/gm, '<h3>$1</h3>')
            .replace(/^## (.*)$/gm, '<h2>$1</h2>')
            .replace(/^# (.*)$/gm, '<h1>$1</h1>')
            .replace(/^&gt; (.*)$/gm, '<blockquote>$1</blockquote>')
            .replace(/`([^`\n]+)`/g, '<code>$1</code>')
            .replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>')
            .replace(/(^|[^*\w])\*([^*\n]+)\*(?![*\w])/g, '$1<em>$2</em>')
            .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener">$1</a>');

        // Danh sách
        text = text.replace(/(?:^[-*+] .*$\n?)+/gm, function (m) {
            var items = m.trim().split('\n').map(function (l) {
                return '<li>' + l.replace(/^[-*+] /, '') + '</li>';
            }).join('');
            return '<ul>' + items + '</ul>';
        });
        text = text.replace(/(?:^\d+\. .*$\n?)+/gm, function (m) {
            var items = m.trim().split('\n').map(function (l) {
                return '<li>' + l.replace(/^\d+\. /, '') + '</li>';
            }).join('');
            return '<ol>' + items + '</ol>';
        });

        // Đoạn văn: dòng trống ngăn cách
        text = text.split(/\n{2,}/).map(function (p) {
            p = p.trim();
            if (p === '') { return ''; }
            if (/^<(h[1-3]|ul|ol|table|pre|blockquote|div)/.test(p)) { return p; }
            return '<p>' + p.replace(/\n/g, '<br>') + '</p>';
        }).join('');

        // Trả code fence về chỗ cũ
        text = text.replace(/\u0000BLOCK(\d+)\u0000/g, function (_, i) { return blocks[+i]; });

        return text;
    }

    function scrollBottom() {
        el.scroll.scrollTop = el.scroll.scrollHeight;
    }

    function api(path, opts) {
        opts = opts || {};
        opts.credentials = 'same-origin';
        if (!opts.headers) { opts.headers = {}; }
        if (opts.method === 'POST' && !(opts.body instanceof FormData)) {
            opts.headers['Content-Type'] = 'application/json';
        }
        return fetch(path, opts).then(function (r) {
            var type = r.headers.get('Content-Type') || '';
            if (type.indexOf('application/json') === -1) {
                return r.text().then(function (t) { throw new Error(t.slice(0, 200) || ('HTTP ' + r.status)); });
            }
            return r.json();
        });
    }

    /* ---------------- Render tin nhắn ---------------- */

    function addMsg(role, html, meta) {
        var wrap = document.createElement('div');
        wrap.className = 'aic-msg ' + (role === 'user' ? 'user' : 'bot');
        var initial = role === 'user' ? 'B' : 'AI';
        wrap.innerHTML =
            '<div class="aic-avatar">' + initial + '</div>' +
            '<div class="aic-body">' +
              '<div class="aic-who">' + (role === 'user' ? 'Bạn' : 'Trợ lý AI') + '</div>' +
              '<div class="aic-text">' + html + '</div>' +
              (meta || '') +
            '</div>';
        el.thread.appendChild(wrap);
        scrollBottom();
        return wrap;
    }

    function sourcesHtml(sources) {
        if (!sources || !sources.length) { return ''; }
        var items = sources.map(function (s) {
            return '<div class="aic-src-item">· <b>' + escHtml(s.title || 'Tài liệu') +
                   '</b> — tương đồng ' + (Math.round((s.similarity || 0) * 100)) + '%</div>';
        }).join('');
        return '<div class="aic-src"><div class="aic-src-title"><i class="fa-solid fa-book-open"></i> Nguồn tham khảo</div>' + items + '</div>';
    }

    /* ---------------- Gửi tin ---------------- */

    function setBusy(v) {
        state.busy = v;
        el.send.disabled = v;
        el.input.disabled = v;
    }

    function send() {
        var text = el.input.value.trim();
        if (text === '' || state.busy) { return; }

        el.hero && el.hero.remove();

        // Hiện luôn tệp đính kèm trong bong bóng của mình (như Claude/Gemini)
        var attachHtml = '';
        if (state.attachments.length) {
            attachHtml = '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">' +
                state.attachments.map(function (f) {
                    var icon = /pdf$/i.test(f.ext) ? 'fa-file-pdf'
                        : /^(docx?|odt)$/i.test(f.ext) ? 'fa-file-word'
                        : /^(pptx?|odp)$/i.test(f.ext) ? 'fa-file-powerpoint'
                        : /^(xlsx?|ods|csv)$/i.test(f.ext) ? 'fa-file-excel'
                        : /^(png|jpe?g|gif|webp)$/i.test(f.ext) ? 'fa-file-image'
                        : 'fa-file-lines';
                    return '<span style="display:inline-flex;align-items:center;gap:5px;padding:5px 9px;' +
                        'border-radius:7px;background:rgba(79,70,229,.08);font-size:11.5px;color:#4338ca">' +
                        '<i class="fa-solid ' + icon + '"></i>' + escHtml(f.name) + '</span>';
                }).join('') + '</div>';
        }
        addMsg('user', md(text) + attachHtml);
        el.input.value = '';
        el.input.style.height = 'auto';
        setBusy(true);

        var bubble = addMsg('bot', '<span class="aic-typing"><i></i><i></i><i></i></span>');
        var textEl = bubble.querySelector('.aic-text');
        var bodyEl = bubble.querySelector('.aic-body');

        var payload = {
            _csrf: csrf,
            message: text,
            provider: el.provider.value,
            model: el.model.value,
            conversation_id: state.convId,
            use_rag: el.rag && el.rag.checked ? 1 : 0,
            use_graph: el.graph && el.graph.checked ? 1 : 0,
            attachment_ids: state.attachments.map(function (f) { return f.id; })
        };
        // Tệp chỉ dùng một lần cho câu hỏi này
        state.attachments = [];
        renderFiles();

        streamFetch('/api/ai/admin/stream', payload, {
            onMeta: function (d) {
                if (d.conversation_id && !state.convId) {
                    state.convId = d.conversation_id;
                    prependConvItem(d.conversation_id, text);
                }
                if (d.attachments && d.attachments.length) {
                    bubble.querySelector('.aic-who').innerHTML =
                        'Trợ lý AI <span style="font-weight:400;color:#94a3b8">· đọc ' +
                        d.attachments.length + ' tệp</span>';
                }
                state._sources = d.sources || [];
            },
            onDelta: function (piece) {
                if (textEl.querySelector('.aic-typing')) { textEl.innerHTML = ''; }
                state._buf = (state._buf || '') + piece;
                textEl.innerHTML = md(state._buf);
                textEl.classList.add('aic-cursor');
                scrollBottom();
            },
            onDone: function (d) {
                state._buf = '';
                textEl.classList.remove('aic-cursor');
                var content = d.content || '';
                state.lastBotText = content;
                textEl.innerHTML = md(content);

                var meta = '<div class="aic-meta">';
                if (d.model) { meta += '<span><i class="fa-solid fa-microchip"></i> ' + escHtml(d.model) + '</span>'; }
                if (d.tokens) { meta += '<span><i class="fa-solid fa-coins"></i> ' + d.tokens + ' token</span>'; }
                if (d.duration_ms) { meta += '<span><i class="fa-regular fa-clock"></i> ' + (d.duration_ms / 1000).toFixed(1) + 's</span>'; }
                meta += '</div>';

                bodyEl.insertAdjacentHTML('beforeend', sourcesHtml(state._sources || []) + meta);
                state._sources = [];
                if (state.speaking) { speak(content); }
                setBusy(false);
                el.input.focus();
                scrollBottom();
            },
            onError: function (msg) {
                textEl.innerHTML = '<span style="color:#b91c1c"><i class="fa-solid fa-triangle-exclamation"></i> ' +
                    escHtml(msg) + '</span>';
                setBusy(false);
            }
        });
    }

    /** Đọc SSE từ endpoint chat. */
    function streamFetch(url, payload, handlers) {
        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        }).then(function (res) {
            if (!res.ok || !res.body) {
                return res.text().then(function (t) { handlers.onError(t.slice(0, 200) || ('HTTP ' + res.status)); });
            }
            var reader = res.body.getReader();
            var decoder = new TextDecoder();
            var buf = '';

            function pump() {
                return reader.read().then(function (r) {
                    if (r.done) { return; }
                    buf += decoder.decode(r.value, { stream: true });
                    var idx;
                    while ((idx = buf.indexOf('\n\n')) !== -1) {
                        var chunk = buf.slice(0, idx);
                        buf = buf.slice(idx + 2);
                        chunk.split('\n').forEach(function (line) {
                            if (line.indexOf('data: ') !== 0) { return; }
                            var data;
                            try { data = JSON.parse(line.slice(6)); } catch (e) { return; }
                            if (data.type === 'meta') { handlers.onMeta && handlers.onMeta(data); }
                            else if (data.type === 'delta') { handlers.onDelta && handlers.onDelta(data.text); }
                            else if (data.type === 'done') { handlers.onDone && handlers.onDone(data); }
                            else if (data.type === 'error') { handlers.onError && handlers.onError(data.message); }
                        });
                    }
                    return pump();
                });
            }
            return pump();
        }).catch(function (e) {
            handlers.onError('Không kết nối được: ' + e.message);
        });
    }

    /* ---------------- Hội thoại ---------------- */

    function prependConvItem(id, title) {
        var div = document.createElement('div');
        div.className = 'aic-item active';
        div.dataset.id = id;
        div.innerHTML = '<i class="fa-regular fa-message"></i>' +
            '<span class="aic-item-title">' + escHtml(title.slice(0, 60)) + '</span>' +
            '<button class="aic-item-del" type="button" title="Xoá" data-id="' + id + '">' +
            '<i class="fa-solid fa-xmark"></i></button>';
        el.list.insertBefore(div, el.list.firstChild);
        el.list.querySelectorAll('.aic-item').forEach(function (it) {
            if (it !== div) { it.classList.remove('active'); }
        });
    }

    function loadConversation(id) {
        api('/api/ai/admin/conversation/' + id).then(function (d) {
            if (!d.success) { return; }
            state.convId = id;
            if (el.hero) { el.hero.remove(); }
            el.thread.innerHTML = '';
            (d.messages || []).forEach(function (m) {
                if (m.role === 'user') {
                    addMsg('user', md(m.content));
                } else if (m.role === 'assistant') {
                    addMsg('bot', md(m.content), sourcesHtml(m.sources));
                }
            });
            el.list.querySelectorAll('.aic-item').forEach(function (it) {
                it.classList.toggle('active', Number(it.dataset.id) === id);
            });
            scrollBottom();
        });
    }

    /* ---------------- Tệp đính kèm ---------------- */

    function renderFiles() {
        el.files.innerHTML = state.attachments.map(function (f, i) {
            var cls = f.status === 'empty' ? 'aic-file is-err' : 'aic-file';
            var detail = f.status === 'ready'
                ? (f.pages ? f.pages + ' trang' : (f.chars || 0) + ' ký tự')
                : (f.status === 'image' ? 'ảnh' : 'không đọc được');
            return '<div class="' + cls + '" title="' + escHtml(f.name) + '">' +
                '<i class="fa-solid fa-file"></i><span>' + escHtml(f.name) + '</span>' +
                '<small style="opacity:.7">' + detail + '</small>' +
                '<button type="button" data-idx="' + i + '">&times;</button></div>';
        }).join('');
    }

    function uploadFiles(fileList) {
        if (!fileList || !fileList.length) { return; }
        var fd = new FormData();
        fd.append('_csrf', csrf);
        Array.prototype.forEach.call(fileList, function (f) { fd.append('files[]', f); });

        el.hint.textContent = 'Đang đọc tệp…';
        api('/api/ai/admin/upload', { method: 'POST', body: fd }).then(function (d) {
            (d.files || []).forEach(function (f) { state.attachments.push(f); });
            if (d.errors && d.errors.length) {
                d.errors.forEach(function (e) {
                    state.attachments.push({ id: 0, name: e, status: 'empty' });
                });
            }
            renderFiles();
            el.hint.textContent = 'Enter để gửi · Shift+Enter xuống dòng · nội dung do AI tạo, hãy kiểm chứng';

            // Modal tạo tài liệu đang mở -> cập nhật luôn danh sách tệp
            if (modal && modal.classList.contains('is-open')) {
                genAttachments = state.attachments
                    .filter(function (f) { return f.id > 0; })
                    .map(function (f) { return f.id; });
                var box = document.getElementById('aic-gen-files');
                if (box) {
                    box.innerHTML = state.attachments.map(function (f) {
                        return '<div class="aic-file" style="max-width:100%">' +
                            '<i class="fa-solid fa-file"></i><span>' + escHtml(f.name) + '</span>' +
                            '<small style="opacity:.7">' + (f.pages ? f.pages + ' trang'
                                : (f.chars || 0) + ' ký tự') + '</small></div>';
                    }).join('');
                }
            }
        }).catch(function (e) {
            el.hint.textContent = 'Tải tệp thất bại: ' + e.message;
        });
    }

    /* ---------------- Giọng nói ---------------- */

    function setupMic() {
        var voice = (window.HubVoice && window.HubVoice.create({
            getBase: function () { return el.input.value; },
            onText: function (text) {
                el.input.value = text;
                el.input.style.height = 'auto';
                el.input.style.height = Math.min(el.input.scrollHeight, 200) + 'px';
            },
            onState: function (s) { el.mic.classList.toggle('is-rec', s === 'listening'); },
            onHint: function (msg, level) {
                if (!el.hint) { return; }
                el.hint.textContent = msg;
                el.hint.style.color = level === 'error' ? '#dc2626'
                    : level === 'ok' ? '#059669'
                    : level === 'warn' ? '#b45309' : '';
            },
            onError: function (info) {
                if (!el.hint || info.action !== 'chrome') { return; }
                var url = window.HubVoice.chromeIntentUrl();
                el.hint.textContent = '';
                var link = document.createElement('a');
                link.href = url;
                link.className = 'aic-chip';
                link.style.cssText = 'display:inline-flex;margin-top:6px;text-decoration:none';
                link.textContent = 'Mở bằng Chrome';
                el.hint.appendChild(document.createTextNode(info.text + ' '));
                el.hint.appendChild(link);
                el.hint.style.color = '#dc2626';
            }
        })) || null;

        if (!voice || !voice.supported) {
            el.mic.title = 'Trình duyệt không hỗ trợ nhận giọng nói — bấm để xem cách khắc phục';
            el.mic.classList.add('is-unsupported');
        }

        el.mic.addEventListener('click', function () {
            if (!voice || !voice.supported) {
                if (el.hint) {
                    el.hint.textContent = 'Trình duyệt này không hỗ trợ nhận giọng nói. '
                        + 'Hãy mở bằng Chrome, hoặc bấm 🎤 trên bàn phím Gboard để nói.';
                    el.hint.style.color = '#b45309';
                }
                return;
            }
            voice.toggle();
        });
    }

    function speak(text) {
        if (!('speechSynthesis' in window)) { return; }
        window.speechSynthesis.cancel();
        var clean = String(text)
            .replace(/```[\s\S]*?```/g, '')
            .replace(/[#*`>|_-]/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
        if (clean === '') { return; }
        var u = new SpeechSynthesisUtterance(clean.slice(0, 3000));
        u.lang = 'vi-VN';
        u.rate = 1.02;
        window.speechSynthesis.speak(u);
    }

    /* ---------------- Model theo provider ---------------- */

    function fillModels(keepValue) {
        var pid = el.provider.value;
        var list = (cfg.providers && cfg.providers[pid] && cfg.providers[pid].models) || [];
        var current = keepValue || el.model.value;
        el.model.innerHTML = list.map(function (m) {
            var label = m.label || m.name;
            if (m.parameter) { label += ' · ' + m.parameter; }
            return '<option value="' + escHtml(m.name) + '">' + escHtml(label) + '</option>';
        }).join('');
        if (list.some(function (m) { return m.name === current; })) {
            el.model.value = current;
        }
    }

    /* ============================================================
       Tạo slide / văn bản — luồng 3 bước như Gamma & Canva
         1. AI soạn kịch bản (chưa dựng tệp)
         2. Người dùng xem, yêu cầu chỉnh sửa, bấm Duyệt
         3. Dựng tệp: tìm ảnh cho từng slide rồi xuất .pptx/.docx
       ============================================================ */

    var modal = document.getElementById('aic-modal');
    var genKind = 'pptx';
    var genTheme = cfg.theme || 'midnight';
    var genAttachments = [];
    var genOutline = null;      // kịch bản hiện tại
    var genPrompt = '';         // yêu cầu gốc

    function openModal(kind) {
        genKind = kind;
        document.getElementById('aic-modal-title').textContent =
            kind === 'pptx' ? 'Tạo bài trình bày (PowerPoint)' : 'Tạo văn bản (Word)';
        document.getElementById('aic-gen-kind').value = kind;
        document.getElementById('aic-gen-status').innerHTML = '';
        document.getElementById('aic-gen-run').innerHTML =
            '<i class="fa-solid fa-wand-magic-sparkles"></i> Soạn kịch bản';
        genOutline = null;

        // Kế thừa tệp đang đính kèm trong chat để AI đọc nội dung khi soạn
        genAttachments = state.attachments
            .filter(function (f) { return f.id > 0; })
            .map(function (f) { return f.id; });

        var box = document.getElementById('aic-gen-files');
        if (box) {
            box.innerHTML = genAttachments.length
                ? '<div class="aic-file" style="max-width:100%">'
                    + '<i class="fa-solid fa-paperclip"></i><span>Dùng '
                    + genAttachments.length + ' tệp đang đính kèm: '
                    + genAttachments.length + ' tệp</span></div>'
                : '<div class="small muted">Chưa có tệp. Đóng hộp này, bấm 📎 để gửi tệp, '
                    + 'rồi mở lại để AI đọc nội dung tệp khi soạn.</div>';
        }
        // Điền sẵn câu hỏi gần nhất nếu có
        var promptEl = document.getElementById('aic-gen-prompt');
        if (promptEl.value.trim() === '' && state.lastBotText === '') {
            promptEl.value = el.input.value.trim();
        }
        modal.classList.add('is-open');
    }

    document.querySelectorAll('.aic-theme').forEach(function (t) {
        t.addEventListener('click', function () {
            document.querySelectorAll('.aic-theme').forEach(function (x) { x.classList.remove('is-on'); });
            t.classList.add('is-on');
            genTheme = t.dataset.theme;
        });
    });

    var btnDoc = document.getElementById('btn-gen-doc');
    var btnSlide = document.getElementById('btn-gen-slide');
    if (btnDoc) { btnDoc.addEventListener('click', function () { openModal('docx'); }); }
    if (btnSlide) { btnSlide.addEventListener('click', function () { openModal('pptx'); }); }
    document.getElementById('aic-gen-cancel').addEventListener('click', function () {
        modal.classList.remove('is-open');
    });
    modal.addEventListener('click', function (e) {
        if (e.target === modal) { modal.classList.remove('is-open'); }
    });
    document.getElementById('aic-gen-kind').addEventListener('change', function (e) {
        genKind = e.target.value;
        document.getElementById('aic-modal-title').textContent =
            genKind === 'pptx' ? 'Tạo bài trình bày (PowerPoint)' : 'Tạo văn bản (Word)';
        genOutline = null;
    });

    // Đính kèm tệp ngay trong modal tạo tài liệu
    var genAttachBtn = document.getElementById('aic-gen-attach');
    if (genAttachBtn) {
        genAttachBtn.addEventListener('click', function () {
            el.fileInput.click();
        });
    }

    /* ---------- Bước 1: soạn kịch bản ---------- */

    document.getElementById('aic-gen-run').addEventListener('click', function () {
        var prompt = document.getElementById('aic-gen-prompt').value.trim();
        var status = document.getElementById('aic-gen-status');
        if (prompt === '') {
            status.innerHTML = '<div class="flash flash-warning" style="margin:0">Hãy nhập yêu cầu.</div>';
            return;
        }

        genPrompt = prompt;
        var btn = this;
        btn.disabled = true;

        status.innerHTML =
            '<div class="sld-progress">' +
            '  <div class="sld-stage"><span class="dot"></span>' +
            '    <span class="sld-stage-text">AI đang soạn kịch bản ' +
                 (genKind === 'pptx' ? 'slide' : 'văn bản') + '…</span>' +
            '  </div>' +
            '  <div class="sld-bar"><i></i></div>' +
            '</div>';

        api('/api/ai/admin/slide/outline', {
            method: 'POST',
            body: JSON.stringify({
                _csrf: csrf,
                kind: genKind,
                prompt: prompt,
                theme: genTheme,
                conversation_id: state.convId,
                attachment_ids: genAttachments
            })
        }).then(function (r) {
            btn.disabled = false;
            if (!r || !r.success) {
                status.innerHTML = '<div class="flash flash-error" style="margin:0">'
                    + escHtml((r && r.error) || 'Không soạn được kịch bản.') + '</div>';
                return;
            }
            genOutline = r.outline;
            btn.innerHTML = '<i class="fa-solid fa-rotate"></i> Soạn lại kịch bản';
            status.innerHTML = '';
            modal.classList.remove('is-open');
            showScriptReview(r.outline, prompt);
        }).catch(function (e) {
            btn.disabled = false;
            status.innerHTML = '<div class="flash flash-error" style="margin:0">'
                + escHtml(e.message) + '</div>';
        });
    });

    /* ---------- Bước 2: duyệt & sửa kịch bản trong chat ---------- */

    function showScriptReview(outline, prompt) {
        if (el.hero) { el.hero.remove(); }
        addMsg('user', md(prompt));

        var wrap = document.createElement('div');
        wrap.className = 'aic-msg bot';
        wrap.innerHTML =
            '<div class="aic-avatar">AI</div>' +
            '<div class="aic-body">' +
            '<div class="aic-who">Trợ lý AI</div>' +
            '<div class="aic-text">' +
              '<p style="margin:0 0 4px"><b>Kịch bản đề xuất:</b> ' +
                escHtml((outline.title || 'Bài trình bày').replace(/\*\*/g, '')) + ' — ' +
                ((outline.slides || []).length) + ' slide.</p>' +
              '<p class="small muted" style="margin:0 0 6px">Bạn có thể yêu cầu chỉnh sửa ' +
                'bằng ô bên dưới. Ưng ý thì bấm <b>Tạo slide</b> — khi đó AI mới ' +
                'tìm ảnh cho từng slide rồi dựng tệp.</p>' +
              '<p class="sld-hint"><i class="fa-regular fa-image"></i> ' +
                'Đây mới là <b>kịch bản</b> nên chưa có ảnh — ảnh xuất hiện ở bước sau.</p>' +
            '</div></div>';

        var body = wrap.querySelector('.aic-body');
        el.thread.appendChild(wrap);

        var studio = window.SlideStudio.createStudio(outline, genTheme, {
            brand: cfg.brand || 'Mai Huy Hoạt',
            onEditSlide: function (index) {
                var slide = studio.getDraft().slides[index];
                var instruction = window.prompt(
                    'Mô tả thay đổi cho slide ' + (index + 1) + ':',
                    'Viết lại slide này ngắn hơn, 3 ý chính, thêm ví dụ thực tế.'
                );
                if (instruction && instruction.trim() !== '') {
                    reviseScript(studio, instruction, index);
                }
                void slide;
            }
        });
        body.appendChild(studio);

        // ---- Thanh hành động: ô yêu cầu chỉnh sửa + Duyệt ----
        var panel = document.createElement('div');
        panel.className = 'sld-actions';
        panel.innerHTML =
            '<div class="sld-ask">' +
            '  <input type="text" class="sld-ask-in" placeholder="' +
                (genKind === 'pptx'
                    ? 'VD: thêm slide về chi phí, bớt chữ ở slide 3, đổi ảnh sang chủ đề lớp học…'
                    : 'VD: thêm mục bài tập về nhà, viết dài hơn phần mở đầu…') + '">' +
            '  <button type="button" class="sld-ask-btn"><i class="fa-solid fa-paper-plane"></i></button>' +
            '</div>' +
            '<div class="sld-actions-row">' +
            '  <button type="button" class="btn btn-ghost btn-sm" data-act="theme">' +
            '    <i class="fa-solid fa-palette"></i> Đổi bộ màu</button>' +
            '  <button type="button" class="btn btn-ghost btn-sm" data-act="images">' +
            '    <i class="fa-solid fa-image"></i> Ảnh: Bật</button>' +
            '  <span style="flex:1"></span>' +
            '  <button type="button" class="btn btn-primary btn-sm" data-act="render">' +
            '    <i class="fa-solid fa-wand-magic-sparkles"></i> Tạo slide</button>' +
            '</div>' +
            '<div class="sld-msg"></div>';
        body.appendChild(panel);

        var askIn = panel.querySelector('.sld-ask-in');
        var msgBox = panel.querySelector('.sld-msg');
        var useImages = true;

        function setMsg(html, kind) {
            msgBox.innerHTML = html ? '<div class="sld-note ' + (kind || '') + '">' + html + '</div>' : '';
        }

        panel.querySelector('.sld-ask-btn').addEventListener('click', sendAsk);
        askIn.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); sendAsk(); }
        });

        function sendAsk() {
            var text = askIn.value.trim();
            if (text === '') { return; }
            askIn.value = '';
            reviseScript(studio, text, -1);
        }

        panel.querySelector('[data-act="images"]').addEventListener('click', function () {
            useImages = !useImages;
            this.innerHTML = '<i class="fa-solid fa-image"></i> Ảnh: ' + (useImages ? 'Bật' : 'Tắt');
            this.classList.toggle('is-off', !useImages);
        });

        panel.querySelector('[data-act="theme"]').addEventListener('click', function () {
            var keys = Object.keys(window.SlideStudio.THEMES);
            var idx = keys.indexOf(genTheme);
            genTheme = keys[(idx + 1) % keys.length];
            studio.setTheme(genTheme);
            setMsg('Đã đổi bộ màu sang <b>' + escHtml(genTheme) + '</b>.', 'ok');
        });

        panel.querySelector('[data-act="render"]').addEventListener('click', function () {
            var btn = this;
            btn.disabled = true;
            renderDeck(studio.getDraft(), useImages, panel, studio, btn);
        });

        scrollBottom();
        wrap.dataset.script = '1';
    }

    /** Gửi yêu cầu chỉnh sửa kịch bản tới AI (slideIndex = -1 là toàn bộ). */
    function reviseScript(studio, instruction, slideIndex) {
        var panel = studio.parentElement.querySelector('.sld-actions');
        var msgBox = panel ? panel.querySelector('.sld-msg') : null;
        var askBtn = panel ? panel.querySelector('.sld-ask-btn') : null;

        var text = slideIndex >= 0
            ? 'Chỉ sửa slide ' + (slideIndex + 1) + ': ' + instruction
            : instruction;

        if (msgBox) {
            msgBox.innerHTML = '<div class="sld-note"><span class="dot"></span> AI đang chỉnh kịch bản…</div>';
        }
        if (askBtn) { askBtn.disabled = true; }

        api('/api/ai/admin/slide/revise', {
            method: 'POST',
            body: JSON.stringify({
                _csrf: csrf,
                kind: genKind,
                outline: studio.getDraft(),
                instruction: text,
                attachment_ids: genAttachments
            })
        }).then(function (r) {
            if (askBtn) { askBtn.disabled = false; }
            if (!r || !r.success) {
                if (msgBox) {
                    msgBox.innerHTML = '<div class="sld-note err">'
                        + escHtml((r && r.error) || 'Không chỉnh được kịch bản.') + '</div>';
                }
                return;
            }
            studio.setDraft(r.outline);
            if (msgBox) {
                msgBox.innerHTML = '<div class="sld-note ok"><i class="fa-solid fa-check"></i> '
                    + (r.changed ? 'Đã cập nhật kịch bản.' : 'AI không thấy cần đổi gì.')
                    + ' Bấm <b>Tạo slide</b> khi đã hài lòng.</div>';
            }
            void msgBox;
        }).catch(function (e) {
            if (askBtn) { askBtn.disabled = false; }
            if (msgBox) {
                msgBox.innerHTML = '<div class="sld-note err">' + escHtml(e.message) + '</div>';
            }
        });
    }

    /* ---------- Bước 3: dựng tệp (tìm ảnh + xuất) ---------- */

    function renderDeck(outline, useImages, panel, studio, btn) {
        var msgBox = panel.querySelector('.sld-msg');
        var total = (outline.slides || []).length;

        msgBox.innerHTML =
            '<div class="sld-note"><div class="sld-stage">' +
            '  <span class="dot"></span><span class="sld-stage-text">Đang chuẩn bị dựng tệp…</span>' +
            '</div><div class="sld-bar"><i style="width:4%"></i></div></div>';

        var stageText = msgBox.querySelector('.sld-stage-text');
        var barFill = msgBox.querySelector('.sld-bar > i');

        fetch('/api/ai/admin/slide/render', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                _csrf: csrf,
                kind: genKind,
                outline: outline,
                theme: genTheme,
                conversation_id: state.convId,
                images: useImages
            })
        }).then(function (res) {
            if (!res.ok || !res.body) {
                return res.text().then(function (t) {
                    throw new Error(t.slice(0, 200) || ('HTTP ' + res.status));
                });
            }
            var reader = res.body.getReader();
            var dec = new TextDecoder();
            var buf = '';

            function pump() {
                return reader.read().then(function (r) {
                    if (r.done) { return; }
                    buf += dec.decode(r.value, { stream: true });
                    var i;
                    while ((i = buf.indexOf('\n\n')) !== -1) {
                        var chunk = buf.slice(0, i);
                        buf = buf.slice(i + 2);
                        chunk.split('\n').forEach(function (line) {
                            if (line.indexOf('data: ') !== 0) { return; }
                            var d;
                            try { d = JSON.parse(line.slice(6)); } catch (e) { return; }

                            if (d.type === 'stage') {
                                stageText.textContent = d.message;
                            } else if (d.type === 'image') {
                                stageText.textContent = d.message;
                                if (barFill) { barFill.style.width = Math.max(4, d.percent) + '%'; }
                            } else if (d.type === 'done') {
                                if (barFill) { barFill.style.width = '100%'; }
                                finishRender(d, studio, panel, btn);
                            } else if (d.type === 'error') {
                                btn.disabled = false;
                                msgBox.innerHTML = '<div class="sld-note err">'
                                    + escHtml(d.message) + '</div>';
                            }
                        });
                    }
                    return pump();
                });
            }
            return pump();
        }).catch(function (e) {
            btn.disabled = false;
            msgBox.innerHTML = '<div class="sld-note err">' + escHtml(e.message) + '</div>';
        });
    }

    /** Dựng xong: thay kịch bản bằng slide thật (có ảnh) + nút tải. */
    function finishRender(d, studio, panel, btn) {
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-check"></i> Đã tạo';

        var kb = Math.round(d.size / 1024);
        var msgBox = panel.querySelector('.sld-msg');
        msgBox.innerHTML =
            '<div class="sld-note ok">' +
            '<i class="fa-solid fa-circle-check"></i> Đã tạo <b>' + escHtml(d.title) + '</b> — '
            + ((d.outline && d.outline.slides) ? d.outline.slides.length : 0) + ' slide, ' + kb + ' KB.' +
            '</div>';

        var actions = panel.querySelector('.sld-actions-row');
        actions.innerHTML =
            '<a class="btn btn-primary btn-sm" href="' + d.download + '">' +
            '<i class="fa-solid fa-download"></i> Tải ' +
            (d.kind === 'pptx' ? 'slide' : 'văn bản') + '</a>' +
            '<a class="btn btn-ghost btn-sm" href="' + d.preview + '" target="_blank">' +
            '<i class="fa-solid fa-up-right-from-square"></i> Xem toàn màn hình</a>' +
            '<span style="flex:1"></span>' +
            '<button type="button" class="btn btn-ghost btn-sm" data-act="again">' +
            '<i class="fa-solid fa-rotate"></i> Sửa tiếp</button>';

        var again = actions.querySelector('[data-act="again"]');
        if (again) {
            again.addEventListener('click', function () {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-wand-magic-sparkles"></i> Tạo slide';
                actions.innerHTML =
                    '<button type="button" class="btn btn-ghost btn-sm" data-act="theme">' +
                    '<i class="fa-solid fa-palette"></i> Đổi bộ màu</button>' +
                    '<button type="button" class="btn btn-ghost btn-sm" data-act="images">' +
                    '<i class="fa-solid fa-image"></i> Ảnh: Bật</button>' +
                    '<span style="flex:1"></span>' +
                    '<button type="button" class="btn btn-primary btn-sm" data-act="render">' +
                    '<i class="fa-solid fa-wand-magic-sparkles"></i> Tạo slide</button>';
                msgBox.innerHTML = '';
            });
        }

        // Cập nhật lại khung xem với slide thật kèm ảnh
        if (d.outline && d.outline.slides) {
            studio.setDraft(d.outline);
        }
        scrollBottom();
    }


    /* ---------------- Toolbar nhanh dưới ô nhập ---------------- */

    function bindTool(id, fn) {
        var b = document.getElementById(id);
        if (b) { b.addEventListener('click', fn); }
    }

    bindTool('tool-slide', function () { openModal('pptx'); });
    bindTool('tool-word', function () { openModal('docx'); });
    bindTool('tool-summary', function () {
        el.input.value = state.attachments.length
            ? 'Tóm tắt tệp đính kèm thành các ý chính, dễ hiểu cho học sinh.'
            : 'Tóm tắt nội dung sau thành các ý chính: ';
        el.input.focus();
    });
    bindTool('tool-quiz', function () {
        el.input.value = state.attachments.length
            ? 'Tạo 5 câu hỏi trắc nghiệm từ nội dung tệp đính kèm, có đáp án và giải thích.'
            : 'Tạo 5 câu hỏi trắc nghiệm về chủ đề: ';
        el.input.focus();
    });

    /* ---------------- Gắn sự kiện ---------------- */

    el.send.addEventListener('click', send);
    el.input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            send();
        }
    });
    el.input.addEventListener('input', function () {
        el.input.style.height = 'auto';
        el.input.style.height = Math.min(el.input.scrollHeight, 200) + 'px';
    });

    document.querySelectorAll('.aic-suggest').forEach(function (b) {
        b.addEventListener('click', function () {
            el.input.value = b.dataset.prompt || b.textContent.trim();
            el.input.focus();
        });
    });

    el.attach.addEventListener('click', function () { el.fileInput.click(); });
    el.fileInput.addEventListener('change', function () {
        uploadFiles(el.fileInput.files);
        el.fileInput.value = '';
    });
    el.files.addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-idx]');
        if (!btn) { return; }
        state.attachments.splice(Number(btn.dataset.idx), 1);
        renderFiles();
    });

    el.provider.addEventListener('change', function () { fillModels(null); });

    el.rag && el.rag.addEventListener('change', function () {
        el.chipRag.classList.toggle('is-on', el.rag.checked);
    });
    el.graph && el.graph.addEventListener('change', function () {
        el.chipGraph.classList.toggle('is-on', el.graph.checked);
    });

    el.newBtn.addEventListener('click', function () {
        state.convId = 0;
        el.thread.innerHTML = '';
        state.attachments = [];
        renderFiles();
        el.list.querySelectorAll('.aic-item').forEach(function (it) { it.classList.remove('active'); });
        if (!document.getElementById('aic-hero')) {
            // Dựng lại hero
            var hero = document.createElement('div');
            hero.className = 'aic-hero';
            hero.id = 'aic-hero';
            hero.innerHTML = '<h2>Hôm nay thầy cần gì?</h2>' +
                '<p>Soạn giáo án, tạo slide, tóm tắt tài liệu, viết đề kiểm tra…</p>';
            el.thread.parentNode.insertBefore(hero, el.thread);
        }
        el.input.focus();
    });

    el.list.addEventListener('click', function (e) {
        var del = e.target.closest('.aic-item-del');
        if (del) {
            e.stopPropagation();
            if (!confirm('Xoá cuộc trò chuyện này?')) { return; }
            var id = del.dataset.id;
            api('/api/ai/admin/conversation/delete', {
                method: 'POST',
                body: JSON.stringify({ _csrf: csrf, id: Number(id) })
            }).then(function () {
                var item = del.closest('.aic-item');
                item && item.remove();
                if (Number(id) === state.convId) { el.newBtn.click(); }
            });
            return;
        }
        var item = e.target.closest('.aic-item');
        if (item) { loadConversation(Number(item.dataset.id)); }
    });

    el.speak.addEventListener('click', function () {
        state.speaking = !state.speaking;
        el.speak.style.color = state.speaking ? '#4f46e5' : '';
        if (!state.speaking && 'speechSynthesis' in window) {
            window.speechSynthesis.cancel();
        }
    });

    /* ---------------- Khởi động ---------------- */

    fillModels(cfg.initialModel || null);
    setupMic();
    el.input.focus();

    // Tự cuộn xuống tin cuối
    scrollBottom();
})();
