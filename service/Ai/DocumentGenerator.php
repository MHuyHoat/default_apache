<?php

require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../helpers/Security.php';
require_once __DIR__ . '/AiManager.php';
require_once __DIR__ . '/DocxBuilder.php';
require_once __DIR__ . '/PptxBuilder.php';
require_once __DIR__ . '/Theme.php';

/**
 * Sinh Word / PowerPoint từ yêu cầu tiếng Việt.
 *
 * Luồng: yêu cầu → LLM trả JSON outline (đã kiểm tra schema) → builder dựng tệp.
 * Nếu LLM trả JSON hỏng, tự sửa một lần rồi lùi về outline dự phòng để không
 * bao giờ trả về tệp rỗng cho người dùng.
 */
class DocumentGenerator
{
    private const STORAGE = '/../../storage/ai/generated';

    private AiManager $ai;

    public function __construct(?AiManager $ai = null)
    {
        $this->ai = $ai ?? new AiManager();
    }

    /**
     * @param string $kind 'docx' | 'pptx'
     * @return array{id:int,kind:string,title:string,theme:string,file_name:string,size:int,outline:array}
     */
    /**
     * Sinh tài liệu hoàn chỉnh trong một lần gọi (dùng cho API không stream).
     *
     * @return array{id:int,kind:string,title:string,theme:string,file_name:string,size:int,outline:array}
     */
    public function generate(
        string $kind,
        string $prompt,
        string $theme = 'aurora',
        int $conversationId = 0,
        string $extraContext = ''
    ): array {
        $outline = $this->outlineOnly($kind, $prompt, $extraContext);
        $built = $this->buildFromOutline($kind, $outline, $theme, $conversationId, $prompt);
        $built['outline'] = $outline;
        return $built;
    }

    /**
     * Chỉ sinh dàn ý (dùng cho chế độ xem trực tiếp từng slide).
     * @return array Outline đã chuẩn hoá theo schema của builder
     */
    public function outlineOnly(string $kind, string $prompt, string $extraContext = ''): array
    {
        $kind = $kind === 'pptx' ? 'pptx' : 'docx';
        $scope = $this->ai->forScope('admin');

        return $this->askOutline($scope['provider'], $scope['model'], $kind, $prompt, $extraContext);
    }

    /**
     * Dựng tệp từ outline có sẵn (đã có thể được người dùng chỉnh sửa).
     * @return array{id:int,kind:string,title:string,theme:string,file_name:string,size:int}
     */
    public function buildFromOutline(
        string $kind,
        array $outline,
        string $theme = 'aurora',
        int $conversationId = 0,
        string $promptFallback = ''
    ): array {
        $kind  = $kind === 'pptx' ? 'pptx' : 'docx';
        $theme = array_key_exists($theme, Theme::all()) ? $theme : 'aurora';

        // Chuẩn hoá lại: người dùng có thể đã sửa tay trên giao diện
        $outline = $this->normalize($kind, $outline, $promptFallback !== '' ? $promptFallback : 'Tài liệu');
        $title   = (string) ($outline['title'] ?? 'Tai lieu');

        $binary = $kind === 'pptx'
            ? (new PptxBuilder($theme, 'Mai Huy Hoạt'))->build($outline['slides'] ?? [])
            : (new DocxBuilder($theme))->build(
                $outline['title'] ?? 'Tài liệu',
                $outline['blocks'] ?? [],
                (string) ($outline['subtitle'] ?? '')
            );

        $dir = __DIR__ . self::STORAGE;
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $fileBase = Security::safeSegment($title, 'tai-lieu');
        $fileName = sprintf('%s_%s.%s', $fileBase, date('Ymd_His'), $kind);
        $path = $dir . '/' . $fileName;

        if (file_put_contents($path, $binary) === false) {
            throw new RuntimeException('Không ghi được tệp vào storage/ai/generated.');
        }
        @chmod($path, 0644);

        $id = Database::insert('ai_generated', [
            'conversation_id' => $conversationId > 0 ? $conversationId : null,
            'kind'            => $kind,
            'title'           => mb_substr($title, 0, 200),
            'theme'           => $theme,
            'file_name'       => $fileName,
            'size_bytes'      => strlen($binary),
            'outline_json'    => json_encode($outline, JSON_UNESCAPED_UNICODE),
        ]);

        return [
            'id'        => $id,
            'kind'      => $kind,
            'title'     => $title,
            'theme'     => $theme,
            'file_name' => $fileName,
            'size'      => strlen($binary),
            'outline'   => $outline,
        ];
    }

