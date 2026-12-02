<?php /** @var array $grid @var array $weekdays @var array $classes @var ?array $edit */ ?>
<?php $isEdit = $edit !== null; ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Thời khoá biểu</h1>
        <p class="muted small mb-0">Xếp tiết học theo tuần. Học sinh xem tại <a href="/thoi-khoa-bieu" target="_blank">/thoi-khoa-bieu</a>.</p>
    </div>
    <a class="btn btn-ghost btn-sm" href="/admin/timetable"><i class="fa-solid fa-plus"></i> Thêm tiết</a>
</div>

<div class="grid" style="grid-template-columns:1fr 360px;align-items:start">
    <div>
        <?php if (!$classes): ?>
            <div class="card empty">
                <i class="fa-solid fa-chalkboard"></i>
                <p>Chưa có lớp nào. <a href="/admin/classes">Tạo lớp trước</a> rồi xếp thời khoá biểu.</p>
            </div>
        <?php else: ?>
            <div class="tt-grid" style="grid-template-columns:repeat(4,minmax(0,1fr))">
                <?php foreach ($weekdays as $dayNumber => $dayLabel): ?>
                    <div class="tt-day">
                        <div class="tt-day-head"><?= e($dayLabel) ?></div>
                        <?php if (empty($grid[$dayNumber])): ?>
                            <div class="tt-empty">Trống</div>
                        <?php else: ?>
                            <?php foreach ($grid[$dayNumber] as $slot): ?>
                                <div class="tt-slot">
                                    <div class="flex spread items-center">
                                        <span class="tt-time">
                                            <?= e(substr($slot['start_time'], 0, 5)) ?>–<?= e(substr($slot['end_time'], 0, 5)) ?>
                                        </span>
                                        <span class="flex gap-8">
                                            <a class="small" href="/admin/timetable?edit=<?= (int) $slot['id'] ?>">Sửa</a>
                                            <form method="post" action="/admin/timetable/delete" style="display:inline"
                                                  onsubmit="return confirm('Xoá tiết này?')">
                                                <?= Security::csrfField() ?>
                                                <input type="hidden" name="id" value="<?= (int) $slot['id'] ?>">
                                                <button class="small" style="background:none;border:0;color:var(--red);cursor:pointer;padding:0">Xoá</button>
                                            </form>
                                        </span>
                                    </div>
                                    <div class="tt-class"><?= e($slot['class_name'] ?: '—') ?></div>
                                    <?php if ($slot['topic']): ?><div class="tt-topic"><?= e($slot['topic']) ?></div><?php endif; ?>
                                    <?php if ($slot['room']): ?><div class="tt-room"><?= e($slot['room']) ?></div><?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2 style="font-size:15px;margin:0 0 16px"><?= $isEdit ? 'Sửa tiết học' : 'Thêm tiết học' ?></h2>
        <form method="post" action="/admin/timetable/save">
            <?= Security::csrfField() ?>
            <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

            <div class="field">
                <label>Lớp</label>
                <select class="select" name="class_id" required>
                    <option value="">— Chọn lớp —</option>
                    <?php foreach ($classes as $class): ?>
                        <option value="<?= (int) $class['id'] ?>"
                            <?= (int) ($edit['class_id'] ?? 0) === (int) $class['id'] ? 'selected' : '' ?>>
                            <?= e($class['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Thứ</label>
                <select class="select" name="weekday">
                    <?php foreach ($weekdays as $num => $label): ?>
                        <option value="<?= $num ?>" <?= (int) ($edit['weekday'] ?? 2) === $num ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Bắt đầu</label>
                    <input class="input" type="time" name="start_time" required
                           value="<?= e(substr($edit['start_time'] ?? '08:00', 0, 5)) ?>">
                </div>
                <div class="field">
                    <label>Kết thúc</label>
                    <input class="input" type="time" name="end_time" required
                           value="<?= e(substr($edit['end_time'] ?? '09:30', 0, 8)) ?>">
                </div>
            </div>
            <div class="field">
                <label>Phòng</label>
                <input class="input" name="room" value="<?= e($edit['room'] ?? '') ?>">
            </div>
            <div class="field">
                <label>Nội dung buổi học</label>
                <input class="input" name="topic" placeholder="Đệ quy - tháp Hà Nội"
                       value="<?= e($edit['topic'] ?? '') ?>">
            </div>
            <button class="btn btn-primary full" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Thêm tiết' ?></button>
        </form>
    </div>
</div>
