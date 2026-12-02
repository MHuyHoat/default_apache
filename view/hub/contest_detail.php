<?php /** @var array $contest @var bool $accepting @var string $exts */ ?>

<section class="hub-section">
    <div class="hub-wrap" style="max-width:820px">
        <a class="small muted" href="/ky-thi" style="display:inline-block;margin-bottom:14px">&larr; Tất cả kỳ thi</a>

        <div class="card" style="padding:26px">
            <div class="flex spread items-center mb-8 wrap gap-8">
                <span class="tag tag-brand"><?= e($contest['class_name'] ?: 'Mọi lớp') ?></span>
                <?php if ($accepting): ?>
                    <span class="tag tag-green"><i class="fa-solid fa-lock-open"></i> Đang nhận bài</span>
                <?php else: ?>
                    <span class="tag tag-red"><i class="fa-solid fa-lock"></i> Đã đóng</span>
                <?php endif; ?>
            </div>
            <h1 style="font-size:24px;margin:6px 0 10px"><?= e($contest['title']) ?></h1>
            <p class="muted" style="margin:0 0 18px"><?= nl2br(e($contest['description'])) ?></p>

            <div class="flex gap-24 wrap small">
                <div>
                    <div class="muted">Mở lúc</div>
                    <b><?= vn_date($contest['opens_at']) ?></b>
                </div>
                <div>
                    <div class="muted">Hạn nộp</div>
                    <b><?= vn_date($contest['due_at']) ?></b>
                </div>
                <div>
                    <div class="muted">Định dạng nhận</div>
                    <b><?= e(strtoupper(preg_replace('/,\s*/', ' ', $exts))) ?></b>
                </div>
            </div>
        </div>

        <?php if ($accepting): ?>
            <div class="card mt-24" style="padding:26px">
                <h2 style="font-size:18px;margin:0 0 4px">Nộp bài</h2>
                <p class="small muted" style="margin:0 0 20px">Bài nộp được lưu tự động, có thể nộp lại nếu còn trong hạn.</p>

                <form method="post" action="/ky-thi/<?= (int) $contest['id'] ?>/nop-bai" enctype="multipart/form-data" id="submitForm">
                    <?= Security::csrfField() ?>
                    <div class="form-row">
                        <div class="field">
                            <label for="student_name">Họ và tên <span style="color:var(--red)">*</span></label>
                            <input class="input" id="student_name" name="student_name" required
                                   placeholder="Ví dụ: Nguyễn Đan Chi" minlength="3" maxlength="90">
                        </div>
                        <div class="field">
                            <label for="class_name">Lớp</label>
                            <input class="input" id="class_name" name="class_name"
                                   value="<?= e($contest['class_name']) ?>" placeholder="Ví dụ: 8ICT">
                        </div>
                    </div>

                    <div class="field">
                        <label for="files">Tệp bài làm <span style="color:var(--red)">*</span></label>
                        <input class="input" type="file" id="files" name="files[]" multiple required
                               accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.png,.jpg,.jpeg,.gif,.webp,.txt,.zip,.rar,.7z,.py,.sb3,.sb2,.js,.html,.css,.java,.cs,.ino">
                        <div class="hint">Có thể chọn nhiều tệp. Tối đa 25MB mỗi tệp. Định dạng: <?= e($exts) ?></div>
                        <div id="fileList" class="small muted mt-8"></div>
                    </div>

                    <div class="field">
                        <label for="note">Ghi chú cho giáo viên</label>
                        <textarea class="textarea" id="note" name="note" maxlength="2000"
                                  placeholder="Ví dụ: Em nộp bài số 3, phần câu 4 em chưa làm xong."></textarea>
                    </div>

                    <button class="btn btn-primary" type="submit" id="submitBtn">
                        <i class="fa-solid fa-paper-plane"></i> Gửi bài
                    </button>
                </form>
            </div>
        <?php else: ?>
            <div class="flash flash-info mt-24">
                <b>Kỳ thi đã đóng.</b> Nếu cần nộp bổ sung, hãy liên hệ giáo viên trực tiếp.
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
document.getElementById('files')?.addEventListener('change', function () {
    var box = document.getElementById('fileList');
    if (!box) return;
    box.textContent = this.files.length
        ? 'Đã chọn ' + this.files.length + ' tệp: ' +
          Array.from(this.files).map(function (f) { return f.name; }).join(', ')
        : '';
});
document.getElementById('submitForm')?.addEventListener('submit', function () {
    var btn = document.getElementById('submitBtn');
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Đang gửi...'; }
});
</script>
