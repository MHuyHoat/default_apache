<?php /** Trang CV: bản in được + tải PDF/Word */ ?>
<style>
.cv-doc { background:#fff; border:1px solid var(--line); border-radius:var(--radius); padding:44px 48px; box-shadow: var(--shadow-sm); }
.cv-doc h1 { margin:0 0 2px; font-size:28px; letter-spacing:-.02em; }
.cv-doc .role { color:var(--brand-dark); font-weight:600; font-size:15px; margin-bottom:6px; }
.cv-doc .contact { color:var(--ink-muted); font-size:13.5px; margin-bottom:22px; }
.cv-doc h2 { font-size:13px; text-transform:uppercase; letter-spacing:.08em; color:var(--brand-dark);
             border-bottom:2px solid var(--brand-soft); padding-bottom:7px; margin:26px 0 12px; }
.cv-doc h3 { font-size:15px; margin:0 0 2px; }
.cv-doc .cv-head { display:flex; justify-content:space-between; gap:16px; align-items:flex-start; }
.cv-doc .when { color:var(--ink-muted); font-size:12.5px; white-space:nowrap; font-weight:600; }
.cv-doc ul { margin:6px 0 12px; padding-left:20px; font-size:13.8px; }
.cv-doc li { margin-bottom:4px; }
.cv-doc .job { margin-bottom:16px; }
.cv-doc .kv { font-size:13.8px; margin-bottom:7px; }
.cv-doc .kv b { display:inline-block; min-width:190px; }
@media print {
    .hub-header, .hub-footer, .cv-actions { display:none !important; }
    body.hub { background:#fff; }
    .cv-doc { border:0; box-shadow:none; padding:0; }
    .hub-section { padding:0 !important; }
}
</style>

<section class="hub-section" style="padding-top:28px">
    <div class="hub-wrap" style="max-width:900px">
        <div class="flex spread items-center mb-16 wrap gap-12 cv-actions">
            <a class="small muted" href="/">&larr; Trang chủ</a>
            <div class="flex gap-8 wrap">
                <a class="btn btn-primary btn-sm" href="/storage/cv/CV_Mai_Huy_Hoat_Giao_vien_Tin_hoc.pdf" target="_blank">
                    <i class="fa-solid fa-file-pdf"></i> Tải PDF
                </a>
                <a class="btn btn-ghost btn-sm" href="/storage/cv/CV_Mai_Huy_Hoat_Giao_vien_Tin_hoc.docx">
                    <i class="fa-solid fa-file-word"></i> Tải Word
                </a>
                <button class="btn btn-ghost btn-sm" onclick="window.print()">
                    <i class="fa-solid fa-print"></i> In
                </button>
            </div>
        </div>

        <div class="cv-doc">
            <div class="cv-head">
                <div>
                    <h1>MAI HUY HOẠT</h1>
                    <div class="role">Giáo viên Tin học – Lập trình &amp; Tư duy thuật toán</div>
                    <div class="contact">0376 786 089 &nbsp;|&nbsp; maihuyhoat@gmail.com &nbsp;|&nbsp; Hà Nội, Việt Nam</div>
                </div>
            </div>

            <h2>Mục tiêu nghề nghiệp</h2>
            <p style="font-size:13.8px">
                Ứng tuyển vị trí Giáo viên Tin học, mong muốn đồng hành cùng học sinh từ bước làm quen với
                tư duy lập trình (Scratch) đến lập trình Python, giải thuật và bồi dưỡng đội tuyển học sinh giỏi,
                góp phần nâng cao chất lượng dạy và học môn Tin học của nhà trường.
            </p>

            <h2>Tóm tắt năng lực</h2>
            <p style="font-size:13.8px">
                Cử nhân Công nghệ Thông tin loại Xuất sắc (GPA 3.61/4.0, Top 1 toàn khóa), có Chứng chỉ Nghiệp vụ
                Sư phạm (Đại học Sư phạm Hà Nội 2). Có kinh nghiệm giảng dạy Python, Scratch và tư duy thuật toán
                cho học sinh Tiểu học và THCS; trực tiếp xây dựng giáo trình, bồi dưỡng đội tuyển Tin học trẻ và
                đạt nhiều giải thưởng cấp Xã, Thành phố và Quốc gia. Có hơn 1,5 năm làm việc thực tế trong lĩnh vực
                lập trình và quản trị hệ thống, giúp bài giảng gắn với thực tiễn.
            </p>

            <h2>Kinh nghiệm giảng dạy</h2>
            <div class="job">
                <div class="cv-head">
                    <h3>Trường TH &amp; THCS Newton 5 — Giáo viên Lập trình &amp; Đào tạo Thuật toán</h3>
                    <span class="when">07/2025 – 05/2026</span>
                </div>
                <ul>
                    <li><b>Giảng dạy:</b> Python, Scratch và tư duy thuật toán cho học sinh khối Tiểu học và THCS.</li>
                    <li><b>Xây dựng chương trình:</b> Thiết kế giáo trình nâng cao, tuyển chọn học sinh và trực tiếp đào tạo đội tuyển Tin học trẻ của nhà trường.</li>
                    <li><b>Kiểm tra, đánh giá:</b> Nghiên cứu, cấu hình và vận hành hệ thống chấm bài tự động DMOJ trên Linux.</li>
                    <li><b>Tổ chức thi:</b> Thiết lập và vận hành hệ thống nhận bài thi trực tuyến ổn định cho kỳ thi học sinh giỏi và các kỳ thi tuyển chọn cấp Trường.</li>
                    <li><b>Thành tích đội tuyển:</b> Newton Spark (3 HCB, 3 HCĐ, 3 Khuyến khích); Tin học trẻ xã Bình Minh (2 Nhất, 5 Nhì, 6 Ba); Tin học trẻ TP. Hà Nội (1 Nhì, 4 Ba, 1 Khuyến khích); Tin học trẻ Quốc gia (1 Khuyến khích).</li>
                </ul>
            </div>

            <h2>Kinh nghiệm chuyên môn CNTT</h2>
            <div class="job">
                <div class="cv-head">
                    <h3>Viện EDUSOFT — Kỹ sư phần mềm Backend (Part-time)</h3>
                    <span class="when">10/2023 – 06/2025</span>
                </div>
                <ul>
                    <li>Dự án <b>Edu Digital</b> (edusoft.vn) — nền tảng chuyển đổi số và quản trị giáo dục toàn diện cho nhà trường; team 15 thành viên, Team Backend PHP/Laravel.</li>
                    <li>Xây dựng module báo cáo số liệu toàn cục về biến động học sinh, giờ dạy, học phí; tối ưu truy vấn SQL phức tạp và giảm tải cho cơ sở dữ liệu.</li>
                    <li>Phát triển phân hệ quản lý công việc: lập kế hoạch, lặp lịch, thông báo nội bộ và nhắc hẹn tự động qua Mail (Laravel Queue, Cronjob).</li>
                    <li>Tích hợp hệ thống lưu trữ đám mây NextCloud, Bedrive; cài đặt, phân quyền và giám sát trên môi trường Linux.</li>
                </ul>
            </div>

            <h2>Kỹ năng</h2>
            <div class="kv"><b>Chuyên môn giảng dạy:</b> Scratch, Python, tư duy thuật toán, lập trình thi đấu; thiết kế giáo trình; bồi dưỡng học sinh giỏi; đánh giá năng lực học sinh.</div>
            <div class="kv"><b>Công cụ dạy học:</b> Hệ thống chấm bài tự động DMOJ, Linux, Git/GitHub; tổ chức thi trực tuyến.</div>
            <div class="kv"><b>Lập trình &amp; công nghệ:</b> PHP (Laravel), JavaScript, Python; cơ bản: Java, C#, ReactJS; MySQL (thiết kế schema, tối ưu truy vấn).</div>
            <div class="kv"><b>Ứng dụng AI:</b> Hiểu biết cơ bản về fine-tuning mô hình và tích hợp AI vào hệ thống; đang theo học chương trình Nhân tài AI – Vin University (Level 3 → 4/7).</div>
            <div class="kv"><b>Kỹ năng mềm:</b> Giao tiếp, truyền đạt dễ hiểu, kiên nhẫn, kỷ luật, tinh thần cải tiến liên tục (Kaizen).</div>

            <h2>Học vấn</h2>
            <div class="job">
                <div class="cv-head">
                    <h3>Đại học Thủ Đô Hà Nội — Cử nhân Công nghệ Thông tin</h3>
                    <span class="when">10/2021 – 08/2025</span>
                </div>
                <ul>
                    <li>Xếp loại Xuất sắc, GPA 3.61/4.0 (Top 1 toàn khóa).</li>
                    <li>Khóa luận tốt nghiệp: “Hệ thống Hành chính Điện tử ứng dụng AI” – 9.4/10 (AI phân loại, tóm tắt văn bản; Laravel, Python, MySQL).</li>
                </ul>
            </div>
            <div class="job">
                <div class="cv-head">
                    <h3>Học viện FPT Aptech — Lập trình viên Quốc tế ADSE</h3>
                    <span class="when">10/2021 – 05/2023</span>
                </div>
                <ul>
                    <li>Xếp loại Giỏi (Distinction), học song song với đại học.</li>
                </ul>
            </div>

            <h2>Chứng chỉ &amp; Ngoại ngữ</h2>
            <ul>
                <li>Chứng chỉ Nghiệp vụ Sư phạm — Đại học Sư phạm Hà Nội 2.</li>
                <li>Tiếng Anh: B2 — đọc hiểu tốt tài liệu chuyên ngành, giao tiếp cơ bản.</li>
                <li>Tiếng Nhật: JLPT N3 (12/2025).</li>
            </ul>

            <h2>Giải thưởng &amp; Học bổng</h2>
            <ul>
                <li>Sinh viên có thành tích học tập Xuất sắc nhất năm học 2023 – 2024; Học bổng Học tập Xuất sắc 4/6 kỳ (GPA học kỳ cao nhất 3.9/4.0).</li>
                <li>Học bổng Tài năng Tân sinh viên FPT Aptech 2021 (50%, Top 15 toàn quốc).</li>
                <li>Thành viên đội tuyển chính thức của Trường tham dự ICPC Miền Bắc Việt Nam 2024.</li>
                <li>Giải Nhì Lập trình thi đấu cấp Trường (2022); Giải Ba Lập trình cấp Trường (2023); Giải Nhì Lập trình nhúng cấp Trường (2024).</li>
            </ul>
        </div>

        <p class="small muted mt-16 cv-actions" style="text-align:center">
            Trang này in được trực tiếp ra A4 — dùng <b>In</b> nếu nhà tuyển dụng cần bản giấy.
        </p>
    </div>
</section>
