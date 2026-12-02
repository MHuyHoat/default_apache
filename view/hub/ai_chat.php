<?php /** @var array $models @var string $default @var bool $alive @var array $conversations */ ?>

<section class="hub-section" style="padding-top:28px">
    <div class="hub-wrap">
        <div class="flex spread items-center mb-16 wrap gap-12">
            <div>
                <span class="eyebrow"><i class="fa-solid fa-wand-magic-sparkles"></i> Trợ lý AI nội bộ</span>
                <h1 style="font-size:clamp(22px,3vw,30px);margin:12px 0 4px">Hỏi AI về bài giảng, học sinh và công việc</h1>
                <p class="muted small mb-0">Chạy trên Ollama của riêng bạn — dữ liệu không rời khỏi máy chủ.</p>
            </div>
            <a class="btn btn-ghost btn-sm" href="/admin/ai"><i class="fa-solid fa-sliders"></i> Cấu hình AI</a>
        </div>

        <?php if (!$alive): ?>
            <div class="flash flash-error">
                <b>Ollama chưa chạy.</b> Bật service tại <a href="/admin/ai">trang cấu hình AI</a>
                hoặc chạy lệnh: <code>ollama serve</code>
            </div>
        <?php endif; ?>

        <div class="ai-shell">
            <!-- Sidebar lịch sử -->
            <aside class="ai-side">
                <button class="btn btn-primary full btn-sm mb-16" id="newChat">
                    <i class="fa-solid fa-plus"></i> Cuộc trò chuyện mới
                </button>
                <div class="ai-side-label">Gần đây</div>
                <div id="convList">
                    <?php foreach ($conversations as $conv): ?>
                        <button class="ai-conv" data-conv="<?= (int) $conv['id'] ?>">
                            <i class="fa-regular fa-message"></i>
                            <span><?= e(mb_substr($conv['title'], 0, 40)) ?></span>
                        </button>
                    <?php endforeach; ?>
                    <?php if (!$conversations): ?>
                        <p class="small muted" style="padding:8px">Chưa có cuộc trò chuyện nào.</p>
                    <?php endif; ?>
                </div>
            </aside>

            <!-- Khung chat -->
            <div class="ai-main">
                <div class="ai-toolbar">
                    <div class="flex gap-8 items-center wrap">
                        <select class="select" id="modelSelect" style="width:auto;min-width:200px">
                            <?php foreach ($models as $m): ?>
                                <?php if (!$m['installed']) continue; ?>
                                <option value="<?= e($m['name']) ?>" <?= $m['name'] === $default ? 'selected' : '' ?>>
                                    <?= e($m['label'] ?: $m['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <label class="ai-toggle">
                            <input type="checkbox" id="useRag" checked>
                            <span><i class="fa-solid fa-book"></i> RAG</span>
                        </label>
                        <label class="ai-toggle">
                            <input type="checkbox" id="useGraph" checked>
                            <span><i class="fa-solid fa-diagram-project"></i> GraphRAG</span>
                        </label>
                    </div>
                    <div class="small muted" id="usageBar">
                        <span id="tokenCount">0</span> token · <span id="costCount">$0.000000</span>
                    </div>
                </div>

                <div class="ai-messages" id="messages">
                    <div class="ai-empty" id="emptyState">
                        <i class="fa-solid fa-wand-magic-sparkles"></i>
                        <h3>Bắt đầu trò chuyện</h3>
                        <p class="muted small">Hỏi về cách dạy một chủ đề, soạn đề kiểm tra, tóm tắt tài liệu buổi học...</p>
                        <div class="ai-suggestions">
                            <button class="ai-sug">Gợi ý bài tập đệ quy cho lớp 8</button>
                            <button class="ai-sug">Tóm tắt tài liệu buổi học gần nhất</button>
                            <button class="ai-sug">Soạn 3 câu hỏi trắc nghiệm về vòng lặp Python</button>
                        </div>
                    </div>
                </div>

                <form class="ai-input" id="chatForm">
                    <textarea id="messageInput" rows="1" placeholder="Nhập câu hỏi... (Enter để gửi, Shift+Enter xuống dòng)"></textarea>
                    <button class="btn btn-primary" type="submit" id="sendBtn">
                        <i class="fa-solid fa-paper-plane"></i>
                    </button>
                </form>
            </div>
        </div>
    </div>
</section>

<script>
(function () {
    var conversationId = 0;
    var totalTokens = 0;
    var totalCost = 0;
    var messagesEl = document.getElementById('messages');
    var input = document.getElementById('messageInput');
    var sendBtn = document.getElementById('sendBtn');
    var emptyState = document.getElementById('emptyState');

    document.getElementById('newChat').addEventListener('click', function () {
        conversationId = 0;
        messagesEl.innerHTML = '';
        messagesEl.appendChild(emptyState);
        emptyState.style.display = '';
    });

    document.querySelectorAll('.ai-conv').forEach(function (btn) {
        btn.addEventListener('click', function () {
            loadConversation(btn.dataset.conv);
        });
    });

    document.querySelectorAll('.ai-sug').forEach(function (btn) {
        btn.addEventListener('click', function () {
            input.value = btn.textContent;
            input.focus();
            autoGrow();
        });
    });

    function loadConversation(id) {
        fetch('/api/ai/conversation/' + id)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success) return;
                conversationId = parseInt(id, 10);
                messagesEl.innerHTML = '';
                totalTokens = 0;
                totalCost = 0;
                data.messages.forEach(function (m) {
                    if (m.role === 'user') {
                        appendMessage('user', m.content, null);
                    } else if (m.role === 'assistant') {
                        appendMessage('assistant', m.content, m.sources);
                        totalTokens += parseInt(m.total_tokens || 0, 10);
                        totalCost += parseFloat(m.cost_usd || 0);
                    }
                });
                updateUsageBar();
            });
    }

    input.addEventListener('input', autoGrow);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            document.getElementById('chatForm').requestSubmit();
        }
    });

    function autoGrow() {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 160) + 'px';
    }

    document.getElementById('chatForm').addEventListener('submit', function (e) {
        e.preventDefault();
        var text = input.value.trim();
        if (!text) return;

        if (emptyState && emptyState.parentNode) {
            emptyState.style.display = 'none';
        }

        appendMessage('user', text, null);
        input.value = '';
        autoGrow();

        sendBtn.disabled = true;
        sendBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
        var thinking = appendThinking();

        fetch('/api/ai/chat', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                message: text,
                model: document.getElementById('modelSelect').value,
                conversation_id: conversationId,
                use_rag: document.getElementById('useRag').checked ? 1 : 0,
                use_graph: document.getElementById('useGraph').checked ? 1 : 0
            })
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            thinking.remove();
            if (!data.success) {
                appendMessage('assistant', '⚠️ ' + (data.error || 'Có lỗi xảy ra'), null);
                return;
            }
            conversationId = data.conversation_id;
            appendMessage('assistant', data.content, data.sources);
            totalTokens += parseInt(data.total_tokens || 0, 10);
            totalCost += parseFloat(data.cost_usd || 0);
            updateUsageBar();
        })
        .catch(function (err) {
            thinking.remove();
            appendMessage('assistant', '⚠️ Không kết nối được server: ' + err.message, null);
        })
        .finally(function () {
            sendBtn.disabled = false;
            sendBtn.innerHTML = '<i class="fa-solid fa-paper-plane"></i>';
        });
    });

    function updateUsageBar() {
        document.getElementById('tokenCount').textContent = totalTokens.toLocaleString('vi-VN');
        document.getElementById('costCount').textContent = '$' + totalCost.toFixed(6);
    }

    function appendThinking() {
        var el = document.createElement('div');
        el.className = 'ai-msg ai-msg-assistant';
        el.innerHTML = '<div class="ai-avatar"><i class="fa-solid fa-robot"></i></div>' +
            '<div class="ai-bubble"><span class="ai-typing"><i></i><i></i><i></i></span></div>';
        messagesEl.appendChild(el);
        scrollBottom();
        return el;
    }

    function appendMessage(role, content, sources) {
        var el = document.createElement('div');
        el.className = 'ai-msg ai-msg-' + role;
        var avatar = role === 'user'
            ? '<div class="ai-avatar ai-avatar-user"><i class="fa-solid fa-user"></i></div>'
            : '<div class="ai-avatar"><i class="fa-solid fa-robot"></i></div>';

        var html = '<div class="ai-bubble">' + formatText(content);
        if (sources && sources.length) {
            html += '<div class="ai-sources"><div class="ai-sources-label"><i class="fa-solid fa-book-open"></i> Nguồn tham khảo</div>';
            sources.forEach(function (s, i) {
                html += '<div class="ai-source"><b>[' + (i + 1) + ']</b> ' + escapeHtml(s.title) +
                        ' <span class="muted">· ' + (s.similarity * 100).toFixed(0) + '%</span></div>';
            });
            html += '</div>';
        }
        html += '</div>';
        el.innerHTML = avatar + html;
        messagesEl.appendChild(el);
        scrollBottom();
    }

    function formatText(text) {
        var safe = escapeHtml(text);

        // Code block
        safe = safe.replace(/```(\w*)\n?([\s\S]*?)```/g, function (m, lang, code) {
            return '<pre class="output">' + code.replace(/^\n/, '') + '</pre>';
        });

        // Bảng markdown: | a | b |  /  |---|---|
        safe = safe.replace(/(^|\n)(\|[^\n]*\|)\n\|[-:\s|]+\|\n((?:\|[^\n]*\|(?:\n|$))+)/g,
            function (m, lead, header, body) {
                function cells(row) {
                    return row.replace(/^\||\|$/g, '').split('|')
                        .map(function (c) { return c.trim(); });
                }
                var html = '<table class="ai-table"><thead><tr>';
                cells(header).forEach(function (c) { html += '<th>' + c + '</th>'; });
                html += '</tr></thead><tbody>';
                body.trim().split('\n').forEach(function (row) {
                    html += '<tr>';
                    cells(row).forEach(function (c) { html += '<td>' + c + '</td>'; });
                    html += '</tr>';
                });
                html += '</tbody></table>';
                return lead + html;
            });

        // Tiêu đề markdown
        safe = safe.replace(/(^|\n)###\s+(.+)/g, '$1<h4 class="ai-h4">$2</h4>');
        safe = safe.replace(/(^|\n)##\s+(.+)/g, '$1<h3 class="ai-h3">$2</h3>');

        // Danh sách có số
        safe = safe.replace(/(^|\n)((?:\d+\.\s+[^\n]+\n?)+)/g, function (m, lead, block) {
            var items = block.trim().split('\n').map(function (line) {
                return '<li>' + line.replace(/^\d+\.\s+/, '') + '</li>';
            }).join('');
            return lead + '<ol class="ai-list">' + items + '</ol>';
        });

        // Inline code, bold
        safe = safe.replace(/`([^`\n]+)`/g, '<code>$1</code>');
        safe = safe.replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>');

        // Xuống dòng còn lại
        safe = safe.replace(/\n/g, '<br>');
        return safe;
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function scrollBottom() {
        messagesEl.scrollTop = messagesEl.scrollHeight;
    }
})();
</script>
