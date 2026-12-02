<?php /** @var array $contests @var array $settings */ ?>

<div class="flex spread items-center mb-24 wrap gap-12">
    <div>
        <h1 style="font-size:22px;margin:0 0 4px">Trang chủ</h1>
        <p class="muted small mb-0">Chọn nội dung hiển thị trên trang chủ và ghim kỳ thi nổi bật.</p>
    </div>
    <a class="btn btn-ghost btn-sm" href="/" target="_blank">
        <i class="fa-solid fa-arrow-up-right-from-square"></i> Xem trang chủ
    </a>
</div>

<form method="post" action="/admin/homepage/save">
    <?= Security::csrfField() ?>

    <div class="grid" style="grid-template-columns:1fr 1fr">
        <div class="card">
            <h2 style="font-size:15px;margin:0 0 16px">Nội dung đầu trang</h2>

            <div class="field">
                <label>Tiêu đề lớn</label>
                <input class="input" name="hero_title" value="<?= e($settings['hero_title']) ?>"
                       placeholder="Dạy lập trình bằng sản phẩm thật">
            </div>
            <div class="field">
                <label>Mô tả</label>
                <textarea class="textarea" name="hero_subtitle" style="min-height:90px"><?= e($settings['hero_subtitle']) ?></textarea>
            </div>
            <div class="field">
                <label>Thông báo trên cùng (nếu có)</label>
                <input class="input" name="banner_note" value="<?= e($settings['banner_note']) ?>"
                       placeholder="VD: Nộp bài thi HSG trước 20/12">
                <div class="hint">Hiển thị dải thông báo ngay dưới tiêu đề. Để trống nếu không cần.</div>
            </div>
        </div>

        <div class="card">
            <h2 style="font-size:15px;margin:0 0 16px">Khối nội dung</h2>

            <div class="field">
                <label>Kỳ thi nổi bật (ghim lên đầu)</label>
                <select class="select" name="featured_exam">
                    <option value="0">— Không ghim (hiện tất cả kỳ thi mở) —</option>
                    <?php foreach ($contests as $contest): ?>
                        <option value="<?= (int) $contest['id'] ?>"
                            <?= (int) $settings['featured_exam'] === (int) $contest['id'] ? 'selected' : '' ?>>
                            <?= e($contest['title']) ?>
                            <?= $contest['class_name'] ? ' — ' . e($contest['class_name']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="hint">
                    Kỳ thi được ghim sẽ nổi bật trên trang chủ, phù hợp khi tổ chức thi HSG hoặc thi tuyển chọn.
                </div>
            </div>

            <div class="field">
                <label>Hiện các khối</label>
                <?php
                $toggles = [
                    'show_contests' => ['Kỳ thi đang mở', 'Danh sách kỳ thi học sinh có thể nộp bài'],
                    'show_lessons'  => ['Tài liệu buổi học', 'Slide, phiếu bài tập theo buổi'],
                    'show_dmoj'     => ['Bài luyện code tiêu biểu', 'Các bài DMOJ được đánh dấu tiêu biểu'],
                ];
                foreach ($toggles as $key => [$label, $desc]):
                ?>
                    <label class="flex gap-8 items-center mb-8" style="cursor:pointer">
                        <input type="checkbox" name="<?= $key ?>" value="1"
                               <?= $settings[$key] === '1' ? 'checked' : '' ?>>
                        <span>
                            <b style="font-size:13.5px"><?= e($label) ?></b>
                            <span class="small muted" style="display:block"><?= e($desc) ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <button class="btn btn-primary mt-24" type="submit">
        <i class="fa-solid fa-floppy-disk"></i> Lưu cấu hình
    </button>
</form>

<div class="card mt-24">
    <h2 style="font-size:15px;margin:0 0 12px">Gợi ý khi tổ chức kỳ thi</h2>
    <div class="prose small">
        <ol>
            <li>Tạo kỳ thi ở <a href="/admin/contests">Kỳ thi</a> (đặt hạn nộp, lớp).</li>
            <li>Ghim kỳ thi đó vào ô <b>Kỳ thi nổi bật</b> ở trên → học sinh thấy ngay đầu trang chủ.</li>
            <li>Đặt <b>Thông báo trên cùng</b>: "Nộp bài trước HH:MM ngày DD/MM".</li>
            <li>Khi hết hạn, bỏ ghim để trang chủ trở lại bình thường.</li>
        </ol>
    </div>
</div>
