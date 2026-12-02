<?php /** @var array $problem @var array $samples @var int $testCount @var bool $available */ ?>
<?php $diffLabel = match ($problem['difficulty']) {
    'easy' => 'Dễ', 'medium' => 'Trung bình', 'hard' => 'Khó', default => $problem['difficulty']
}; ?>

<section class="hub-section">
    <div class="hub-wrap">
        <a class="small muted" href="/judge" style="display:inline-block;margin-bottom:14px">&larr; Danh sách bài</a>

        <div class="grid" style="grid-template-columns:1fr 1fr;align-items:start">
            <!-- Đề bài -->
            <div>
                <div class="card">
                    <div class="flex spread items-center mb-8">
                        <span class="mono small muted"><?= e($problem['code']) ?></span>
                        <span class="tag <?= $diffLabel === 'Dễ' ? 'tag-green' : ($diffLabel === 'Khó' ? 'tag-red' : 'tag-amber') ?>"><?= e($diffLabel) ?></span>
                    </div>
                    <h1 style="font-size:22px;margin:0 0 14px"><?= e($problem['title']) ?></h1>
                    <div class="prose" style="font-size:14px"><?= nl2br(e($problem['statement'])) ?></div>

                    <?php if ($problem['input_spec']): ?>
                        <h3 class="mt-16" style="font-size:14px">Dữ liệu vào</h3>
                        <div class="small"><?= nl2br(e($problem['input_spec'])) ?></div>
                    <?php endif; ?>
                    <?php if ($problem['output_spec']): ?>
                        <h3 class="mt-16" style="font-size:14px">Kết quả ra</h3>
                        <div class="small"><?= nl2br(e($problem['output_spec'])) ?></div>
                    <?php endif; ?>

                    <div class="flex gap-16 small muted mt-16">
                        <span><i class="fa-regular fa-clock"></i> <?= e((string) $problem['time_limit']) ?>s</span>
                        <span><i class="fa-solid fa-flask"></i> <?= (int) $testCount ?> test</span>
                        <?php if ($problem['topic']): ?><span><i class="fa-solid fa-tag"></i> <?= e($problem['topic']) ?></span><?php endif; ?>
                    </div>
                </div>

                <?php if ($samples): ?>
                    <div class="card mt-16">
                        <h3 style="font-size:14px;margin:0 0 12px">Ví dụ</h3>
                        <?php foreach ($samples as $i => $sample): ?>
                            <div class="small muted" style="margin-bottom:6px">Ví dụ <?= $i + 1 ?></div>
                            <div class="grid grid-2" style="gap:10px;margin-bottom:12px">
                                <div>
                                    <div class="small muted mb-8">Input</div>
                                    <pre class="output"><?= e($sample['input']) ?></pre>
                                </div>
                                <div>
                                    <div class="small muted mb-8">Output</div>
                                    <pre class="output"><?= e($sample['expected']) ?></pre>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Editor -->
            <div>
                <div class="card" style="position:sticky;top:80px">
                    <div class="flex spread items-center mb-16">
                        <h3 style="font-size:14px;margin:0">Code của bạn</h3>
                        <span class="tag">Python 3</span>
                    </div>

                    <div class="field">
                        <label for="student">Tên của bạn (không bắt buộc)</label>
                        <input class="input" id="student" placeholder="Ví dụ: Nguyễn Đan Chi - 8ICT" maxlength="80">
                    </div>

                    <div class="field">
                        <label for="source">Source code</label>
                        <textarea class="textarea code" id="source" rows="16" spellcheck="false"
                                  placeholder="# Nhập code Python ở đây&#10;a, b = map(int, input().split())&#10;print(a + b)"><?= e($problem['code'] === 'TONG2SO' ? "a, b = map(int, input().split())\nprint(a + b)" : '') ?></textarea>
                        <div class="hint">Dùng <code>input()</code> để đọc dữ liệu, <code>print()</code> để xuất kết quả.</div>
                    </div>

                    <div class="flex gap-8">
                        <button class="btn btn-primary" id="runBtn" <?= $available ? '' : 'disabled' ?>>
                            <i class="fa-solid fa-play"></i> Chấm bài
                        </button>
                        <button class="btn btn-ghost btn-sm" id="clearBtn" type="button">Xoá</button>
                    </div>

                    <div id="result" class="mt-16"></div>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
(function () {
    var problemId = <?= (int) $problem['id'] ?>;
    var runBtn = document.getElementById('runBtn');
    var clearBtn = document.getElementById('clearBtn');
    var resultBox = document.getElementById('result');
    var source = document.getElementById('source');

    clearBtn.addEventListener('click', function () {
        source.value = '';
        resultBox.innerHTML = '';
        source.focus();
    });

    var labels = {
        AC: 'Accepted — Đúng hết',
        WA: 'Wrong Answer — Sai kết quả',
        TLE: 'Time Limit — Quá thời gian',
        RTE: 'Runtime Error — Lỗi khi chạy',
        CE: 'Compile Error — Lỗi code',
        OLE: 'Output Limit — Xuất quá nhiều'
    };

    runBtn.addEventListener('click', function () {
        runBtn.disabled = true;
        runBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Đang chấm...';
        resultBox.innerHTML = '<div class="small muted">Đang chạy code trong sandbox...</div>';

        fetch('/api/judge/run', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                problem_id: problemId,
                source: source.value,
                student: document.getElementById('student').value
            })
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.success) {
                resultBox.innerHTML = '<div class="flash flash-error">' + escapeHtml(data.error || 'Có lỗi xảy ra') + '</div>';
                return;
            }
            renderResult(data);
        })
        .catch(function (err) {
            resultBox.innerHTML = '<div class="flash flash-error">Không kết nối được máy chấm: ' + escapeHtml(err.message) + '</div>';
        })
        .finally(function () {
            runBtn.disabled = false;
            runBtn.innerHTML = '<i class="fa-solid fa-play"></i> Chấm bài';
        });
    });

    function renderResult(data) {
        var html = '';
        html += '<div class="card" style="padding:16px;border-color:var(--line)">';
        html += '<div class="flex spread items-center mb-8">';
        html += '<span class="verdict verdict-' + data.verdict + '" style="font-size:18px">' + data.verdict + '</span>';
        html += '<span class="small muted">' + data.passed + '/' + data.total + ' test · ' + data.time_ms + 'ms</span>';
        html += '</div>';
        html += '<div class="small muted mb-16">' + (labels[data.verdict] || '') + '</div>';

        (data.detail || []).forEach(function (c) {
            html += '<div style="border-top:1px dashed var(--line);padding-top:10px;margin-top:10px">';
            html += '<div class="flex gap-8 items-center mb-8">';
            html += '<span class="verdict verdict-' + c.verdict + '">' + c.verdict + '</span>';
            html += '<span class="small muted">Test ' + c.case + (c.sample ? ' (ví dụ)' : '') + ' · ' + c.time_ms + 'ms</span>';
            html += '</div>';
            if (c.error) {
                html += '<pre class="output err">' + escapeHtml(c.error) + '</pre>';
            }
            if (c.sample) {
                html += '<div class="grid grid-2" style="gap:8px;margin-top:8px">';
                html += '<div><div class="small muted">Mong đợi</div><pre class="output">' + escapeHtml(c.expected) + '</pre></div>';
                html += '<div><div class="small muted">Nhận được</div><pre class="output">' + escapeHtml(c.actual) + '</pre></div>';
                html += '</div>';
            }
            html += '</div>';
        });

        html += '</div>';
        resultBox.innerHTML = html;
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
})();
</script>
