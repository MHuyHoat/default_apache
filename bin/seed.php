<?php

/**
 * Nạp dữ liệu mẫu từ CV (thành tích, tài nguyên, bài viết, kỳ thi, bài tập).
 * Chạy: php bin/seed.php
 * Chạy lại nhiều lần an toàn — bỏ qua bản ghi đã tồn tại.
 */

require_once __DIR__ . '/../config/Database.php';

Database::bootstrap();

$created = ['achievements' => 0, 'resources' => 0, 'posts' => 0, 'contests' => 0, 'problems' => 0];

/* =========================================================
   1. Thành tích — số liệu lấy từ CV
   ========================================================= */

// [học sinh/đội, lớp, giải, kỳ thi, vòng, môn, cấp, năm]
$achievements = [
    ['Đội tuyển Newton Spark', 'Newton 5', 'Huy chương Bạc',  'Newton Spark', 'Chung kết', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton Spark', 'Newton 5', 'Huy chương Bạc',  'Newton Spark', 'Chung kết', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton Spark', 'Newton 5', 'Huy chương Bạc',  'Newton Spark', 'Chung kết', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton Spark', 'Newton 5', 'Huy chương Đồng', 'Newton Spark', 'Chung kết', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton Spark', 'Newton 5', 'Huy chương Đồng', 'Newton Spark', 'Chung kết', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton Spark', 'Newton 5', 'Huy chương Đồng', 'Newton Spark', 'Chung kết', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton Spark', 'Newton 5', 'Khuyến khích',    'Newton Spark', 'Chung kết', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton Spark', 'Newton 5', 'Khuyến khích',    'Newton Spark', 'Chung kết', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton Spark', 'Newton 5', 'Khuyến khích',    'Newton Spark', 'Chung kết', 'Tin học', 'city', '2026'],

    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Nhất', 'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],
    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Nhất', 'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],
    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Nhì',  'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],
    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Nhì',  'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],
    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Nhì',  'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],
    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Nhì',  'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],
    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Nhì',  'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],
    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Ba',   'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],
    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Ba',   'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],
    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Ba',   'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],
    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Ba',   'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],
    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Ba',   'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],
    ['Đội tuyển xã Bình Minh', 'Newton 5', 'Giải Ba',   'Tin học trẻ xã Bình Minh', 'Vòng xã', 'Tin học', 'commune', '2026'],

    ['Đội tuyển Newton 5', 'Newton 5', 'Giải Nhì',      'Tin học trẻ TP. Hà Nội', 'Vòng thành phố', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton 5', 'Newton 5', 'Giải Ba',       'Tin học trẻ TP. Hà Nội', 'Vòng thành phố', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton 5', 'Newton 5', 'Giải Ba',       'Tin học trẻ TP. Hà Nội', 'Vòng thành phố', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton 5', 'Newton 5', 'Giải Ba',       'Tin học trẻ TP. Hà Nội', 'Vòng thành phố', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton 5', 'Newton 5', 'Giải Ba',       'Tin học trẻ TP. Hà Nội', 'Vòng thành phố', 'Tin học', 'city', '2026'],
    ['Đội tuyển Newton 5', 'Newton 5', 'Khuyến khích',  'Tin học trẻ TP. Hà Nội', 'Vòng thành phố', 'Tin học', 'city', '2026'],

    ['Đội tuyển Newton 5', 'Newton 5', 'Khuyến khích', 'Tin học trẻ Quốc gia', 'Vòng quốc gia', 'Tin học', 'national', '2026'],

    ['Mai Huy Hoạt', '', 'Thành viên đội tuyển chính thức', 'ICPC Miền Bắc Việt Nam', 'Vòng khu vực', 'Lập trình thi đấu', 'national', '2024'],
    ['Mai Huy Hoạt', '', 'Giải Nhì', 'Lập trình thi đấu cấp Trường', '', 'Lập trình', 'school', '2022'],
    ['Mai Huy Hoạt', '', 'Giải Ba', 'Lập trình cấp Trường', '', 'Lập trình', 'school', '2023'],
    ['Mai Huy Hoạt', '', 'Giải Nhì', 'Lập trình nhúng cấp Trường', '', 'Lập trình nhúng', 'school', '2024'],
    ['Mai Huy Hoạt', '', 'Học bổng Tài năng (50%, Top 15 toàn quốc)', 'FPT Aptech', '', '', 'national', '2021'],
    ['Mai Huy Hoạt', '', 'Sinh viên Xuất sắc nhất năm học', 'Đại học Thủ Đô Hà Nội', '', '', 'school', '2024'],
];

