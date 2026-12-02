<?php /** @var array $items @var array $matrix @var array $topics @var string $topic @var ?array $edit */ ?>
<?php $isEdit = $edit !== null;
$levels = ['tieu-hoc' => 'Tiểu học', 'thcs' => 'THCS', 'thpt' => 'THPT'];
$diffs = ['easy' => 'Dễ', 'medium' => 'Trung bình', 'hard' => 'Khó']; ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Ngân hàng câu hỏi</h1>
        <p class="muted small mb-0">Soạn câu hỏi trắc nghiệm theo chủ đề và độ khó, tái sử dụng khi ra đề.</p>
    </div>
    <div class="flex gap-8 wrap">
        <select class="select" style="width:auto" onchange="location.href='/admin/questions?topic='+encodeURIComponent(this.value)">
            <option value="">— Tất cả chủ đề —</option>
            <?php foreach ($topics as $t): ?>
                <option value="<?= e($t) ?>" <?= $topic === $t ? 'selected' : '' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
        </select>
        <a class="btn btn-ghost btn-sm" href="/admin/questions"><i class="fa-solid fa-plus"></i> Thêm câu hỏi</a>
    </div>
</div>

<?php if ($matrix): ?>
    <div class="grid grid-4 mb-24">
        <?php foreach (array_slice($matrix, 0, 4) as $row): ?>
            <div class="card" style="padding:15px">
                <div class="small muted"><?= e($row['topic'] ?: 'Chưa phân loại') ?></div>
                <div style="font-size:20px;font-weight:800"><?= (int) $row['total'] ?></div>
                <div class="small muted">
                    Dễ <?= (int) $row['easy'] ?> · TB <?= (int) $row['medium'] ?> · Khó <?= (int) $row['hard'] ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="grid" style="grid-template-columns:1fr 440px;align-items:start">
    <div>
        <?php if (!$items): ?>
            <div class="card empty"><i class="fa-regular fa-circle-question"></i><p>Chưa có câu hỏi nào.</p></div>
        <?php else: ?>
            <div class="grid" style="gap:10px">
                <?php foreach ($items as $q): ?>
                    <div class="card" style="padding:16px">
                        <div class="flex gap-8 items-center wrap mb-8">
                            <span class="tag tag-brand"><?= e($q['topic'] ?: 'Chung') ?></span>
                            <span class="tag <?= $q['difficulty'] === 'easy' ? 'tag-green' : ($q['difficulty'] === 'hard' ? 'tag-red' : 'tag-amber') ?>">
                                <?= e($diffs[$q['difficulty']] ?? $q['difficulty']) ?>
                            </span>
                            <span class="tag"><?= e($levels[$q['level']] ?? $q['level']) ?></span>
                            <span class="small muted" style="margin-left:auto">
                                Đáp án: <b><?= e($q['answer']) ?></b>
                            </span>
                        </div>
                        <p style="margin:0 0 10px"><?= nl2br(e($q['content'])) ?></p>
                        <div class="grid grid-2" style="gap:6px;font-size:13px">
                            <div class="<?= $q['answer'] === 'A' ? 'q-correct' : '' ?>">A. <?= e($q['option_a']) ?></div>
                            <div class="<?= $q['answer'] === 'B' ? 'q-correct' : '' ?>">B. <?= e($q['option_b']) ?></div>
                            <div class="<?= $q['answer'] === 'C' ? 'q-correct' : '' ?>">C. <?= e($q['option_c']) ?></div>
                            <div class="<?= $q['answer'] === 'D' ? 'q-correct' : '' ?>">D. <?= e($q['option_d']) ?></div>
                        </div>
                        <div class="flex gap-8 mt-8">
                            <a class="btn btn-ghost btn-sm" href="/admin/questions?edit=<?= (int) $q['id'] ?>">Sửa</a>
                            <form method="post" action="/admin/questions/delete"
                                  onsubmit="return confirm('Xoá câu hỏi này?')">
                                <?= Security::csrfField() ?>
                                <input type="hidden" name="id" value="<?= (int) $q['id'] ?>">
                                <button class="btn btn-danger btn-sm" type="submit">Xoá</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2 style="font-size:15px;margin:0 0 16px"><?= $isEdit ? 'Sửa câu hỏi' : 'Thêm câu hỏi' ?></h2>
        <form method="post" action="/admin/questions/save">
            <?= Security::csrfField() ?>
            <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

            <div class="form-row">
                <div class="field">
                    <label>Chủ đề</label>
                    <input class="input" name="topic" placeholder="Vòng lặp" value="<?= e($edit['topic'] ?? '') ?>" list="topicList">
                    <datalist id="topicList">
                        <?php foreach ($topics as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?>
                    </datalist>
                </div>
                <div class="field">
                    <label>Độ khó</label>
                    <select class="select" name="difficulty">
                        <?php foreach ($diffs as $k => $v): ?>
                            <option value="<?= $k ?>" <?= ($edit['difficulty'] ?? 'easy') === $k ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="field">
                <label>Nội dung câu hỏi <span style="color:var(--red)">*</span></label>
                <textarea class="textarea" name="content" required style="min-height:80px"><?= e($edit['content'] ?? '') ?></textarea>
            </div>

            <div class="grid grid-2" style="gap:0 12px">
                <div class="field"><label>A</label><input class="input" name="option_a" value="<?= e($edit['option_a'] ?? '') ?>"></div>
                <div class="field"><label>B</label><input class="input" name="option_b" value="<?= e($edit['option_b'] ?? '') ?>"></div>
                <div class="field"><label>C</label><input class="input" name="option_c" value="<?= e($edit['option_c'] ?? '') ?>"></div>
                <div class="field"><label>D</label><input class="input" name="option_d" value="<?= e($edit['option_d'] ?? '') ?>"></div>
            </div>

            <div class="form-row">
                <div class="field">
                    <label>Đáp án đúng</label>
                    <select class="select" name="answer">
                        <?php foreach (['A', 'B', 'C', 'D'] as $opt): ?>
                            <option value="<?= $opt ?>" <?= ($edit['answer'] ?? 'A') === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Khối</label>
                    <select class="select" name="level">
                        <?php foreach ($levels as $k => $v): ?>
                            <option value="<?= $k ?>" <?= ($edit['level'] ?? 'thcs') === $k ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="field">
                <label>Giải thích</label>
                <textarea class="textarea" name="explanation" style="min-height:60px"><?= e($edit['explanation'] ?? '') ?></textarea>
            </div>

            <div class="field">
                <label>Chia sẻ cho học sinh</label>
                <select class="select" name="is_public">
                    <option value="0" <?= (int) ($edit['is_public'] ?? 0) === 0 ? 'selected' : '' ?>>Chỉ giáo viên</option>
                    <option value="1" <?= (int) ($edit['is_public'] ?? 0) === 1 ? 'selected' : '' ?>>Công khai (ôn tập)</option>
                </select>
            </div>

            <button class="btn btn-primary full" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Thêm câu hỏi' ?></button>
        </form>
    </div>
</div>
