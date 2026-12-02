<?php
/**
 * Widget trợ lý AI nổi ở góc dưới phải — dành cho học sinh.
 * Chỉ RAG trên kho tài liệu, không cần đăng nhập, không tạo tệp.
 */
try {
    $aiWidgetOn = Database::setting('ai_public_enabled', '1') === '1';
    $aiWidgetRate = (int) (Database::setting('ai_public_rate', '20') ?: 20);
} catch (Throwable) {
    $aiWidgetOn = false;
    $aiWidgetRate = 20;
}
?>
<?php if ($aiWidgetOn): ?>
<link rel="stylesheet" href="<?= asset('/assets/css/ai-chat.css') ?>">

<button class="aiw-btn" type="button" id="aiw-btn" title="Hỏi trợ lý AI" aria-label="Mở trợ lý AI">
    <i class="fa-solid fa-comment-dots" id="aiw-btn-icon"></i>
</button>

<div class="aiw-panel" id="aiw-panel" role="dialog" aria-label="Trợ lý AI">
    <div class="aiw-head">
        <i class="fa-solid fa-wand-magic-sparkles" style="font-size:17px"></i>
        <div>
            <b>Trợ lý học tập</b>
            <small>Trả lời từ tài liệu của thầy Hoạt</small>
        </div>
        <button type="button" id="aiw-close" aria-label="Đóng">
            <i class="fa-solid fa-xmark"></i>
        </button>
    </div>

    <div class="aiw-body" id="aiw-body">
        <div class="aiw-msg bot">
            <div class="aiw-bubble">
                Chào bạn 👋 Mình trả lời dựa trên tài liệu, bài giảng và bài viết trên trang này.
                Bạn muốn hỏi gì?
            </div>
        </div>
    </div>

    <div class="aiw-compose">
        <div class="aiw-row">
            <textarea class="aiw-input" id="aiw-input" rows="1"
                      placeholder="Hỏi về bài giảng, thuật toán, bài tập…"></textarea>
            <button class="aiw-send" type="button" id="aiw-send" aria-label="Gửi">
                <i class="fa-solid fa-arrow-up"></i>
            </button>
        </div>
        <div class="aiw-foot" id="aiw-foot">Chỉ dựa trên tài liệu của trang · tối đa <?= $aiWidgetRate ?> câu/giờ</div>
    </div>
</div>

<script>
(function () {
    'use strict';
    var btn = document.getElementById('aiw-btn');
    var panel = document.getElementById('aiw-panel');
    var closeBtn = document.getElementById('aiw-close');
    var body = document.getElementById('aiw-body');
    var input = document.getElementById('aiw-input');
    var sendBtn = document.getElementById('aiw-send');
    var foot = document.getElementById('aiw-foot');
    var icon = document.getElementById('aiw-btn-icon');
    if (!btn || !panel) { return; }

    var busy = false;

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function md(src) {
        var t = esc(src || '');
        t = t.replace(/```[\s\S]*?```/g, function (m) {
            return '<pre style="background:#0f172a;color:#e2e8f0;padding:10px;border-radius:8px;' +
                   'overflow-x:auto;font-size:12px;margin:6px 0">' +
                   esc(m.replace(/```\w*\n?/g, '').replace(/```$/, '')) + '</pre>';
        });
        t = t.replace(/`([^`\n]+)`/g, '<code>$1</code>')
             .replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>')
             .replace(/(?:^[-*+] .*$\n?)+/gm, function (m) {
                 return '<ul>' + m.trim().split('\n').map(function (l) {
                     return '<li>' + l.replace(/^[-*+] /, '') + '</li>';
                 }).join('') + '</ul>';
             })
             .replace(/(?:^\d+\. .*$\n?)+/gm, function (m) {
                 return '<ol>' + m.trim().split('\n').map(function (l) {
                     return '<li>' + l.replace(/^\d+\. /, '') + '</li>';
                 }).join('') + '</ol>';
             });
        return t.split(/\n{2,}/).map(function (p) {
            p = p.trim();
            if (p === '') { return ''; }
            if (/^<(ul|ol|pre)/.test(p)) { return p; }
            return '<p>' + p.replace(/\n/g, '<br>') + '</p>';
        }).join('');
    }

    function bubble(role, html) {
        var d = document.createElement('div');
        d.className = 'aiw-msg ' + role;
        d.innerHTML = '<div class="aiw-bubble">' + html + '</div>';
        body.appendChild(d);
        body.scrollTop = body.scrollHeight;
        return d.querySelector('.aiw-bubble');
    }

    function open() {
        panel.classList.add('is-open');
        btn.classList.add('is-open');
        if (icon) { icon.className = 'fa-solid fa-xmark'; }
        setTimeout(function () { input.focus(); }, 120);
    }
    function close() {
        panel.classList.remove('is-open');
        btn.classList.remove('is-open');
        if (icon) { icon.className = 'fa-solid fa-comment-dots'; }
    }

    btn.addEventListener('click', function () {
        if (panel.classList.contains('is-open')) { close(); } else { open(); }
    });
    closeBtn.addEventListener('click', close);

    function ask() {
        var text = input.value.trim();
        if (text === '' || busy) { return; }

        bubble('user', md(text));
        input.value = '';
        input.style.height = 'auto';
        busy = true;
        sendBtn.disabled = true;

        var b = bubble('bot', '<span class="aic-typing"><i></i><i></i><i></i></span>');

        fetch('/api/ai/widget/ask', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ message: text })
        }).then(function (r) { return r.json(); }).then(function (d) {
            busy = false;
            sendBtn.disabled = false;
            if (!d.success) {
                b.innerHTML = '<span style="color:#b91c1c">' + esc(d.error || 'Có lỗi xảy ra.') + '</span>';
                return;
            }
            b.innerHTML = md(d.content);
            if (d.sources && d.sources.length) {
                b.insertAdjacentHTML('beforeend',
                    '<div class="aiw-src"><b>Nguồn:</b> ' +
                    d.sources.slice(0, 3).map(function (s) { return esc(s.title); }).join(' · ') +
                    '</div>');
            }
            if (typeof d.remaining === 'number') {
                foot.textContent = 'Còn ' + d.remaining + ' câu hỏi trong giờ này';
            }
            body.scrollTop = body.scrollHeight;
        }).catch(function () {
            busy = false;
            sendBtn.disabled = false;
            b.innerHTML = '<span style="color:#b91c1c">Không kết nối được máy chủ.</span>';
        });
    }

    sendBtn.addEventListener('click', ask);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            ask();
        }
    });
    input.addEventListener('input', function () {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 90) + 'px';
    });
})();
</script>
<?php endif; ?>