$grouped = [];
foreach ($achievements as [$student, $class, $award, $contest, $round, $subject, $level, $year]) {
    $key = implode('|', [$student, $award, $contest, $round, $subject, $level, $year]);
    if (!isset($grouped[$key])) {
        $grouped[$key] = [
            'student' => $student, 'class' => $class, 'award' => $award,
            'contest' => $contest, 'round' => $round, 'subject' => $subject,
            'level' => $level, 'year' => $year, 'quantity' => 0,
        ];
    }
    $grouped[$key]['quantity']++;
}

$order = 0;
foreach ($grouped as $row) {
    $exists = Database::one(
        'SELECT id FROM achievements WHERE student = ? AND award = ? AND contest = ? AND year = ? AND round_name = ?',
        [$row['student'], $row['award'], $row['contest'], $row['year'], $row['round']]
    );
    if ($exists) {
        Database::update('achievements', (int) $exists['id'], ['quantity' => $row['quantity']]);
        continue;
    }
    Database::insert('achievements', [
        'student'    => $row['student'],
        'class_name' => $row['class'],
        'award'      => $row['award'],
        'contest'    => $row['contest'],
        'round_name' => $row['round'],
        'subject'    => $row['subject'],
        'level'      => $row['level'],
        'year'       => $row['year'],
        'quantity'   => $row['quantity'],
        'sort_order' => $order++,
    ]);
    $created['achievements']++;
}

/* =========================================================
   2. Kho tài nguyên
   ========================================================= */

$resources = [
    ['DMOJ — Hệ thống chấm bài tự động', 'https://dmoj.ca', 'tool', 'Máy chấm code dùng trong bồi dưỡng đội tuyển: nộp bài, chấm tự động, xếp hạng theo tuần.', 'fa-solid fa-gavel'],
    ['VNOI Wiki', 'https://wiki.vnoi.info', 'document', 'Kho thuật toán và lời giải tiếng Việt cho học sinh luyện thi học sinh giỏi.', 'fa-solid fa-book'],
    ['CSES Problem Set', 'https://cses.fi/problemset/', 'course', 'Bộ 300 bài luyện thuật toán từ cơ bản đến nâng cao, phù hợp đội tuyển THCS.', 'fa-solid fa-list-check'],
    ['Scratch — MIT', 'https://scratch.mit.edu', 'tool', 'Môi trường lập trình kéo thả dạy tư duy thuật toán cho học sinh Tiểu học.', 'fa-solid fa-puzzle-piece'],
    ['Python.org', 'https://www.python.org', 'document', 'Tài liệu chính thức ngôn ngữ Python dùng trong giáo trình lớp 8ICT.', 'fa-brands fa-python'],
    ['Ollama', 'https://ollama.com', 'tool', 'Chạy model AI nội bộ phục vụ trợ lý soạn đề và nhận xét bài làm.', 'fa-solid fa-robot'],
    ['Edusoft — Chuyển đổi số giáo dục', 'https://edusoft.vn', 'web', 'Nền tảng quản trị giáo dục tôi từng phát triển module báo cáo số liệu (Laravel).', 'fa-solid fa-school'],
    ['GitHub của tôi', 'https://github.com/', 'web', 'Mã nguồn các dự án hub, mini judge và tài liệu giảng dạy.', 'fa-brands fa-github'],
];

foreach ($resources as $i => [$title, $url, $category, $desc, $icon]) {
    if (Database::one('SELECT id FROM resources WHERE title = ?', [$title])) {
        continue;
    }
    Database::insert('resources', [
        'title'       => $title,
        'url'         => $url,
        'category'    => $category,
        'description' => $desc,
        'icon'        => $icon,
        'is_public'   => 1,
        'sort_order'  => $i,
    ]);
    $created['resources']++;
}

/* =========================================================
   3. Bài viết — nội dung dựa trên CV
   ========================================================= */

