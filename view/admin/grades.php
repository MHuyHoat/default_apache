<?php /** @var array $items @var array $classes @var string $class @var array $kinds */ ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Quản lý điểm</h1>
        <p class="muted small mb-0">Tạo bài kiểm tra, nhập điểm tay hoặc import từ Excel với tự động nhận diện học sinh.</p>
    </div>
    <div class="flex gap-8 wrap">
        <a class="btn btn-ghost btn-sm" href="/admin/grades/report<?= $class ? '?class=' . urlencode($class) : '' ?>">
            <i class="fa-solid fa-table"></i> Bảng điểm tổng hợp
        </a>
    </div>
</div>

<div class="flex gap-8 wrap mb-24">
    <a class="btn btn-sm <?= $class === '' ? 'btn-primary' : 'btn-ghost' ?>" href="/admin/grades">Tất cả lớp</a>
    <?php foreach ($classes as $name): ?>
        <a class="btn btn-sm <?= $class === $name ? 'btn-primary' : 'btn-ghost' ?>"
           href="/admin/grades?class=<?= urlencode($name) ?>"><?= e($name) ?></a>
    <?php endforeach; ?>
</div>

<div class="grid" style="grid-template-columns:1fr 380px;align-items:start">
    <div class="table-wrap">
        <table class="hub-table">
            <thead>
                <tr><th>Bài kiểm tra</th><th>Lớp</th><th>Loại</th><th>Ngày</th><th>Đã chấm</th><th>TB</th><th></th></tr>
            </thead>
            <tbody>
                <?php if (!$items): ?>
                    <tr><td colspan="7" class="muted">Chưa có bài kiểm tra nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <a href="/admin/grades/<?= (int) $item['id'] ?>"><b><?= e($item['title']) ?></b></a>
                            <div class="small muted">Hệ số <?= e((string) $item['weight']) ?> · thang <?= e((string) $item['max_score']) ?></div>
                        </td>
                        <td><span class="tag"><?= e($item['class_name']) ?></span></td>
                        <td class="small"><?= e($kinds[$item['kind']] ?? $item['kind']) ?></td>
                        <td class="small nowrap"><?= $item['exam_date'] ? vn_date($item['exam_date'], 'd/m/Y') : '—' ?></td>
                        <td>
                            <span class="tag <?= (int) $item['scored'] > 0 ? 'tag-green' : 'tag-amber' ?>">
                                <?= (int) $item['scored'] ?> / <?= (int) $item['graded'] ?>
                            </span>
                        </td>
                        <td class="small"><?= $item['avg_score'] !== null ? e((string) $item['avg_score']) : '—' ?></td>
                        <td class="text-right nowrap">
                            <a class="btn btn-primary btn-sm" href="/admin/grades/<?= (int) $item['id'] ?>">Nhập điểm</a>
                            <form method="post" action="/admin/grades/delete" style="display:inline"
                                  onsubmit="return confirm('Xoá bài kiểm tra này cùng toàn bộ điểm?')">
                                <?= Security::csrfField() ?>
                                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                <button class="btn btn-ghost btn-sm" type="submit" style="color:var(--red)">
                                    <i class="fa-regular fa-trash-can"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2 style="font-size:15px;margin:0 0 16px">Tạo bài kiểm tra</h2>
        <form method="post" action="/admin/grades/create">
            <?= Security::csrfField() ?>
            <div class="field">
                <label>Tên bài <span style="color:var(--red)">*</span></label>
                <input class="input" name="title" required placeholder="Kiểm tra 15 phút - Vòng lặp">
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Lớp <span style="color:var(--red)">*</span></label>
                    <input class="input" name="class_name" required placeholder="8ICT" list="gradeClassList">
                </div>
                <div class="field">
                    <label>Loại</label>
                    <select class="select" name="kind">
                        <?php foreach ($kinds as $key => $label): ?>
                            <option value="<?= $key ?>"><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Hệ số</label>
                    <input class="input" type="number" step="0.1" min="0.1" max="10" name="weight" value="1">
                </div>
                <div class="field">
                    <label>Thang điểm</label>
                    <input class="input" type="number" step="0.5" min="1" max="100" name="max_score" value="10">
                </div>
            </div>
            <div class="field">
                <label>Ngày kiểm tra</label>
                <input class="input" type="date" name="exam_date" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="field">
                <label>Ghi chú</label>
                <textarea class="textarea" name="note" style="min-height:60px"></textarea>
            </div>
            <button class="btn btn-primary full" type="submit">
                <i class="fa-solid fa-plus"></i> Tạo bài kiểm tra
            </button>
        </form>
    </div>
</div>

<datalist id="gradeClassList">
    <?php foreach ($classes as $name): ?><option value="<?= e($name) ?>"><?php endforeach; ?>
</datalist>
