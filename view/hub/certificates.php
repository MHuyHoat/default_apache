<?php /** @var string $code @var ?array $result @var bool $searched */ ?>

<section class="hub-hero" style="padding:40px 0 32px">
    <div class="hub-wrap">
        <span class="eyebrow"><i class="fa-solid fa-certificate"></i> Chứng nhận số</span>
        <h1 style="font-size:clamp(24px,3vw,32px)">Tra cứu chứng nhận</h1>
        <p class="lead" style="margin-bottom:0">
            Nhập mã chứng nhận để kiểm tra tính xác thực. Mỗi mã là duy nhất và do giáo viên cấp.
        </p>
    </div>
</section>

<section class="hub-section tight">
    <div class="hub-wrap" style="max-width:720px">
        <div class="card" style="padding:24px">
            <form method="get" action="/chung-nhan" class="flex gap-8 wrap items-end">
                <div class="field" style="flex:1;min-width:220px;margin:0">
                    <label for="code">Mã chứng nhận</label>
                    <input class="input mono" id="code" name="code" value="<?= e($code) ?>"
                           placeholder="MHH-26-XXXXXX" autofocus>
                </div>
                <button class="btn btn-primary" type="submit">
                    <i class="fa-solid fa-magnifying-glass"></i> Tra cứu
                </button>
            </form>
        </div>

        <?php if ($searched && !$result): ?>
            <div class="flash flash-error mt-16">
                Không tìm thấy chứng nhận với mã <b><?= e($code) ?></b>.
                Vui lòng kiểm tra lại hoặc liên hệ giáo viên.
            </div>
        <?php endif; ?>

        <?php if ($result): ?>
            <div class="cert-card mt-24">
                <div class="cert-seal"><i class="fa-solid fa-award"></i></div>
                <div class="cert-body">
                    <div class="small muted" style="letter-spacing:.1em;text-transform:uppercase">Chứng nhận hợp lệ</div>
                    <h2><?= e($result['title']) ?></h2>
                    <p class="cert-name"><?= e($result['student_name']) ?></p>
                    <div class="cert-meta">
                        <?php if ($result['issuer']): ?>
                            <div><span class="muted">Đơn vị cấp</span><b><?= e($result['issuer']) ?></b></div>
                        <?php endif; ?>
                        <div><span class="muted">Ngày cấp</span><b><?= vn_date($result['issued_on'], 'd/m/Y') ?></b></div>
                        <?php if ($result['score']): ?>
                            <div><span class="muted">Kết quả</span><b><?= e($result['score']) ?></b></div>
                        <?php endif; ?>
                        <div><span class="muted">Mã</span><b class="mono"><?= e($result['code']) ?></b></div>
                    </div>
                    <?php if ($result['note']): ?>
                        <p class="small muted mt-16 mb-0"><?= e($result['note']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <p class="small muted mt-24" style="text-align:center">
            Cần cấp chứng nhận? Giáo viên tạo tại <a href="/admin/certificates">trang quản trị</a>.
        </p>
    </div>
</section>