$posts = [
    [
        'title'   => 'Dạy đệ quy cho học sinh lớp 8 bằng tháp Hà Nội',
        'tag'     => 'Dạy học',
        'excerpt' => 'Đệ quy là chủ đề khó nhất với học sinh THCS. Tôi dạy bằng trò chơi xếp đĩa trước, viết code sau — và không em nào còn sợ "hàm gọi chính nó".',
        'content' => <<<'HTML'
<p>Đệ quy là chỗ học sinh lớp 8 hay bỏ cuộc nhất. Nguyên nhân không phải vì khó, mà vì giáo viên thường bắt đầu bằng định nghĩa: <em>"đệ quy là hàm gọi lại chính nó"</em>. Câu đó đúng nhưng vô nghĩa với một đứa trẻ 13 tuổi.</p>

<h2>Bước 1: Chơi trước, code sau</h2>
<p>Tôi bắt đầu buổi học bằng tháp Hà Nội với ba cọc giấy và bốn miếng bìa. Không nhắc đến từ "đệ quy". Học sinh tự tìm cách chuyển tháp. Sau 15 phút, tôi hỏi: <em>"Để chuyển 4 đĩa, em làm gì trước?"</em> — "Chuyển 3 đĩa nhỏ sang cọc giữa ạ". Đó chính là đệ quy, các em vừa tự phát biểu nó.</p>

<h2>Bước 2: Viết hàm từ câu trả lời của chính học sinh</h2>
<pre><code>def thap_ha_noi(n, nguon, dich, trung_gian):
    if n == 1:
        print(f"Chuyển đĩa 1: {nguon} -&gt; {dich}")
        return
    thap_ha_noi(n - 1, nguon, trung_gian, dich)
    print(f"Chuyển đĩa {n}: {nguon} -&gt; {dich}")
    thap_ha_noi(n - 1, trung_gian, dich, nguon)</code></pre>
<p>Điều quan trọng: mỗi dòng code đều là câu tiếng Việt các em vừa nói. Không có phép thuật nào ở đây.</p>

<h2>Bước 3: Kiểm chứng bằng máy chấm</h2>
<p>Học sinh nộp code lên mini judge của lớp, thấy kết quả <b>AC</b> xanh — đó là động lực lớn hơn mọi lời khen. Các em còn tự thử với <code>n = 10</code> để xem máy chạy chậm hơn thế nào, và đó là lúc tôi dạy tiếp về độ phức tạp.</p>

<h2>Kết quả</h2>
<p>Năm học 2025–2026, đội tuyển Newton Spark đạt 3 Huy chương Bạc, 3 Huy chương Đồng và 3 Khuyến khích. Nhưng thứ tôi giữ lại được là câu hỏi của một học sinh cuối giờ: <em>"Thầy ơi, có bài nào đệ quy mà không cần đệ quy không ạ?"</em> — dấu hiệu các em đã thật sự hiểu.</p>
HTML,
    ],
    [
        'title'   => 'Cài DMOJ trên Ubuntu để chấm bài cho đội tuyển',
        'tag'     => 'Kỹ thuật',
        'excerpt' => 'Một máy chấm nội bộ giúp học sinh nộp bài bất cứ lúc nào và giáo viên không phải chấm tay 40 bài mỗi tuần.',
        'content' => <<<'HTML'
<p>Trước khi có DMOJ, mỗi tuần tôi chấm tay khoảng 40 bài nộp qua Zalo. Sai một test là phải mở lại file, đếm dòng, đối chiếu. Việc đó ngốn gần hết thời gian soạn bài mới.</p>

<h2>Vì sao chọn DMOJ</h2>
<ul>
    <li>Mã nguồn mở, chạy được trên Ubuntu với Python và C++.</li>
    <li>Có sandbox riêng cho từng bài nộp — an toàn khi học sinh nộp code lạ.</li>
    <li>Bảng xếp hạng theo tuần tạo động lực thi đua rất tốt với học sinh THCS.</li>
</ul>

<h2>Các bước chính</h2>
<ol>
    <li>Cài Python 3, gcc và các gói phụ thuộc của DMOJ.</li>
    <li>Tạo database PostgreSQL riêng cho judge, không dùng chung với hệ thống trường.</li>
    <li>Chạy <code>bridged</code> và <code>site</code> qua supervisor.</li>
    <li>Tạo tài khoản giáo viên, nhập đề và bộ test.</li>
</ol>

<h2>Lưu ý thực tế</h2>
<p>Đừng đặt giới hạn thời gian quá sát. Học sinh lớp 8 viết code Python chưa tối ưu; nếu để 0.5 giây các em sẽ nhận TLE oan và mất tự tin. Tôi dùng 2 giây cho hầu hết bài cơ bản.</p>

<h2>Kết quả</h2>
<p>Thời gian chấm bài giảm từ khoảng 4 giờ/tuần xuống còn vài phút xem lại các bài sai. Học sinh hào hứng hơn hẳn vì thấy kết quả ngay.</p>
HTML,
    ],
    [
        'title'   => 'Soạn đề tự động bằng AI nội bộ: tiết kiệm 6 giờ mỗi tuần',
        'tag'     => 'AI & Giáo dục',
        'excerpt' => 'Tôi dựng một trợ lý AI chạy trên Ollama tại máy chủ của trường. Nó sinh đề nháp, tôi kiểm tra và chỉnh — công việc lặp lại giảm hẳn.',
        'content' => <<<'HTML'
<p>Soạn đề là công việc lặp lại nhưng không thể bỏ qua. Một đề 4 bài cần: phát biểu rõ ràng, giới hạn dữ liệu, bộ test đúng và độ khó tăng dần. AI có thể làm phần nháp rất tốt, miễn là giáo viên kiểm tra lại.</p>

<h2>Kiến trúc tôi dùng</h2>
<pre><code>Giáo viên → Hub (PHP) → Ollama (model local) → kết quả
                    ↘ PostgreSQL + pgvector (RAG tài liệu lớp học)</code></pre>
<p>Toàn bộ chạy trong mạng nội bộ. Dữ liệu học sinh không rời khỏi máy chủ trường — đây là điều kiện bắt buộc với tôi.</p>

<h2>Quy trình soạn một đề</h2>
<ol>
    <li>Chọn chủ đề (ví dụ: mảng một chiều, lớp 8).</li>
    <li>AI sinh 4 đề nháp kèm input/output mẫu.</li>
    <li>Tôi chỉnh phát biểu, tự viết bộ test biên.</li>
    <li>Nạp vào mini judge, thử bằng lời giải mẫu trước khi giao lớp.</li>
</ol>

<h2>Bài học</h2>
<p>AI viết phát biểu khá tốt nhưng <b>không đáng tin ở test biên</b>. Test phải do giáo viên viết. Nếu bỏ bước đó, học sinh sẽ gặp đề mơ hồ và mất niềm tin vào hệ thống — thiệt hại lớn hơn thời gian tiết kiệm được.</p>

<h2>Kết quả</h2>
<p>Thời gian soạn đề giảm khoảng 6 giờ/tuần. Phần thời gian đó tôi dùng để phỏng vấn từng học sinh về bài làm của các em — việc mà AI không làm thay được.</p>
HTML,
    ],
    [
        'title'   => 'Tối ưu truy vấn báo cáo số liệu cho nền tảng quản trị trường học',
        'tag'     => 'Kỹ thuật',
        'excerpt' => 'Module báo cáo biến động học sinh, giờ dạy và học phí từng làm chậm cả hệ thống. Đây là cách tôi xử lý khi làm backend tại EDUSOFT.',
        'content' => <<<'HTML'
<p>Trong dự án Edu Digital, module báo cáo là nơi bị phàn nàn nhiều nhất: mở một báo cáo toàn trường mất gần 30 giây, kéo theo các trang khác chậm lây.</p>

<h2>Chẩn đoán</h2>
<p>Nguyên nhân quen thuộc: truy vấn lồng nhiều tầng, thiếu index trên cột lọc theo thời gian, và tính tổng bằng PHP thay vì để database làm.</p>

<h2>Ba thay đổi có tác động lớn nhất</h2>
<ol>
    <li><b>Thêm index tổ hợp</b> cho các cặp cột lọc thực tế (trường + học kỳ + thời gian).</li>
    <li><b>Đưa phép tính tổng về SQL</b> bằng <code>GROUP BY</code>, bỏ vòng lặp PHP.</li>
    <li><b>Cache kết quả theo tháng</b> vì báo cáo tháng chỉ đổi khi có dữ liệu mới.</li>
</ol>

<h2>Kết quả</h2>
<p>Báo cáo toàn trường từ ~28 giây xuống còn khoảng 2 giây. Điều tôi học được: <em>đo trước khi sửa</em>. Nếu đoán, tôi đã tối ưu nhầm chỗ.</p>
HTML,
    ],
    [
        'title'   => 'Kinh nghiệm dạy Python cho học sinh Tiểu học',
        'tag'     => 'Dạy học',
        'excerpt' => 'Học sinh lớp 5 viết được vòng lặp nếu bài toán gắn với thứ các em quan tâm. Vài nguyên tắc tôi rút ra sau hai năm đứng lớp.',
        'content' => <<<'HTML'
<p>Nhiều người nghĩ Python quá trừu tượng với trẻ 10 tuổi. Tôi thấy ngược lại: vấn đề là ví dụ, không phải ngôn ngữ.</p>

<h2>Nguyên tắc 1: Bài toán phải có ý nghĩa với trẻ</h2>
<p>Thay vì "in các số từ 1 đến 10", tôi cho các em in bảng cửu chương của ngày sinh mình. Trẻ con quan tâm đến chính chúng trước tiên.</p>

<h2>Nguyên tắc 2: Một khái niệm mỗi buổi</h2>
<p>Buổi chỉ có vòng lặp thì không có hàm, không có mảng. Học sinh Tiểu học cần thời gian tiêu hoá. Đừng nhồi.</p>

<h2>Nguyên tắc 3: Luôn chạy được trước khi hiểu hết</h2>
<p>Tôi cho các em gõ một chương trình hoàn chỉnh rồi sửa từng dòng. Cảm giác "máy chạy được" quan trọng hơn việc hiểu <code>range(1, 11)</code> ngay lập tức.</p>

<h2>Bước chuyển tự nhiên</h2>
<p>Sau Scratch, học sinh đã có tư duy tuần tự, điều kiện, vòng lặp. Python chỉ là cách viết lại những gì các em đã biết bằng chữ. Khi nhìn theo cách đó, việc chuyển ngôn ngữ nhẹ nhàng hơn rất nhiều.</p>
HTML,
    ],
    [
        'title'   => 'Vì sao tôi tự viết hệ thống nộp bài thay vì dùng Google Form',
        'tag'     => 'Kỹ thuật',
        'excerpt' => 'Google Form không có hạn nộp theo lớp, không chấm được điểm, không tải hàng loạt. Sau một học kỳ dùng thử, tôi tự dựng hệ thống riêng.',
        'content' => <<<'HTML'
<p>Ban đầu tôi dùng Google Form cho đơn giản. Nhưng càng dùng càng thấy vướng:</p>

<ul>
    <li>Không giới hạn được theo lớp — học sinh lớp khác vẫn nộp được.</li>
    <li>Không có hạn nộp thật; form vẫn nhận bài sau giờ thi.</li>
    <li>File nằm rải rác trong Drive, tải từng bài rất mất thời gian.</li>
    <li>Không ghi được điểm và nhận xét cho từng em ngay trên hệ thống.</li>
</ul>

<h2>Hệ thống riêng làm được gì</h2>
<ul>
    <li>Mỗi kỳ thi có lớp, thời gian mở và hạn nộp.</li>
    <li>Bài nộp lưu theo cấu trúc <code>kỳ_thi/học_sinh/</code>, tải cả thư mục bằng một nút ZIP.</li>
    <li>Giáo viên chấm điểm và viết nhận xét ngay trên trang quản trị.</li>
    <li>Chặn nộp trùng trong 2 phút, tránh học sinh bấm gửi hai lần.</li>
</ul>

<h2>Chi phí</h2>
<p>Khoảng hai buổi tối để dựng và một buổi để thử với lớp thật. So với thời gian tiết kiệm được mỗi tuần, đây là khoản đầu tư rất đáng. Và học sinh thấy hệ thống của trường mình thì có cảm giác nghiêm túc hơn hẳn.</p>
HTML,
    ],
];

