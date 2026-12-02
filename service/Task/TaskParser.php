<?php

require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../Ai/AiManager.php';

/**
 * Hiểu câu nói/văn bản tiếng Việt thành công việc có cấu trúc.
 *
 * Ví dụ đầu vào:
 *   "nhắc tôi nộp báo cáo tháng 11 trước 5h chiều mai, quan trọng"
 *   "thứ 2 tuần sau họp tổ chuyên môn lúc 8h sáng"
 *   "nộp danh sách đội tuyển trước ngày 20/12"
 *
 * Đầu ra:
 *   ['title','detail','due_at','remind_at','priority','category','confidence']
 */
class TaskParser
{
    private AiManager $ai;

    public function __construct(?AiManager $ai = null)
    {
        $this->ai = $ai ?? new AiManager();
    }

    /**
     * @return array{ok:bool,task:array,error:string,source:string}
     */
    public function parse(string $input, string $model = ''): array
    {
        $input = trim($input);
        if ($input === '') {
            return ['ok' => false, 'task' => [], 'error' => 'Chưa có nội dung.', 'source' => 'none'];
        }

        // Hiểu bằng rule trước (nhanh, chạy được cả khi AI tắt)
        $heuristic = $this->fromRules($input);

        if (Database::setting('task_ai_enabled', '1') !== '1') {
            return ['ok' => true, 'task' => $heuristic, 'error' => '', 'source' => 'rule'];
        }

        $scope = $this->ai->forScope('admin');
        if ($model === '') {
            $model = $scope['model'];
        }

        try {
            $ai = $this->fromAi($scope['provider'], $model, $input);
            if ($ai !== null) {
                // AI điền ngày giờ tốt hơn rule thì ưu tiên AI, còn lại bổ sung
                $merged = array_merge($heuristic, array_filter($ai, static fn($v) => $v !== null && $v !== ''));
                $merged['confidence'] = (float) ($ai['confidence'] ?? 0.8);
                return ['ok' => true, 'task' => $merged, 'error' => '', 'source' => 'ai'];
            }
        } catch (Throwable) {
            // AI lỗi -> dùng rule
        }

        return ['ok' => true, 'task' => $heuristic, 'error' => '', 'source' => 'rule'];
    }

    /* =========================================================
       Rule-based (luôn chạy được)
       ========================================================= */

    private function fromRules(string $input): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh'));