    /* =========================================================
       Gọi LLM lấy outline
       ========================================================= */

    private function askOutline(ChatProvider $provider, string $model, string $kind, string $prompt, string $extra): array
    {
        $system = $kind === 'pptx'
            ? $this->pptxPrompt()
            : $this->docxPrompt();

        $user = $prompt;
        if ($extra !== '') {
            $user .= "\n\n=== TƯ LIỆU THAM KHẢO ===\n" . $extra;
        }

        $messages = [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user',   'content' => $user],
        ];

        $raw = '';
        try {
            $res = $provider->chat($model, $messages, ['temperature' => 0.5, 'max_tokens' => 4000]);
            $raw = (string) $res['content'];
        } catch (Throwable $th) {
            // Không gọi được model -> dựng outline tối thiểu từ chính yêu cầu
            return $this->fallbackOutline($kind, $prompt);
        }

        $outline = $this->parseJson($raw);
        if ($outline !== null) {
            return $this->normalize($kind, $outline, $prompt);
        }

        // Thử lại 1 lần với yêu cầu "chỉ trả JSON"
        try {
            $messages[] = ['role' => 'assistant', 'content' => $raw];
            $messages[] = ['role' => 'user', 'content' => 'Câu trả lời trên không phải JSON hợp lệ. '
                . 'Hãy trả lại CHỈ một object JSON đúng schema, không thêm chữ nào khác.'];
            $res = $provider->chat($model, $messages, ['temperature' => 0.1, 'max_tokens' => 4000]);
            $outline = $this->parseJson((string) $res['content']);
            if ($outline !== null) {
                return $this->normalize($kind, $outline, $prompt);
            }
        } catch (Throwable) {
            // bỏ qua, dùng fallback
        }

        return $this->fallbackOutline($kind, $prompt, $raw);
    }

    /** Bóc JSON khỏi câu trả lời (model hay bọc trong ```json ... ```). */
    private function parseJson(string $raw): ?array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        // Bỏ khối code fence
        if (preg_match('~```(?:json)?\s*(.+?)```~s', $raw, $m)) {
            $raw = trim($m[1]);
        }

