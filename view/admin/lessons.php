<?php /** @var array $items @var ?array $edit */ ?>
<?php
$isEdit = $edit !== null;
$levels = ['tieu-hoc' => 'Tiểu học', 'thcs' => 'THCS', 'thpt' => 'THPT', 'khac' => 'Khác'];
$attached = $isEdit ? (new LessonRepository())->filesOf((int) $edit['id']) : [];
?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Tài liệu buổi học</h1>
        <p class="muted small mb-0">Mỗi buổi học đính kèm nhiều tài liệu — Word/PowerPoint tự chuyển sang PDF để xem online.</p>
    </div>
    <a class="btn btn-ghost btn-sm" href="/admin/lessons"><i class="fa-solid fa-plus"></i> Buổi học mới</a>
</div>

<div class="grid" style="grid-template-columns:1fr 460px;align-items:start">
    <div class="table-wrap">
        <table class="hub-table">
            <thead><tr><th>Buổi</th><th>Tiêu đề</th><th>Tài liệu</th><th>Trạng thái</th><th></th></tr></thead>
            <tbody>
                <?php if (!$items): ?>
                    <tr><td colspan="5" class="muted">Chưa có buổi học nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <?php $files = (new LessonRepository())->filesOf((int) $item['id']); ?>
                    <tr>
                        <td class="nowrap">
                            <?php if ((int) $item['session_no'] > 0): ?>
                                <b>Buổi <?= (int) $item['session_no'] ?></b>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <b><?= e($item['title']) ?></b>
                            <div class="small muted">
                                <?= e($levels[$item['level']] ?? $item['level']) ?>
                                <?php if ($item['class_name']): ?> · <?= e($item['class_name']) ?><?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?php if ($files): ?>
                                <span class="tag tag-brand"><?= count($files) ?> tệp</span>
                            <?php else: ?>
                                <span class="muted small">Chưa có</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ((int) $item['is_public'] === 1): ?>
                                <span class="tag tag-green">Công khai</span>
                            <?php else: ?>
                                <span class="tag">Ẩn</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right nowrap">
                            <a class="btn btn-ghost btn-sm" href="/bai-giang" target="_blank">Xem</a>
                            <a class="btn btn-ghost btn-sm" href="/admin/lessons?edit=<?= (int) $item['id'] ?>">Sửa</a>
                            <form method="post" action="/admin/lessons/delete" style="display:inline"
                                  onsubmit="return confirm('Xoá buổi học này cùng toàn bộ tài liệu?')">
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

    <div>
        <div class="card">
            <h2 style="font-size:15px;margin:0 0 16px"><?= $isEdit ? 'Sửa buổi học' : 'Tạo buổi học' ?></h2>
            <form method="post" action="/admin/lessons/save" enctype="multipart/form-data">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

                <div class="field">
                    <label>Tiêu đề buổi học <span style="color:var(--red)">*</span></label>
                    <input class="input" name="title" required maxlength="160"
                           placeholder="Buổi 3: Hàm và đệ quy" value="<?= e($edit['title'] ?? '') ?>">
                </div>

                <div class="form-row">
                    <div class="field">
                        <label>Buổi số</label>
                        <input class="input" type="number" name="session_no" min="0"
                               value="<?= (int) ($edit['session_no'] ?? 0) ?>">
                    </div>
                    <div class="field">
                        <label>Lớp / đội tuyển</label>
                        <input class="input" name="class_name" placeholder="8ICT" value="<?= e($edit['class_name'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="field">
                        <label>Khối</label>
                        <select class="select" name="level">
                            <?php foreach ($levels as $k => $v): ?>
                                <option value="<?= $k ?>" <?= ($edit['level'] ?? 'thcs') === $k ? 'selected' : '' ?>><?= $v ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Hiển thị</label>
                        <select class="select" name="is_public">
                            <option value="1" <?= (int) ($edit['is_public'] ?? 1) === 1 ? 'selected' : '' ?>>Công khai</option>
                            <option value="0" <?= (int) ($edit['is_public'] ?? 1) === 0 ? 'selected' : '' ?>>Ẩn</option>
                        </select>
                    </div>
                </div>

                <div class="field">
                    <label>Nội dung tóm tắt</label>
                    <textarea class="textarea" name="summary" style="min-height:70px"
                              placeholder="Mục tiêu buổi học, kiến thức trọng tâm..."><?= e($edit['summary'] ?? '') ?></textarea>
                </div>

                <div class="field">
                    <label>Tài liệu đính kèm</label>
                    <input class="input" type="file" name="files[]" multiple
                           accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.png,.jpg,.jpeg,.gif,.webp,.txt,.zip">
                    <div class="hint">
                        Chọn nhiều tệp. PDF/ảnh xem online ngay; Word/PowerPoint/Excel tự chuyển sang PDF.
                        Tối đa 40MB/tệp.
                    </div>
                </div>

                <div class="field">
                    <label>Hoặc liên kết ngoài</label>
                    <input class="input" name="external_url" placeholder="https://..."
                           value="<?= e($edit['external_url'] ?? '') ?>">
                </div>

                <input type="hidden" name="sort_order" value="<?= (int) ($edit['sort_order'] ?? 0) ?>">
                <button class="btn btn-primary full" type="submit">
                    <?= $isEdit ? 'Lưu thay đổi' : 'Tạo buổi học' ?>
                </button>
            </form>
        </div>

        <?php if ($isEdit && $attached): ?>
            <div class="card mt-16">
                <h2 style="font-size:15px;margin:0 0 12px">Tài liệu của buổi này</h2>
                <div style="display:grid;gap:8px">
                    <?php foreach ($attached as $file): ?>
                        <div class="flex gap-8 items-center">
                            <div class="lesson-file" style="flex:1;margin:0">
                                <span class="ft <?= e($file['file_type']) ?>"><?= e($file['file_type']) ?></span>
                                <span class="nm"><?= e($file['title']) ?></span>
                                <span class="acts">
                                    <?php if ($file['view_path']): ?>
                                        <a href="/bai-giang/<?= (int) $file['id'] ?>/xem" target="_blank" title="Xem online">
                                            <i class="fa-regular fa-eye"></i>
                                        </a>
                                    <?php endif; ?>
                                    <a href="/bai-giang/<?= (int) $file['id'] ?>/tai" title="Tải về">
                                        <i class="fa-solid fa-download"></i>
                                    </a>
                                </span>
                            </div>
                            <form method="post" action="/admin/lessons/file/delete"
                                  onsubmit="return confirm('Xoá tài liệu này?')">
                                <?= Security::csrfField() ?>
                                <input type="hidden" name="id" value="<?= (int) $file['id'] ?>">
                                <button class="btn btn-ghost btn-sm" type="submit" style="color:var(--red)">
                                    <i class="fa-regular fa-trash-can"></i>
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
