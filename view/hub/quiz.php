<?php /** @var array $items @var array $topics @var string $topic */ ?>

<section class="hub-hero" style="padding:40px 0 32px">
    <div class="hub-wrap">
        <span class="eyebrow"><i class="fa-solid fa-circle-question"></i> Ôn tập trắc nghiệm</span>
        <h1 style="font-size:clamp(24px,3vw,32px)">Luyện kiến thức Tin học</h1>
        <p class="lead" style="margin-bottom:0">
            Trả lời từng câu, xem giải thích ngay và theo dõi điểm của mình. Phù hợp ôn tập trước kỳ thi.
        </p>
    </div>
</section>

<section class="hub-section tight">
    <div class="hub-wrap" style="max-width:820px">
        <?php if ($topics): ?>
            <div class="flex gap-8 wrap mb-24">
                <a class="btn btn-sm <?= $topic === '' ? 'btn-primary' : 'btn-ghost' ?>" href="/on-tap">Tất cả</a>
                <?php foreach ($topics as $t): ?>
                    <a class="btn btn-sm <?= $topic === $t ? 'btn-primary' : 'btn-ghost' ?>"
                       href="/on-tap?topic=<?= urlencode($t) ?>"><?= e($t) ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!$items): ?>
            <div class="card empty">
                <i class="fa-regular fa-circle-question"></i>
                <p>Chưa có câu hỏi ôn tập nào được chia sẻ.</p>
            </div>
        <?php else: ?>
            <div class="card mb-16" id="quizBar">
                <div class="flex spread items-center">
                    <div>
                        <div class="small muted">Tiến độ</div>
                        <b><span id="doneCount">0</span> / <?= count($items) ?> câu</b>
                    </div>
                    <div class="text-right">
                        <div class="small muted">Điểm</div>
                        <b id="scoreDisplay" style="font-size:20px;color:var(--brand)">0</b>
                    </div>
                </div>
                <div class="quiz-progress mt-8"><div id="quizProgress" style="width:0%"></div></div>
            </div>

            <div id="quizList" class="grid" style="gap:14px">
                <?php foreach ($items as $index => $q): ?>
                    <div class="card quiz-card" data-answer="<?= e($q['answer']) ?>">
                        <div class="flex gap-8 items-center wrap mb-16">
                            <span class="tag tag-brand">Câu <?= $index + 1 ?></span>
                            <span class="tag"><?= e($q['topic'] ?: 'Chung') ?></span>
                            <span class="tag <?= $q['difficulty'] === 'easy' ? 'tag-green' : ($q['difficulty'] === 'hard' ? 'tag-red' : 'tag-amber') ?>">
                                <?= $q['difficulty'] === 'easy' ? 'Dễ' : ($q['difficulty'] === 'hard' ? 'Khó' : 'Trung bình') ?>
                            </span>
                        </div>

                        <p class="quiz-content"><?= nl2br(e($q['content'])) ?></p>

                        <div class="quiz-options">
                            <?php foreach (['A', 'B', 'C', 'D'] as $opt): ?>
                                <?php $text = $q['option_' . strtolower($opt)]; ?>
                                <?php if ($text === '') continue; ?>
                                <button type="button" class="quiz-option" data-opt="<?= $opt ?>">
                                    <span class="quiz-key"><?= $opt ?></span>
                                    <span><?= e($text) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <div class="quiz-explain" style="display:none">
                            <b class="quiz-result"></b>
                            <?php if ($q['explanation']): ?>
                                <div class="small muted mt-8"><?= e($q['explanation']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
(function () {
    var cards = document.querySelectorAll('.quiz-card');
    var total = cards.length;
    var done = 0, score = 0;

    cards.forEach(function (card) {
        var answer = card.dataset.answer;
        var explain = card.querySelector('.quiz-explain');
        var result = card.querySelector('.quiz-result');

        card.querySelectorAll('.quiz-option').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (card.dataset.answered === '1') return;
                card.dataset.answered = '1';

                var picked = btn.dataset.opt;
                var correct = picked === answer;

                card.querySelectorAll('.quiz-option').forEach(function (b) {
                    b.disabled = true;
                    if (b.dataset.opt === answer) b.classList.add('is-correct');
                    else if (b.dataset.opt === picked) b.classList.add('is-wrong');
                });

                explain.style.display = '';
                result.textContent = correct ? '✓ Chính xác!' : '✗ Chưa đúng — đáp án là ' + answer;
                result.style.color = correct ? 'var(--green)' : 'var(--red)';

                done++;
                if (correct) score++;
                document.getElementById('doneCount').textContent = done;
                document.getElementById('scoreDisplay').textContent = score;
                document.getElementById('quizProgress').style.width = (done / total * 100) + '%';
            });
        });
    });
})();
</script>
