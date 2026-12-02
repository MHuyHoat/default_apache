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

    var recog = null;
    (function setupVoice() {
        var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR || !voiceBtn) {
            if (voiceBtn) {
                voiceBtn.style.opacity = '0.35';
                voiceBtn.title = 'Trình duyệt không hỗ trợ nhập giọng nói';
            }
            return;
        }
        recog = new SR();
        recog.lang = 'vi-VN';
        recog.continuous = false;
        recog.interimResults = true;

        recog.onresult = function (ev) {
            var t = '';
            for (var i = ev.resultIndex; i < ev.results.length; i++) {
                t += ev.results[i][0].transcript;
            }
            input.value = t;
        };
        recog.onend = function () {
            voiceBtn.classList.remove('is-rec');
            if (input.value.trim() !== '') {
                setHint('Đã nghe xong. Bấm nút gửi để phân tích.', '#4f46e5');
            }
        };
        recog.onerror = function (e) {
            voiceBtn.classList.remove('is-rec');
            setHint('Không nghe được: ' + e.error, '#dc2626');
        };

        voiceBtn.addEventListener('click', function () {
            if (voiceBtn.classList.contains('is-rec')) {
                recog.stop();
                voiceBtn.classList.remove('is-rec');
                return;
            }
            try {
                recog.start();
                voiceBtn.classList.add('is-rec');
                setHint('Đang nghe… hãy nói câu lệnh.', '#dc2626');
            } catch (e) {
                setHint('Không bật được micro.', '#dc2626');
            }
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