$slugify = static function (string $title): string {
    $map = [
        'a' => 'áàảãạăắằẳẵặâấầẩẫậäåÁÀẢÃẠĂẮẰẲẴẶÂẤẦẨẪẬÄÅ',
        'd' => 'đĐ',
        'e' => 'éèẻẽẹêếềểễệëÉÈẺẼẸÊẾỀỂỄỆË',
        'i' => 'íìỉĩịîïÍÌỈĨỊÎÏ',
        'o' => 'óòỏõọôốồổỗộơớờởỡợöÓÒỎÕỌÔỐỒỔỖỘƠỚỜỞỠỢÖ',
        'u' => 'úùủũụưứừửữựûüÚÙỦŨỤƯỨỪỬỮỰÛÜ',
        'y' => 'ýỳỷỹỵÿÝỲỶỸỴŸ',
    ];
    $slug = strtr($title, $map);
    $slug = mb_strtolower($slug, 'UTF-8');
    $slug = preg_replace('/[^a-z0-9]+/u', '-', $slug) ?? '';
    return trim($slug, '-') ?: 'bai-viet';
};

$usedSlugs = [];
foreach ($posts as $post) {
    $slug = $slugify($post['title']);

    // Chạy lại nhiều lần không tạo bản trùng
    if (Database::one('SELECT id FROM posts WHERE title = ?', [$post['title']]) || isset($usedSlugs[$slug])) {
        continue;
    }

    // Đảm bảo slug duy nhất
    $base = $slug;
    $i = 2;
    while (Database::one('SELECT id FROM posts WHERE slug = ?', [$slug])) {
        $slug = $base . '-' . $i++;
    }
    $usedSlugs[$slug] = true;

    Database::insert('posts', [
        'title'     => $post['title'],
        'slug'      => $slug,
        'excerpt'   => $post['excerpt'],
        'content'   => $post['content'],
        'tag'       => $post['tag'],
        'is_public' => 1,
    ]);
    $created['posts']++;
}