        return [
            'title'      => $this->cleanTitle($input),
            'detail'     => '',
            'due_at'     => $this->guessDue($input, $now),
            'remind_at'  => null,
            'priority'   => $this->guessPriority($input),
            'category'   => $this->guessCategory($input),
            'confidence' => 0.5,
        ];
    }

    /** Bỏ phần "nhắc tôi", "nhớ"… để tiêu đề gọn. */
    private function cleanTitle(string $input): string
    {
        $t = $input;
        $t = preg_replace('~^\s*(nhắc|nhớ|hãy|giúp|giùm|tạo|thêm|lưu|đặt)\s+(tôi|mình|em|thầy|tớ)?\s*~iu', '', $t) ?? $t;
        $t = preg_replace('~\s*(giúp|giùm|nhé|nha|ạ|với)\s*$~iu', '', $t) ?? $t;
        $t = preg_replace('~\s+~u', ' ', $t) ?? $t;
        $t = trim($t, " \t\n\r\0\x0B.,;:!?");

        if (mb_strlen($t) > 120) {
            $t = mb_substr($t, 0, 117) . '…';
        }
        return $t !== '' ? $t : $input;
    }

    private function guessPriority(string $input): string
    {
        $low = mb_strtolower($input);
        foreach (['gấp', 'khẩn', 'quan trọng', 'ưu tiên', 'ngay', 'urgent', 'high'] as $word) {
            if (str_contains($low, $word)) {
                return 'high';
            }
        }
        foreach (['khi nào cũng được', 'không gấp', 'thấp', 'low'] as $word) {
            if (str_contains($low, $word)) {
                return 'low';
            }
        }
        return 'normal';
    }

    private function guessCategory(string $input): string
    {
        $low = mb_strtolower($input);
        $map = [
            'day'      => ['dạy', 'giáo án', 'bài giảng', 'lớp', 'tiết', 'slide', 'buổi'],
            'grading'  => ['chấm', 'điểm', 'bài nộp', 'sổ điểm', 'nhập điểm'],
            'exam'     => ['thi', 'đề kiểm tra', 'học sinh giỏi', 'hội đồng', 'coi thi'],
            'meeting'  => ['họp', 'hội họp', 'tổ chuyên môn', 'giao ban'],
            'admin'    => ['báo cáo', 'công văn', 'nộp', 'hồ sơ', 'sổ sách'],
            'personal' => ['cá nhân', 'gia đình', 'khám', 'mua'],
        ];
        foreach ($map as $cat => $words) {
            foreach ($words as $w) {
                if (str_contains($low, $w)) {
                    return $cat;
                }
            }
        }
        return 'khac';
    }

    /** Đoán hạn từ các mẫu tiếng Việt thường gặp. */
    private function guessDue(string $input, DateTimeImmutable $now): ?string
    {
        $low = mb_strtolower($input);
        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
        $date = null;

        // "20/12", "20-12-2026"
        if (preg_match('~(\d{1,2})[/-](\d{1,2})(?:[/-](\d{2,4}))?~', $low, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = isset($m[3]) && $m[3] !== ''
                ? (int) ($m[3] < 100 ? 2000 + $m[3] : $m[3])
                : (int) $now->format('Y');
            if ($d >= 1 && $d <= 31 && $mo >= 1 && $mo <= 12) {
                $date = $now->setDate($y, $mo, $d)->setTime(17, 0);
                // Đã qua thì sang năm sau
                if ($date < $now) {
                    $date = $date->modify('+1 year');
                }
            }
        }

        // "ngày kia", "ngày mai", "mai", "hôm nay", "tối nay"
        if ($date === null) {
            $offsets = [
                'ngày kia' => 2, 'mốt' => 2,
                'ngày mai' => 1, 'mai' => 1,
                'hôm nay' => 0, 'nay' => 0, 'tối nay' => 0, 'chiều nay' => 0,
            ];
            foreach ($offsets as $word => $days) {
                if (str_contains($low, $word)) {
                    $date = $now->modify('+' . $days . ' day');
                    break;
                }
            }
        }

        // "thứ 2/3/4/5/6/7", "chủ nhật" (+ "tuần sau")
        if ($date === null) {
            $weekdays = [
                'thứ hai' => 1, 'thứ 2' => 1,
                'thứ ba' => 2, 'thứ 3' => 2,
                'thứ tư' => 3, 'thứ 4' => 3,
                'thứ năm' => 4, 'thứ 5' => 4,
                'thứ sáu' => 5, 'thứ 6' => 5,
                'thứ bảy' => 6, 'thứ 7' => 6,
                'chủ nhật' => 7, 'cn' => 7,
            ];
            foreach ($weekdays as $word => $dow) {
                if (str_contains($low, $word)) {
                    $cur = (int) $now->format('N');
                    $delta = ($dow - $cur + 7) % 7;
                    if ($delta === 0) {
                        $delta = 7;
                    }
                    if (str_contains($low, 'tuần sau')) {
                        $delta += 7;
                    }
                    $date = $now->modify('+' . $delta . ' day');
                    break;
                }
            }
        }

        // "trong 3 ngày", "sau 2 giờ"
        if ($date === null && preg_match('~(?:trong|sau)\s+(\d{1,2})\s*(ngày|giờ|tuần)~u', $low, $m)) {
            $n = (int) $m[1];
            $unit = $m[2] === 'ngày' ? 'day' : ($m[2] === 'giờ' ? 'hour' : 'week');
            $date = $now->modify("+$n $unit");
        }

        // "tuần sau" đơn thuần
        if ($date === null && str_contains($low, 'tuần sau')) {
            $date = $now->modify('+7 day');
        }

        if ($date === null) {
            return null;
        }

        // Giờ cụ thể: "8h", "8h30", "8 giờ", "15:30", "5h chiều"
        $hour = null;
        $minute = 0;
        if (preg_match('~(\d{1,2})\s*(?:h|giờ)(?:\s*(\d{1,2}))?~u', $low, $m)) {
            $hour = (int) $m[1];
            $minute = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0;
        } elseif (preg_match('~(\d{1,2}):(\d{2})~', $low, $m)) {
            $hour = (int) $m[1];
            $minute = (int) $m[2];
        }

        if ($hour === null) {
            // Mặc định cuối giờ chiều
            $hour = 17;
        } else {
            // "5h chiều" -> 17, "8h tối" -> 20
            if ($hour <= 12 && (str_contains($low, 'chiều') || str_contains($low, 'tối'))) {
                $hour += 12;
            }
        }
        $minute = max(0, min(59, $minute));
        $hour = max(0, min(23, $hour));

        return $date->setTime($hour, $minute)->setTimezone($tz)->format('Y-m-d H:i:s');
    }

    /* =========================================================
       AI-based (hiểu ngữ nghĩa tốt hơn)
       ========================================================= */

    private function fromAi($provider, string $model, string $input): ?array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh'));

        $system = <<<TXT
Bạn là trợ lý hiểu công việc tiếng Việt của một giáo viên Tin học.
Hãy chuyển câu người dùng nói thành JSON công việc.

CHỈ trả JSON, không giải thích. Schema:
{
  "title": "việc cần làm, ngắn gọn, bỏ chữ nhắc/nhớ",
  "detail": "chi tiết thêm nếu có (có thể rỗng)",
  "due_at": "YYYY-MM-DD HH:MM:SS hoặc null",
  "priority": "low|normal|high",
  "category": "day|grading|exam|meeting|admin|personal|khac",
  "confidence": 0.0-1.0
}

Hôm nay là: {$now->format('l, d/m/Y H:i')} (múi giờ Asia/Ho_Chi_Minh).
Hiểu các mốc thời gian tương đối theo mốc trên: "mai" = ngày kế tiếp,
"chiều nay", "thứ 2 tuần sau"… Nếu không có thời gian thì due_at = null.
Nếu không rõ giờ nhưng có ngày, dùng 17:00.
TXT;

        $res = $provider->chat($model, [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $input],
        ], ['temperature' => 0.1, 'max_tokens' => 400]);

        $raw = trim((string) $res['content']);
        if (preg_match('~```(?:json)?\s*(.+?)```~s', $raw, $m)) {
            $raw = trim($m[1]);
        }
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        if ($start === false || $end === false) {
            return null;
        }
        $data = json_decode(substr($raw, $start, $end - $start + 1), true);
        if (!is_array($data)) {
            return null;
        }

        $priority = (string) ($data['priority'] ?? 'normal');
        if (!in_array($priority, ['low', 'normal', 'high'], true)) {
            $priority = 'normal';
        }
        $category = (string) ($data['category'] ?? 'khac');
        if (!in_array($category, ['day', 'grading', 'exam', 'meeting', 'admin', 'personal', 'khac'], true)) {
            $category = 'khac';
        }

        $due = $this->normalizeDate($data['due_at'] ?? null);

        return [
            'title'      => mb_substr(trim((string) ($data['title'] ?? '')), 0, 200) ?: null,
            'detail'     => mb_substr(trim((string) ($data['detail'] ?? '')), 0, 2000),
            'due_at'     => $due,
            'priority'   => $priority,
            'category'   => $category,
            'confidence' => max(0, min(1, (float) ($data['confidence'] ?? 0.8))),
        ];
    }

    private function normalizeDate($value): ?string
    {
        if (!is_string($value) || trim($value) === '' || mb_strtolower(trim($value)) === 'null') {
            return null;
        }
        try {
            $dt = new DateTimeImmutable($value, new DateTimeZone('Asia/Ho_Chi_Minh'));
            if ((int) $dt->format('Y') < 2000) {
                return null;
            }
            return $dt->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return null;
        }
    }
}
