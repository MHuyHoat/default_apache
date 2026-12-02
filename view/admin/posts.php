<?php /** @var array $items @var ?array $edit */ ?>
<?php $isEdit = $edit !== null; ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <h1 style="font-size:22px;margin:0">Bài viết</h1>
    <a class="btn btn-ghost btn-sm" href="/admin/posts"><i class="fa-solid fa-plus"></i> Viết mới</a>
</div>

<div class="grid" style="grid-template-columns:1fr 480px;align-items:start">
    <div class="table-wrap">
        <table class="hub-table">
            <thead><tr><th>Tiêu đề</th><th>Nhãn</th><th>Ngày</th><th></th></tr></thead>
            <tbody>
                <?php if (!$items): ?>
                    <tr><td colspan="4" class="muted">Chưa có bài viết nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <b><?= e($item['title']) ?></b>
                            <div class="small muted mono">/blog/<?= e($item['slug']) ?></div>
                        </td>
                        <td>
                            <span class="tag"><?= e($item['tag'] ?: '—') ?></span>
                            <?php if ((int) $item['is_public'] !== 1): ?>
                                <span class="tag tag-amber">Nháp</span>
                            <?php endif; ?>
                        </td>
                        <td class="small nowrap"><?= vn_date($item['created_at'], 'd/m/Y') ?></td>
                        <td class="text-right nowrap">
                            <a class="btn btn-ghost btn-sm" href="/blog/<?= e($item['slug']) ?>" target="_blank">Xem</a>
                            <a class="btn btn-ghost btn-sm" href="/admin/posts?edit=<?= (int) $item['id'] ?>">Sửa</a>
                            <form method="post" action="/admin/posts/delete" style="display:inline"
                                  onsubmit="return confirm('Xoá bài viết này?')">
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
        <h2 style="font-size:15px;margin:0 0 16px"><?= $isEdit ? 'Sửa bài viết' : 'Viết bài mới' ?></h2>
        <form method="post" action="/admin/posts/save">
            <?= Security::csrfField() ?>
            <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

            <div class="field">
                <label>Tiêu đề <span style="color:var(--red)">*</span></label>
                <input class="input" name="title" required value="<?= e($edit['title'] ?? '') ?>">
            </div>
            <div class="form-row">
                <div class="field">
                    <label>Nhãn</label>
                    <input class="input" name="tag" placeholder="Dạy học, Kỹ thuật..." value="<?= e($edit['tag'] ?? '') ?>">
                </div>
                <div class="field">
                    <label>Hiển thị</label>
                    <select class="select" name="is_public">
                        <option value="1" <?= (int) ($edit['is_public'] ?? 1) === 1 ? 'selected' : '' ?>>Công khai</option>
                        <option value="0" <?= (int) ($edit['is_public'] ?? 1) === 0 ? 'selected' : '' ?>>Nháp</option>
                    </select>
                </div>
            </div>
            <div class="field">
                <label>Mô tả ngắn</label>
                <textarea class="textarea" name="excerpt" style="min-height:70px"><?= e($edit['excerpt'] ?? '') ?></textarea>
            </div>
            <div class="field">
                <label>Nội dung bài viết</label>
                <textarea class="textarea code" name="content" id="post-content" rows="14"><?= e($edit['content'] ?? '') ?></textarea>
                <div class="hint">
                    Soạn như Word: in đậm, nghiêng, tiêu đề, danh sách, chèn ảnh, bảng, chèn code.
                    Bài viết lưu dạng HTML và hiển thị nguyên vẹn khi học sinh đọc.
                </div>
            </div>
            <button class="btn btn-primary full" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Đăng bài' ?></button>
        </form>
    </div>
</div>

<?php if (!$isEdit || true): ?>
<script src="<?= asset('/assets/js/vendor/tinymce/js/tinymce/tinymce.min.js') ?>"></script>
<script>
(function () {
    if (typeof tinymce === 'undefined') {
        return;
    }
    tinymce.init({
        selector: '#post-content',
        language: 'vi',
        height: 520,
        menubar: 'edit insert view format table tools',
        plugins: 'advlist anchor autolink charmap code codesample fullscreen help image lists link ' +
                 'media preview searchreplace table visualblocks visualchars wordcount',
        toolbar: 'undo redo | blocks | bold italic underline strikethrough forecolor | ' +
                 'alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | ' +
                 'link image media table codesample | blockquote hr | removeformat code fullscreen preview',
        branding: false,
        promotion: false,
        convert_urls: false,
        relative_urls: false,
        valid_elems: undefined,
        // Giữ class/id để highlight code (prism/hljs) hoạt động ở trang hiển thị
        extended_valid_elements: 'pre[class|id],code[class|id],img[src|alt|title|width|height|class|loading]',
        image_advtab: true,
        image_title: true,
        automatic_uploads: true,
        file_picker_types: 'image',
        images_upload_handler: function (blobInfo, progress) {
            return new Promise(function (resolve, reject) {
                var form = new FormData();
                form.append('file', blobInfo.blob(), blobInfo.filename());
                form.append('_csrf', <?= json_encode(Security::csrfToken()) ?>);

                fetch('/api/media/upload', {
                    method: 'POST',
                    body: form,
                    credentials: 'same-origin'
                }).then(function (res) {
                    return res.json().then(function (data) {
                        if (!res.ok || data.error) {
                            reject(data.error || 'Tải ảnh thất bại (HTTP ' + res.status + ')');
                            return;
                        }
                        resolve(data.location);
                    });
                }).catch(function () {
                    reject('Không kết nối được máy chủ khi tải ảnh.');
                });
            });
        },
        // Nút "xem trước" hiển thị đúng như trang đọc bài
        content_style: 'body{font-family:Inter,system-ui,sans-serif;font-size:15px;line-height:1.75;' +
                       'max-width:820px;margin:16px auto;padding:0 12px;color:#101828}' +
                       'pre{background:#0f172a;color:#e2e8f0;padding:14px 18px;border-radius:10px;' +
                       'overflow:auto;font-family:ui-monospace,SFMono-Regular,monospace;font-size:13.5px}' +
                       'code{background:#f1f5f9;padding:2px 6px;border-radius:4px;font-size:13.5px}' +
                       'pre code{background:none;padding:0;color:inherit}' +
                       'img{max-width:100%;height:auto;border-radius:8px}' +
                       'blockquote{border-left:4px solid #6366f1;margin:0;padding-left:16px;color:#475569}'
    });
})();
</script>
<?php endif; ?>