/* =========================================================
   4. Kỳ thi mẫu + bài nộp mẫu
   ========================================================= */

if (!Database::one('SELECT id FROM contests WHERE title = ?', ['Thi học sinh giỏi cấp trường — Vòng 1'])) {
    $contestId = Database::insert('contests', [
        'title'       => 'Thi học sinh giỏi cấp trường — Vòng 1',
        'class_name'  => '8ICT',
        'description' => "Đề gồm 4 bài, thời gian 150 phút. Nộp bài dưới dạng tệp .py hoặc ảnh chụp bài làm.\nKhông sử dụng tài liệu. Nộp muộn sẽ không được chấm.",
        'opens_at'    => date('Y-m-d H:i:s', strtotime('-3 days')),
        'due_at'      => date('Y-m-d H:i:s', strtotime('+11 days')),
        'is_open'     => 1,
    ]);
    $created['contests']++;

    Database::insert('submissions', [
        'contest_id'   => $contestId,
        'student_name' => 'Nguyễn Đan Chi',
        'class_name'   => '8ICT',
        'files'        => json_encode([
            ['name' => 'bai1.py', 'size' => 1240, 'ext' => 'py'],
            ['name' => 'bai2.py', 'size' => 2100, 'ext' => 'py'],
        ], JSON_UNESCAPED_UNICODE),
        'note'         => 'Em nộp bài 1 và bài 2, bài 3 em chưa làm xong phần cuối.',
        'score'        => 7.5,
        'teacher_note' => 'Bài 1 tốt. Bài 2 đúng thuật toán nhưng chưa xử lý trường hợp mảng rỗng.',
        'status'       => 'graded',
    ]);
    Database::insert('submissions', [
        'contest_id'   => $contestId,
        'student_name' => 'Lê Nguyên Hà Linh',
        'class_name'   => '8ICT',
        'files'        => json_encode([['name' => 'bai_lam.pdf', 'size' => 240000, 'ext' => 'pdf']], JSON_UNESCAPED_UNICODE),
        'note'         => 'Em nộp bản chụp bài làm viết tay ạ.',
        'score'        => null,
        'status'       => 'submitted',
    ]);
}

