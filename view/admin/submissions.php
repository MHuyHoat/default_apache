<?php /** @var array $items @var array $contests @var int $contestId @var string $keyword */ ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Bài nộp của học sinh</h1>
        <p class="muted small mb-0"><?= count($items) ?> bài nộp</p>
    </div>
    <form method="get" class="flex gap-8 wrap">
        <select class="select" name="contest" style="width:auto" onchange="this.form.submit()">
            <option value="0">— Tất cả kỳ thi —</option>
            <?php foreach ($contests as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= $contestId === (int) $c['id'] ? 'selected' : '' ?>>
                    <?= e($c['title']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <input class="input" name="q" value="<?= e($keyword) ?>" placeholder="Tìm học sinh..." style="width:200px">
        <button class="btn btn-ghost btn-sm" type="submit">Tìm</button>
    </form>
</div>

<?php if (!$items): ?>
    <div class="card empty"><i class="fa-solid fa-inbox"></i><p>Chưa có bài nộp nào.</p></div>
<?php else: ?>
    <div class="grid" style="gap:12px">
        <?php foreach ($items as $sub): ?>
            <?php
            $files = is_array($sub['files']) ? $sub['files'] : [];
            $graded = $sub['score'] !== null;
            ?>
            <div class="card" style="padding:18px">
                <div class="flex spread items-start gap-16 wrap">
                    <div style="flex:1;min-width:240px">
                        <div class="flex gap-8 items-center mb-8 wrap">
                            <b><?= e($sub['student_name']) ?></b>
                            <span class="tag"><?= e($sub['class_name'] ?: '—') ?></span>
                            <?php if ($graded): ?>
                                <span class="tag tag-green"><?= e((string) $sub['score']) ?> điểm</span>
                            <?php else: ?>
                                <span class="tag tag-amber">Chờ chấm</span>
                            <?php endif; ?>
                        </div>
                        <div class="small muted mb-8">
                            <i class="fa-regular fa-calendar"></i> <?= vn_date($sub['created_at']) ?>
                            · <?= e($sub['contest_title'] ?? '—') ?>
                        </div>
                        <?php if ($sub['note']): ?>
                            <div class="small" style="background:var(--canvas);padding:8px 10px;border-radius:8px;margin-bottom:10px">
                                <span class="muted">Ghi chú:</span> <?= e($sub['note']) ?>
                            </div>
                        <?php endif; ?>
                        <div class="flex gap-8 wrap">
                            <?php foreach ($files as $file): ?>
                                <span class="tag">
                                    <i class="fa-regular fa-file"></i>
                                    <?= e($file['name'] ?? '') ?>
                                    <span class="muted">(<?= round(((int) ($file['size'] ?? 0)) / 1024) ?>KB)</span>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div style="min-width:280px;flex-shrink:0">
                        <form method="post" action="/admin/submissions/grade">
                            <?= Security::csrfField() ?>
                            <input type="hidden" name="id" value="<?= (int) $sub['id'] ?>">
                            <input type="hidden" name="contest_id" value="<?= (int) $sub['contest_id'] ?>">
                            <div class="flex gap-8 mb-8">
                                <input class="input" type="number" name="score" step="0.25" min="0" max="10"
                                       placeholder="Điểm" style="width:90px"
                                       value="<?= $sub['score'] !== null ? e((string) $sub['score']) : '' ?>">
                                <button class="btn btn-primary btn-sm" type="submit">Lưu điểm</button>
                                <a class="btn btn-ghost btn-sm" href="/admin/submissions/<?= (int) $sub['id'] ?>/download">
                                    <i class="fa-solid fa-download"></i> ZIP
                                </a>
                            </div>
                            <input class="input" name="teacher_note" placeholder="Nhận xét cho học sinh"
                                   value="<?= e($sub['teacher_note']) ?>" style="font-size:13px">
                        </form>
                        <form method="post" action="/admin/submissions/delete" style="margin-top:6px"
                              onsubmit="return confirm('Xoá bài nộp này?')">
                            <?= Security::csrfField() ?>
                            <input type="hidden" name="id" value="<?= (int) $sub['id'] ?>">
                            <button class="btn btn-ghost btn-sm small" type="submit" style="color:var(--red)">Xoá bài nộp</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
