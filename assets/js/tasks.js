/* ============================================================
   Công việc & nhắc việc: AI hiểu câu nói, nhập bằng giọng nói
   ============================================================ */
(function () {
    'use strict';

    var cfg = window.TASK_CFG || {};
    var csrf = cfg.csrf || '';

    var input    = document.getElementById('task-input');
    var parseBtn = document.getElementById('task-parse');
    var voiceBtn = document.getElementById('task-voice');
    var hint     = document.getElementById('task-hint');
    var draft    = document.getElementById('task-draft');
    if (!input || !parseBtn) { return; }

    var dTitle = document.getElementById('draft-title');
    var dDue   = document.getElementById('draft-due');
    var dCat   = document.getElementById('draft-category');
    var dPrio  = document.getElementById('draft-priority');
    var dLead  = document.getElementById('draft-lead');
    var dDetail= document.getElementById('draft-detail');
    var dMeta  = document.getElementById('draft-meta');
    var source = 'ai';
    var rawInput = '';

    /* ---------------- Phân tích bằng AI ---------------- */

    function setHint(text, color) {
        hint.innerHTML = text;
        hint.style.color = color || '';
    }

    function parseText() {
        var text = input.value.trim();
        if (text === '') {
            setHint('Hãy nhập hoặc nói nội dung công việc.', '#dc2626');
            return;
        }

        parseBtn.disabled = true;
        setHint('<span class="aic-typing" style="vertical-align:middle"><i></i><i></i><i></i></span> Đang hiểu…', '#4f46e5');
        rawInput = text;

        fetch('/api/tasks/parse', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ text: text })
        }).then(function (r) { return r.json(); }).then(function (d) {
            parseBtn.disabled = false;
            if (!d.success) {
                setHint(d.error || 'Không hiểu được nội dung.', '#dc2626');
                return;
            }
            fillDraft(d.task, d.source, d.labels);
            setHint('Đã hiểu. Xem lại rồi bấm <b>Lưu công việc</b>.', '#059669');
        }).catch(function (e) {
            parseBtn.disabled = false;
            setHint('Lỗi: ' + e.message, '#dc2626');
        });
    }

    /** datetime-local cần 'YYYY-MM-DDTHH:MM' */
    function toLocalInput(value) {
        if (!value) { return ''; }
        var s = String(value).replace(' ', 'T');
        return s.length >= 16 ? s.slice(0, 16) : s;
    }

    function fillDraft(task, src, labels) {
        source = src || 'ai';
        dTitle.value = task.title || rawInput.slice(0, 120);
        dDue.value = toLocalInput(task.due_at);
        dCat.value = task.category || 'khac';
        dPrio.value = task.priority || 'normal';
        dLead.value = task.remind_lead != null ? task.remind_lead : 30;
        dDetail.value = task.detail || '';

        var conf = task.confidence ? Math.round(task.confidence * 100) : 0;
        dMeta.textContent = (source === 'rule' ? 'Hiểu bằng quy tắc' : 'Hiểu bằng AI')
            + (conf ? ' · tin cậy ' + conf + '%' : '');

        draft.style.display = 'block';
        dTitle.focus();
        dTitle.select();
    }

    /* ---------------- Lưu ---------------- */

    function saveDraft() {
        var title = dTitle.value.trim();
        if (title === '') {
            dTitle.focus();
            return;
        }

        var btn = document.getElementById('draft-save');
        btn.disabled = true;

        fetch('/api/tasks/save', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                _csrf: csrf,
                title: title,
                detail: dDetail.value,
                category: dCat.value,
                priority: dPrio.value,
                due_at: dDue.value ? dDue.value.replace('T', ' ') + ':00' : '',
                remind_lead: Number(dLead.value) || 0,
                source: source,
                raw_input: rawInput,
                confidence: 0.9
            })
        }).then(function (r) { return r.json(); }).then(function (d) {
            btn.disabled = false;
            if (!d.success) {
                setHint(d.error || 'Không lưu được.', '#dc2626');
                return;
            }
            setHint('Đã lưu. Đang tải lại…', '#059669');
            setTimeout(function () { window.location.href = '/admin/tasks'; }, 500);
        }).catch(function (e) {
            btn.disabled = false;
            setHint('Lỗi: ' + e.message, '#dc2626');
        });
    }

    /* ---------------- Giọng nói ---------------- */

    // Dùng HubVoice (assets/js/voice-input.js) — logic ghép transcript đã sửa
    // lỗi mất chữ khi Chrome Android trả results tích luỹ.
    (function setupVoice() {
        if (!voiceBtn) { return; }

        var voice = (window.HubVoice && window.HubVoice.create({
            getBase: function () { return input.value; },
            onText: function (text) { input.value = text; },
            onState: function (s) { voiceBtn.classList.toggle('is-rec', s === 'listening'); },
            onHint: function (msg, level) {
                setHint(msg, level === 'error' ? '#dc2626'
                    : level === 'ok' ? '#059669'
                    : level === 'warn' ? '#b45309' : '#4f46e5');
            },
            onError: function (info) {
                // not-allowed trên Android thường do WebView trong app: đưa nút
                // mở bằng Chrome thật để người dùng bấm là dùng được ngay.
                if (info.action !== 'chrome') { return; }
                var url = window.HubVoice.chromeIntentUrl();
                setHint(info.text
                    + '<br><a href="' + url + '" class="btn btn-sm btn-primary" '
                    + 'style="display:inline-block;margin-top:8px">'
                    + 'Mở bằng Chrome</a>', '#dc2626');
            }
        })) || null;

        if (!voice || !voice.supported) {
            // Không im lặng nữa: nút vẫn bấm được và giải thích cách nhập.
            voiceBtn.classList.add('is-unsupported');
            voiceBtn.title = 'Trình duyệt không hỗ trợ nhận giọng nói — bấm để xem cách khắc phục';
        }

        voiceBtn.addEventListener('click', function () {
            if (!voice || !voice.supported) {
                setHint(
                    'Trình duyệt này không hỗ trợ nhận giọng nói. Hãy mở bằng <b>Chrome</b> '
                    + '(không dùng trình duyệt trong Zalo/Facebook), hoặc bấm nút 🎤 trên '
                    + 'bàn phím Gboard để nói.',
                    '#b45309'
                );
                return;
            }
            voice.toggle();
        });
    })();

    /* ---------------- Gắn sự kiện ---------------- */

    parseBtn.addEventListener('click', parseText);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
            e.preventDefault();
            parseText();
        }
    });

    document.getElementById('draft-save').addEventListener('click', saveDraft);
    document.getElementById('draft-cancel').addEventListener('click', function () {
        draft.style.display = 'none';
        setHint('');
    });

    var aiToggle = document.getElementById('task-ai-toggle');
    var aiChip = document.getElementById('task-ai-chip');
    if (aiToggle) {
        aiToggle.addEventListener('change', function () {
            aiChip.classList.toggle('is-on', aiToggle.checked);
            fetch('/admin/tasks/settings', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: '_csrf=' + encodeURIComponent(csrf)
                    + '&ai_enabled=' + (aiToggle.checked ? '1' : '0')
                    + '&remind_lead=' + encodeURIComponent(
                        (document.querySelector('input[name="remind_lead"]') || {}).value || '30')
                    + '&default_email=' + encodeURIComponent(
                        (document.querySelector('input[name="default_email"]') || {}).value || '')
                    + '&telegram_chat_id=' + encodeURIComponent(
                        (document.querySelector('input[name="telegram_chat_id"]') || {}).value || '')
            });
        });
    }

    /* ---------------- Telegram chat ID ---------------- */

    var tgBtn = document.getElementById('tg-discover');
    if (tgBtn) {
        tgBtn.addEventListener('click', function () {
            tgBtn.disabled = true;
            fetch('/admin/tasks/telegram-chats', { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    tgBtn.disabled = false;
                    if (!d.ok) {
                        alert('Không lấy được: ' + (d.error || 'lỗi'));
                        return;
                    }
                    if (!d.chats || !d.chats.length) {
                        alert('Chưa thấy chat nào.\nHãy mở Telegram, chat với bot của bạn 1 tin rồi thử lại.');
                        return;
                    }
                    var list = d.chats.map(function (c) {
                        return c.id + ' — ' + (c.name || c.user || c.type);
                    }).join('\n');
                    var pick = prompt('Chọn chat ID để dùng:\n\n' + list + '\n\nNhập ID:',
                        d.chats[0].id);
                    if (pick) { document.getElementById('tg-chat').value = pick; }
                })
                .catch(function () { tgBtn.disabled = false; });
        });
    }
})();