if (!Database::one('SELECT id FROM contests WHERE title = ?', ['Luyện tập thuật toán tuần 5'])) {
    Database::insert('contests', [
        'title'       => 'Luyện tập thuật toán tuần 5',
        'class_name'  => 'Newton Spark',
        'description' => 'Nộp lời giải các bài trên DMOJ, chụp ảnh màn hình AC đính kèm.',
        'opens_at'    => date('Y-m-d H:i:s', strtotime('-10 days')),
        'due_at'      => date('Y-m-d H:i:s', strtotime('+4 days')),
        'is_open'     => 1,
    ]);
    $created['contests']++;
}

/* =========================================================
   5. Bài tập chấm code mẫu
   ========================================================= */

$problems = [
    [
        'code' => 'TONG2SO', 'title' => 'Tổng hai số',
        'statement' => 'Cho hai số nguyên a và b. Hãy in ra tổng của chúng.',
        'input_spec' => 'Một dòng chứa hai số nguyên a, b (|a|, |b| ≤ 10^9), cách nhau bởi dấu cách.',
        'output_spec' => 'Một số nguyên duy nhất là tổng a + b.',
        'difficulty' => 'easy', 'topic' => 'Nhập xuất',
        'tests' => [["1 2\n", "3\n", 1], ["10 20\n", "30\n", 0], ["-5 5\n", "0\n", 0]],
    ],
    [
        'code' => 'MAX3SO', 'title' => 'Số lớn nhất trong ba số',
        'statement' => 'Cho ba số nguyên a, b, c. In ra số lớn nhất.',
        'input_spec' => 'Một dòng chứa ba số nguyên cách nhau bởi dấu cách.',
        'output_spec' => 'Số lớn nhất trong ba số.',
        'difficulty' => 'easy', 'topic' => 'Rẽ nhánh',
        'tests' => [["1 2 3\n", "3\n", 1], ["9 2 4\n", "9\n", 0], ["-1 -5 -3\n", "-1\n", 0]],
    ],
    [
        'code' => 'TONGDAY', 'title' => 'Tổng dãy số',
        'statement' => "Cho dãy n số nguyên. Tính tổng các phần tử.\nDùng vòng lặp, không dùng hàm sum() để luyện tư duy.",
        'input_spec' => "Dòng 1: số nguyên n (1 ≤ n ≤ 10^5).\nDòng 2: n số nguyên cách nhau bởi dấu cách.",
        'output_spec' => 'Tổng của n số đó.',
        'difficulty' => 'medium', 'topic' => 'Mảng',
        'tests' => [["5\n1 2 3 4 5\n", "15\n", 1], ["1\n42\n", "42\n", 0], ["4\n-1 -2 3 -4\n", "-4\n", 0]],
    ],
    [
        'code' => 'GIAITHUA', 'title' => 'Giai thừa bằng đệ quy',
        'statement' => 'Viết hàm đệ quy tính n! (n giai thừa) và in ra kết quả.',
        'input_spec' => 'Một số nguyên n (0 ≤ n ≤ 12).',
        'output_spec' => 'Giá trị n!.',
        'difficulty' => 'medium', 'topic' => 'Đệ quy',
        'tests' => [["5\n", "120\n", 1], ["0\n", "1\n", 0], ["12\n", "479001600\n", 0]],
    ],
    [
        'code' => 'DEMUOC', 'title' => 'Đếm ước số',
        'statement' => 'Cho số nguyên dương n. Đếm xem n có bao nhiêu ước số dương.',
        'input_spec' => 'Một số nguyên dương n (1 ≤ n ≤ 10^9).',
        'output_spec' => 'Số lượng ước số dương của n.',
        'difficulty' => 'hard', 'topic' => 'Số học',
        'tests' => [["12\n", "6\n", 1], ["1\n", "1\n", 0], ["1000000000\n", "81\n", 0]],
    ],
];

foreach ($problems as $problem) {
    if (Database::one('SELECT id FROM problems WHERE code = ?', [$problem['code']])) {
        continue;
    }
    $problemId = Database::insert('problems', [
        'code'        => $problem['code'],
        'title'       => $problem['title'],
        'statement'   => $problem['statement'],
        'input_spec'  => $problem['input_spec'],
        'output_spec' => $problem['output_spec'],
        'time_limit'  => 2,
        'difficulty'  => $problem['difficulty'],
        'topic'       => $problem['topic'],
        'is_public'   => 1,
    ]);

    foreach ($problem['tests'] as $i => [$input, $expected, $isSample]) {
        Database::insert('testcases', [
            'problem_id' => $problemId,
            'ordinal'    => $i + 1,
            'input'      => $input,
            'expected'   => $expected,
            'is_sample'  => $isSample,
        ]);
    }
    $created['problems']++;
}

echo "Đã nạp dữ liệu mẫu:\n";
foreach ($created as $table => $count) {
    echo "  - {$table}: {$count}\n";
}
