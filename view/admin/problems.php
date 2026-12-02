<?php /** @var array $items @var ?array $edit @var array $testcases */ ?>
<?php $isEdit = $edit !== null; ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Bài tập chấm code</h1>
        <p class="muted small mb-0">Test case nhập theo định dạng: input, dòng <code>---</code>, output, dòng <code>====</code> để ngăn cách các test.</p>
    </div>
    <a class="btn btn-ghost btn-sm" href="/admin/problems"><i class="fa-solid fa-plus"></i> Bài mới</a>
</div>

<div class="grid" style="grid-template-columns:1fr 480px;align-items:start">
    <div class="table-wrap">
        <table class="hub-table">
            <thead>
                <tr><th>Mã</th><th>Tên bài</th><th>Độ khó</th><th>Test</th><th></th></tr>
            </thead>
            <tbody>
                <?php if (!$items): ?>
                    <tr><td colspan="5" class="muted">Chưa có bài tập nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <?php $tests = (int) Database::scalar('SELECT COUNT(*) FROM testcases WHERE problem_id = ?', [$item['id']], 0); ?>
                    <tr>
                        <td class="mono small"><?= e($item['code']) ?></td>
                        <td>
                            <b><?= e($item['title']) ?></b>
                            <?php if ((int) $item['is_public'] !== 1): ?><div class="small muted">Đang ẩn</div><?php endif; ?>
                        </td>
                        <td><span class="tag"><?= e($item['difficulty']) ?></span></td>
                        <td><?= $tests ?></td>
                        <td class="text-right nowrap">
                            <a class="btn btn-ghost btn-sm" href="/judge/<?= e($item['code']) ?>" target="_blank">Xem</a>
                            <a class="btn btn-ghost btn-sm" href="/admin/problems?edit=<?= (int) $item['id'] ?>">Sửa</a>
                            <form method="post" action="/admin/problems/delete" style="display:inline"
                                  onsubmit="return confirm('Xoá bài tập này?')">
                                <?= Security::csrfField() ?>
                                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                <button class="btn btn-danger btn-sm" type="submit">Xoá</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2 style="font-size:15px;margin:0 0 16px"><?= $isEdit ? 'Sửa bài tập' : 'Tạo bài tập' ?></h2>
        <form method="post" action="/admin/problems/save">
            <?= Security::csrfField() ?>
            <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

            <div class="form-row">
                <div class="field">
                    <label>Mã bài <span style="color:var(--red)">*</span></label>
                    <input class="input mono" name="code" required placeholder="TONG2SO" value="<?= e($edit['code'] ?? '') ?>">
                </div>
                <div class="field">
                    <label>Độ khó</label>
                    <select class="select" name="difficulty">
                        <?php foreach (['easy' => 'Dễ', 'medium' => 'Trung bình', 'hard' => 'Khó'] as $k => $v): ?>
                            <option value="<?= $k ?>" <?= ($edit['difficulty'] ?? 'easy') === $k ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="field">
                <label>Tên bài <span style="color:var(--red)">*</span></label>
                <input class="input" name="title" required value="<?= e($edit['title'] ?? '') ?>">
            </div>
            <div class="field">
                <label>Đề bài</label>
                <textarea class="textarea" name="statement" style="min-height:90px"><?= e($edit['statement'] ?? '') ?></textarea>
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Dữ liệu vào</label>
                    <input class="input" name="input_spec" value="<?= e($edit['input_spec'] ?? '') ?>">
                </div>
                <div class="field">
                    <label>Kết quả ra</label>
                    <input class="input" name="output_spec" value="<?= e($edit['output_spec'] ?? '') ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Giới hạn thời gian (giây)</label>
                    <input class="input" type="number" step="0.5" min="1" max="10" name="time_limit"
                           value="<?= e((string) ($edit['time_limit'] ?? 2)) ?>">
                </div>
                <div class="field">
                    <label>Chủ đề</label>
                    <input class="input" name="topic" value="<?= e($edit['topic'] ?? '') ?>">
                </div>
            </div>
            <div class="field">
                <label>Bộ test case</label>
                <textarea class="textarea code" name="testcases" rows="10" placeholder="1 2&#10;---&#10;3&#10;====&#10;10 20&#10;---&#10;30"><?php
                    $blocks = [];
                    foreach ($testcases as $tc) {
                        $blocks[] = rtrim((string) $tc['input']) . "\n---\n" . rtrim((string) $tc['expected']);
                    }
                    echo e(implode("\n====\n", $blocks));
                ?></textarea>
                <div class="hint">
                    Mỗi test: <code>input</code> → dòng <code>---</code> → <code>output mong đợi</code>.
                    Nhiều test ngăn bằng dòng <code>====</code>. Test đầu tiên được hiển thị làm ví dụ.
                </div>
            </div>
            <div class="field">
                <label>Hiển thị</label>
                <select class="select" name="is_public">
                    <option value="1" <?= (int) ($edit['is_public'] ?? 1) === 1 ? 'selected' : '' ?>>Công khai</option>
                    <option value="0" <?= (int) ($edit['is_public'] ?? 1) === 0 ? 'selected' : '' ?>>Ẩn</option>
                </select>
            </div>
            <button class="btn btn-primary full" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Tạo bài tập' ?></button>
        </form>
    </div>
</div>
