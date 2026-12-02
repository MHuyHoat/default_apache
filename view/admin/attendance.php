<?php /** @var array $classes @var int $classId @var string $date @var array $rows @var array $summary @var array $statuses */ ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Điểm danh</h1>
        <p class="muted small mb-0">Điểm danh theo lớp và buổi học, tổng hợp tỉ lệ có mặt.</p>
    </div>
</div>

<div class="card mb-24">
    <form method="get" action="/admin/attendance" class="flex gap-8 wrap items-end">
        <div class="field" style="margin:0">
            <label>Lớp</label>
            <select class="select" name="class" style="width:auto;min-width:180px" onchange="this.form.submit()">
                <option value="0">— Chọn lớp —</option>
                <?php foreach ($classes as $class): ?>
                    <option value="<?= (int) $class['id'] ?>" <?= $classId === (int) $class['id'] ? 'selected' : '' ?>>
                        <?= e($class['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field" style="margin:0">
            <label>Ngày</label>
            <input class="input" type="date" name="date" value="<?= e($date) ?>" style="width:auto"
                   onchange="this.form.submit()">
        </div>
        <button class="btn btn-ghost btn-sm" type="submit">Xem</button>
    </form>
</div>

<?php if ($classId > 0): ?>
    <div class="card mb-24">
        <h2 style="font-size:15px;margin:0 0 4px">
            Điểm danh ngày <?= date('d/m/Y', strtotime($date)) ?>
        </h2>
        <p class="small muted mb-16">Nhập tên học sinh và chọn trạng thái. Lưu sẽ ghi đè buổi này nếu đã điểm danh trước đó.</p>

        <form method="post" action="/admin/attendance/save">
            <?= Security::csrfField() ?>
            <input type="hidden" name="class_id" value="<?= (int) $classId ?>">
            <input type="hidden" name="session_date" value="<?= e($date) ?>">

            <div id="studentRows">
                <?php
                $list = $rows ?: array_fill(0, 5, ['student_name' => '', 'status' => 'present', 'note' => '']);
                foreach ($list as $row):
                ?>
                    <div class="flex gap-8 items-center mb-8 student-row">
                        <input class="input" name="student_name[]" placeholder="Họ và tên học sinh"
                               value="<?= e($row['student_name']) ?>">
                        <select class="select" name="status[]" style="width:140px">
                            <?php foreach ($statuses as $key => [$label, $tone]): ?>
                                <option value="<?= $key ?>" <?= ($row['status'] ?? 'present') === $key ? 'selected' : '' ?>>
                                    <?= $label ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input class="input" name="note[]" placeholder="Ghi chú" style="width:180px"
                               value="<?= e($row['note'] ?? '') ?>">
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="flex gap-8 mt-16">
                <button class="btn btn-ghost btn-sm" type="button" id="addRow">
                    <i class="fa-solid fa-plus"></i> Thêm học sinh
                </button>
                <button class="btn btn-primary" type="submit">
                    <i class="fa-solid fa-floppy-disk"></i> Lưu điểm danh
                </button>
            </div>
        </form>
    </div>
<?php endif; ?>

<?php if ($summary): ?>
    <div class="card">
        <h2 style="font-size:15px;margin:0 0 14px">Tổng hợp theo lớp</h2>
        <div class="table-wrap">
            <table class="hub-table">
                <thead>
                    <tr><th>Lớp</th><th>Buổi</th><th>Học sinh</th><th>Có mặt</th><th>Vắng</th><th>Muộn</th><th>Có phép</th><th>Tỉ lệ</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($summary as $row): ?>
                        <?php
                        $total = (int) $row['present'] + (int) $row['absent'] + (int) $row['late'] + (int) $row['excused'];
                        $rate = $total > 0 ? round(((int) $row['present'] + (int) $row['late']) / $total * 100) : 0;
                        ?>
                        <tr>
                            <td><b><?= e($row['class_name'] ?: '—') ?></b></td>
                            <td><?= (int) $row['sessions'] ?></td>
                            <td><?= (int) $row['students'] ?></td>
                            <td class="text-right" style="color:var(--green)"><?= (int) $row['present'] ?></td>
                            <td class="text-right" style="color:var(--red)"><?= (int) $row['absent'] ?></td>
                            <td class="text-right"><?= (int) $row['late'] ?></td>
                            <td class="text-right"><?= (int) $row['excused'] ?></td>
                            <td>
                                <span class="tag <?= $rate >= 90 ? 'tag-green' : ($rate >= 75 ? 'tag-amber' : 'tag-red') ?>">
                                    <?= $rate ?>%
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<script>
document.getElementById('addRow')?.addEventListener('click', function () {
    var box = document.getElementById('studentRows');
    var first = box.querySelector('.student-row');
    if (!first) return;
    var clone = first.cloneNode(true);
    clone.querySelectorAll('input').forEach(function (i) { i.value = ''; });
    clone.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
    box.appendChild(clone);
});
</script>