        // Lấy từ dấu { đầu tiên tới } cuối cùng
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $raw = substr($raw, $start, $end - $start + 1);
        }

        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    /** Bảo đảm outline có đủ trường builder cần. */
    private function normalize(string $kind, array $outline, string $prompt): array
    {
        if ($kind === 'pptx') {
            $slides = [];
            foreach ((array) ($outline['slides'] ?? []) as $s) {
                if (!is_array($s)) {
                    continue;
                }
                $layout = (string) ($s['layout'] ?? 'content');
                if (!in_array($layout, ['cover', 'section', 'content', 'quote', 'stats', 'image'], true)) {
                    $layout = 'content';
                }
                $slide = [
                    'layout'   => $layout,
                    'title'    => mb_substr((string) ($s['title'] ?? ''), 0, 160),
                    'subtitle' => mb_substr((string) ($s['subtitle'] ?? ''), 0, 200),
                    'text'     => mb_substr((string) ($s['text'] ?? ''), 0, 600),
                    'bullets'  => array_slice(array_map(
                        static fn($b): string => mb_substr((string) $b, 0, 300),
                        (array) ($s['bullets'] ?? [])
                    ), 0, 8),
                    'stats'    => array_slice((array) ($s['stats'] ?? []), 0, 3),
                ];
                // Bỏ bullet rỗng
                $slide['bullets'] = array_values(array_filter($slide['bullets'], static fn($b) => trim($b) !== ''));
                $slides[] = $slide;
            }

            if (!$slides) {
                return $this->fallbackOutline('pptx', $prompt);
            }
            // Slide đầu luôn là cover nếu chưa có
            if (($slides[0]['layout'] ?? '') !== 'cover') {
                array_unshift($slides, [
                    'layout' => 'cover',
                    'title' => (string) ($outline['title'] ?? $prompt),
                    'subtitle' => (string) ($outline['subtitle'] ?? ''),
                    'bullets' => [], 'text' => '', 'stats' => [],
                ]);
            }
            return [
                'title'    => mb_substr((string) ($outline['title'] ?? $slides[0]['title'] ?? 'Bài trình bày'), 0, 160),
                'subtitle' => mb_substr((string) ($outline['subtitle'] ?? ''), 0, 200),
                'slides'   => array_slice($slides, 0, 30),
            ];
        }

        // docx
        $blocks = [];
        foreach ((array) ($outline['blocks'] ?? []) as $b) {
            if (!is_array($b)) {
                continue;
            }
            $type = (string) ($b['type'] ?? 'p');
            if (!in_array($type, ['h1', 'h2', 'h3', 'p', 'bullet', 'number', 'quote', 'code', 'table', 'pagebreak'], true)) {
                $type = 'p';
            }
            $block = ['type' => $type];
            if ($type === 'table') {
                $rows = [];
                foreach ((array) ($b['rows'] ?? []) as $row) {
                    $rows[] = array_map(static fn($c): string => (string) $c, (array) $row);
                }
                $block['rows'] = $rows;
            } else {
                $block['text'] = (string) ($b['text'] ?? '');
            }
            $blocks[] = $block;
        }

        if (!$blocks) {
            return $this->fallbackOutline('docx', $prompt);
        }

        return [
            'title'    => mb_substr((string) ($outline['title'] ?? $prompt), 0, 160),
            'subtitle' => mb_substr((string) ($outline['subtitle'] ?? ''), 0, 200),
            'blocks'   => array_slice($blocks, 0, 200),
        ];
    }

    /**
     * Outline dự phòng khi model lỗi: vẫn tạo được tệp có nội dung thay vì báo lỗi.
     * Nếu có $rawText (model trả văn bản nhưng không phải JSON) thì dùng luôn văn bản đó.
     */
    private function fallbackOutline(string $kind, string $prompt, string $rawText = ''): array
    {
        $lines = [];
        if (trim($rawText) !== '') {
            $lines = array_values(array_filter(
                array_map('trim', preg_split('~\r?\n~', $rawText) ?: []),
                static fn(string $l): bool => $l !== ''
            ));
        }

        if ($kind === 'pptx') {
            $slides = [
                ['layout' => 'cover', 'title' => mb_substr($prompt, 0, 120), 'subtitle' => 'Tạo bởi trợ lý AI',
                 'bullets' => [], 'text' => '', 'stats' => []],
            ];
            // Gom nội dung model trả thành slide 5 bullet
            $chunks = $lines ? array_chunk($lines, 5) : [];
            foreach (array_slice($chunks, 0, 10) as $i => $chunk) {
                $slides[] = [
                    'layout'  => 'content',
                    'title'   => 'Nội dung ' . ($i + 1),
                    'bullets' => $chunk,
                    'subtitle' => '', 'text' => '', 'stats' => [],
                ];
            }
            if (count($slides) === 1) {
                $slides[] = [
                    'layout' => 'content', 'title' => 'Nội dung',
                    'bullets' => ['Chưa lấy được nội dung từ model.', 'Hãy thử lại hoặc kiểm tra model trong Cài đặt.'],
                    'subtitle' => '', 'text' => '', 'stats' => [],
                ];
            }
            return ['title' => $prompt, 'subtitle' => '', 'slides' => $slides];
        }

        $blocks = [['type' => 'h1', 'text' => $prompt]];
        if ($lines) {
            foreach (array_slice($lines, 0, 80) as $line) {
                $blocks[] = ['type' => 'p', 'text' => $line];
            }
        } else {
            $blocks[] = ['type' => 'p', 'text' => 'Chưa lấy được nội dung từ model. Hãy thử lại.'];
        }
        return ['title' => mb_substr($prompt, 0, 120), 'subtitle' => '', 'blocks' => $blocks];
    }

    /* =========================================================
       Prompt
       ========================================================= */

    private function pptxPrompt(): string
    {
        return <<<'TXT'
Bạn là chuyên gia thiết kế bài trình bày cho giáo viên Việt Nam.
Hãy tạo dàn ý slide từ yêu cầu của người dùng.

CHỈ trả về một object JSON, không kèm giải thích. Schema:

{
  "title": "Tiêu đề bộ slide",
  "subtitle": "Phụ đề ngắn",
  "slides": [
    { "layout": "cover",   "title": "...", "subtitle": "..." },
    { "layout": "section", "title": "Tên mục", "subtitle": "Mô tả ngắn" },
    { "layout": "content", "title": "Tiêu đề slide", "bullets": ["ý 1", "ý 2", "ý 3"] },
    { "layout": "stats",   "title": "Số liệu", "stats": [{"value":"96%","label":"Tỉ lệ đạt"}] },
    { "layout": "quote",   "text": "Câu trích dẫn", "subtitle": "Tác giả" },
    { "layout": "image",   "title": "Sơ đồ", "text": "Mô tả hình cần chèn" }
  ]
}

Quy tắc:
- Slide đầu tiên luôn là "cover".
- Mỗi bullet dưới 90 ký tự, tối đa 5 bullet mỗi slide nội dung.
- Dùng "section" để chia chương, "stats" khi có số liệu, "quote" khi có phát biểu.
- Tổng 8–14 slide cho một bài giảng; 5–8 slide nếu yêu cầu ngắn.
- Nội dung tiếng Việt, ngắn gọn, đúng chuyên môn sư phạm.
- Không dùng markdown trong bullet.
TXT;
    }

    private function docxPrompt(): string
    {
        return <<<'TXT'
Bạn là trợ lý soạn thảo văn bản cho giáo viên Việt Nam.
Hãy tạo dàn ý tài liệu từ yêu cầu của người dùng.

CHỈ trả về một object JSON, không kèm giải thích. Schema:

{
  "title": "Tiêu đề tài liệu",
  "subtitle": "Dòng phụ (người soạn, ngày)",
  "blocks": [
    { "type": "h1",     "text": "Chương / mục lớn" },
    { "type": "h2",     "text": "Mục con" },
    { "type": "p",      "text": "Đoạn văn. Có thể dùng **đậm** và *nghiêng*." },
    { "type": "bullet", "text": "Gạch đầu dòng" },
    { "type": "number", "text": "Mục đánh số" },
    { "type": "quote",  "text": "Trích dẫn hoặc lưu ý" },
    { "type": "code",   "text": "print('xin chào')" },
    { "type": "table",  "rows": [["Cột 1","Cột 2"],["A","B"]] },
    { "type": "pagebreak" }
  ]
}

Quy tắc:
- Mở đầu bằng "h1" cho tiêu đề chính.
- Đoạn văn đủ ý, 2–4 câu; tránh câu cụt.
- Dùng bảng khi có dữ liệu so sánh; dùng code khi có ví dụ lập trình.
- Văn phong sư phạm, trang trọng, tiếng Việt có dấu.
- Độ dài tuỳ yêu cầu; nếu không nói rõ thì khoảng 600–1000 từ.
TXT;
    }
}
