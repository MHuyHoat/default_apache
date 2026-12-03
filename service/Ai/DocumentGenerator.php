<?php

require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../helpers/Security.php';
require_once __DIR__ . '/AiManager.php';
require_once __DIR__ . '/DocxBuilder.php';
require_once __DIR__ . '/PptxBuilder.php';
require_once __DIR__ . '/Theme.php';
require_once __DIR__ . '/SlideImageService.php';

/**
 * Sinh Word / PowerPoint từ yêu cầu tiếng Việt.
 *
 * Luồng thiết kế 3 bước (giống Gamma/Canva):
 *   1. outline()   — AI đề xuất kịch bản: mỗi slide có tiêu đề, ý chính, gợi ý
 *                    hình ảnh (từ khoá tiếng Anh) và layout phù hợp.
 *   2. Người dùng xem, yêu cầu chỉnh sửa → revise() sửa đúng phần được yêu cầu.
 *   3. Người dùng xác nhận → buildFromOutline() tìm ảnh cho từng slide rồi dựng
 *                    tệp .pptx/.docx thật.
 *
 * Nếu LLM trả JSON hỏng, tự sửa một lần rồi lùi về outline dự phòng để không
 * bao giờ trả về tệp rỗng cho người dùng.
 */
class DocumentGenerator
{
    private const STORAGE = '/var/www/root/storage/ai/generated';

    /** Layout hợp lệ cho slide — dùng chung với PptxBuilder và JS. */
    public const LAYOUTS = [
        'cover', 'image', 'content', 'split', 'stats', 'cards', 'steps',
        'gallery', 'compare', 'timeline', 'agenda', 'section', 'quote', 'closing',
        'portrait', 'photo-cards',
    ];

    private AiManager $ai;

    public function __construct(?AiManager $ai = null)
    {
        $this->ai = $ai ?? new AiManager();
    }

    /* =========================================================
       Bước 1 — dàn ý
       ========================================================= */

    /**
     * Sinh dàn ý (chưa tạo tệp). Dùng cho chế độ xem trước & duyệt kịch bản.
     *
     * @return array{title:string,subtitle:string,slides?:array,blocks?:array}
     */
    public function outline(string $kind, string $prompt, string $extraContext = '', array $opts = []): array
    {
        $kind = $kind === 'pptx' ? 'pptx' : 'docx';
        $scope = $this->ai->forScope('admin');

        $outline = $this->ask($scope['provider'], $scope['model'], $kind, $prompt, $extraContext, $opts);
        return $this->normalize($kind, $outline, $prompt);
    }

    /** Giữ tên cũ để code/route hiện tại không vỡ. */
    public function outlineOnly(string $kind, string $prompt, string $extraContext = ''): array
    {
        return $this->outline($kind, $prompt, $extraContext);
    }

    /* =========================================================
       Bước 2 — sửa kịch bản theo yêu cầu
       ========================================================= */

    /**
     * Sửa dàn ý theo yêu cầu của người dùng ("thêm slide về chi phí", "bớt chữ"…).
     *
     * Gửi lại toàn bộ outline hiện tại kèm yêu cầu và bắt model trả JSON đã sửa,
     * nhờ vậy nó chỉ đổi phần cần đổi và giữ nguyên phần còn lại.
     */
    public function revise(string $kind, array $outline, string $instruction, string $extraContext = ''): array
    {
        $kind = $kind === 'pptx' ? 'pptx' : 'docx';
        $scope = $this->ai->forScope('admin');

        $system = $kind === 'pptx' ? $this->pptxPrompt() : $this->docxPrompt();
        $system .= "\n\nBẠN ĐANG SỬA MỘT KỊCH BẢN ĐÃ CÓ. Chỉ thay đổi đúng phần người dùng yêu cầu, "
            . 'giữ nguyên các slide/khối khác. Trả về TOÀN BỘ JSON đã sửa, đúng schema.';

        $user = "KỊCH BẢN HIỆN TẠI:\n" . json_encode($outline, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            . "\n\nYÊU CẦU CHỈNH SỬA:\n" . $instruction;
        if ($extraContext !== '') {
            $user .= "\n\n=== TƯ LIỆU THAM KHẢO ===\n" . $extraContext;
        }

        $messages = [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user',   'content' => $user],
        ];

        try {
            $res = $scope['provider']->chat($scope['model'], $messages, ['temperature' => 0.35, 'max_tokens' => 6000]);
            $parsed = $this->parseJson((string) $res['content']);
        } catch (Throwable) {
            $parsed = null;
        }

        // Model lỗi/trả rác → giữ nguyên kịch bản cũ thay vì làm mất nội dung
        if ($parsed === null) {
            return $this->normalize($kind, $outline, 'Kịch bản');
        }

        // Nếu model trả JSON rỗng/hỏng cấu trúc thì vẫn giữ bản cũ
        if ($kind === 'pptx' && empty($parsed['slides'])) {
            return $this->normalize($kind, $outline, 'Kịch bản');
        }
        if ($kind === 'docx' && empty($parsed['blocks'])) {
            return $this->normalize($kind, $outline, 'Kịch bản');
        }

        return $this->normalize($kind, $parsed, 'Kịch bản');
    }

    /* =========================================================
       Bước 3 — dựng tệp
       ========================================================= */

    /**
     * Sinh tài liệu hoàn chỉnh trong một lần gọi (dùng cho API không stream).
     *
     * @return array{id:int,kind:string,title:string,theme:string,file_name:string,size:int,outline:array}
     */
    public function generate(
        string $kind,
        string $prompt,
        string $theme = 'midnight',
        int $conversationId = 0,
        string $extraContext = ''
    ): array {
        $outline = $this->outline($kind, $prompt, $extraContext);
        $built = $this->buildFromOutline($kind, $outline, $theme, $conversationId, $prompt);
        $built['outline'] = $outline;
        return $built;
    }

    /**
     * Dựng tệp từ outline có sẵn (đã có thể được người dùng chỉnh sửa).
     *
     * @param array $opts ['images'=>bool, 'on_progress'=>callable(int,array):void]
     * @return array{id:int,kind:string,title:string,theme:string,file_name:string,size:int,outline:array}
     */
    public function buildFromOutline(
        string $kind,
        array $outline,
        string $theme = 'midnight',
        int $conversationId = 0,
        string $promptFallback = '',
        array $opts = []
    ): array {
        $kind  = $kind === 'pptx' ? 'pptx' : 'docx';
        $theme = array_key_exists($theme, Theme::all()) ? $theme : 'midnight';

        // Chuẩn hoá lại: người dùng có thể đã sửa tay trên giao diện
        $outline = $this->normalize($kind, $outline, $promptFallback !== '' ? $promptFallback : 'Tài liệu');
        $title   = (string) ($outline['title'] ?? 'Tai lieu');

        if ($kind === 'pptx') {
            $outline = $this->attachImages($outline, $opts);
        }

        $binary = $kind === 'pptx'
            ? (new PptxBuilder($theme, $this->brandName()))->build($outline['slides'] ?? [])
            : (new DocxBuilder($theme))->build(
                $outline['title'] ?? 'Tài liệu',
                $outline['blocks'] ?? [],
                (string) ($outline['subtitle'] ?? '')
            );

        $dir = self::STORAGE;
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

    /**
     * Tìm ảnh cho từng slide dựa trên "image_query" do AI đề xuất.
     * Ảnh lỗi/không tìm được thì bỏ trống — layout tự vẽ nền gradient thay thế.
     * Tất cả ảnh được tải song song nên thời gian ~ ảnh chậm nhất.
     */
    private function attachImages(array $outline, array $opts): array
    {
        $wantImages = ($opts['images'] ?? true) !== false;
        $onProgress = $opts['on_progress'] ?? null;
        $total = count($outline['slides']);

        if (!$wantImages) {
            foreach ($outline['slides'] as $i => $s) {
                $outline['slides'][$i]['image_file'] = '';
            }
            if ($onProgress) {
                $onProgress($total, $total);
            }
            return $outline;
        }

        $service = new SlideImageService();
        $deckQuery = trim((string) ($outline['image_query'] ?? '')) ?: (string) ($outline['title'] ?? '');

        // Gom yêu cầu ảnh: khoá "i" cho ảnh chính, "i-1..i-3" cho layout gallery
        $requests = [];
        foreach ($outline['slides'] as $i => $slide) {
            $layout = (string) ($slide['layout'] ?? 'content');
            $needsImage = in_array($layout,
                ['cover', 'image', 'split', 'gallery', 'section', 'quote', 'closing', 'portrait', 'photo-cards'],
                true);
            $query = trim((string) ($slide['image_query'] ?? ''));

            if (!$needsImage && $query === '') {
                continue;
            }
            if ($query === '') {
                $query = $deckQuery;
            }

            if ($layout === 'gallery') {
                foreach ([1, 2, 3] as $k) {
                    $q = trim((string) ($slide['image_query' . $k] ?? ''));
                    $requests[$i . '-' . $k] = $q !== '' ? $q : $query . ', ' . ($k === 1 ? 'detail' : ($k === 2 ? 'wide' : 'people'));
                }
            } elseif ($layout === 'photo-cards') {
                foreach ([1, 2, 3] as $k) {
                    $q = trim((string) ($slide['cards'][$k - 1]['image_query'] ?? ''));
                    $requests[$i . '-' . $k] = $q !== '' ? $q : $query;
                }
            } else {
                $requests[(string) $i] = $query;
            }
        }

        $files = $requests ? $service->findMany($requests, $deckQuery, $onProgress) : [];
        if ($onProgress && !$requests) {
            $onProgress($total, $total);
        }

        foreach ($outline['slides'] as $i => $slide) {
            $layout = (string) ($slide['layout'] ?? 'content');
            if (isset($files[(string) $i])) {
                $outline['slides'][$i]['image_file'] = $files[(string) $i];
            } else {
                $outline['slides'][$i]['image_file'] = '';
            }

            if ($layout === 'gallery') {
                foreach ([1, 2, 3] as $k) {
                    $f = $files[$i . '-' . $k] ?? '';
                    $outline['slides'][$i]['image_file' . $k] = $f;
                    if (isset($outline['slides'][$i]['items'][$k - 1]) && is_array($outline['slides'][$i]['items'][$k - 1])) {
                        $outline['slides'][$i]['items'][$k - 1]['image_file'] = $f;
                    }
                }
                $outline['slides'][$i]['image_file'] = $outline['slides'][$i]['image_file1'] ?? '';
            } elseif ($layout === 'photo-cards') {
                foreach ([1, 2, 3] as $k) {
                    $f = $files[$i . '-' . $k] ?? '';
                    $outline['slides'][$i]['image_file' . $k] = $f;
                    if (isset($outline['slides'][$i]['cards'][$k - 1])) {
                        $outline['slides'][$i]['cards'][$k - 1]['image_file'] = $f;
                    }
                }
                $outline['slides'][$i]['image_file'] = $outline['slides'][$i]['image_file1'] ?? '';
            }
        }

        return $outline;
    }

    /** Tên hiển thị trên footer slide — lấy từ cài đặt site, có fallback. */
    private function brandName(): string
    {
        $name = (string) (Database::setting('site_owner', '') ?: Database::setting('site_name', '') ?: '');
        return $name !== '' ? $name : 'Mai Huy Hoạt';
    }

    private function slugToQuery(string $text): string
    {
        $text = trim($text);
        return $text !== '' ? $text : 'modern education technology';
    }

    /* =========================================================
       Gọi LLM lấy outline
       ========================================================= */

    private function ask(
        ChatProvider $provider,
        string $model,
        string $kind,
        string $prompt,
        string $extra,
        array $opts = []
    ): array {
        $system = $kind === 'pptx' ? $this->pptxPrompt() : $this->docxPrompt();

        if (!empty($opts['slides'])) {
            $system .= "\n\nSố lượng slide mong muốn: khoảng " . (int) $opts['slides'] . ' slide.';
        }
        if (!empty($opts['audience'])) {
            $system .= "\nĐối tượng người xem: " . (string) $opts['audience'] . '.';
        }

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
            $res = $provider->chat($model, $messages, ['temperature' => 0.55, 'max_tokens' => 6000]);
            $raw = (string) $res['content'];
        } catch (Throwable) {
            // Không gọi được model -> dựng outline tối thiểu từ chính yêu cầu
            return $this->fallbackOutline($kind, $prompt);
        }

        $outline = $this->parseJson($raw);
        if ($outline !== null) {
            return $outline;
        }

        // Thử lại 1 lần với yêu cầu "chỉ trả JSON"
        try {
            $messages[] = ['role' => 'assistant', 'content' => $raw];
            $messages[] = ['role' => 'user', 'content' => 'Câu trả lời trên không phải JSON hợp lệ. '
                . 'Hãy trả lại CHỈ một object JSON đúng schema, không thêm chữ nào khác.'];
            $res = $provider->chat($model, $messages, ['temperature' => 0.1, 'max_tokens' => 6000]);
            $outline = $this->parseJson((string) $res['content']);
            if ($outline !== null) {
                return $outline;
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
            return $this->normalizeSlides($outline, $prompt);
        }
        return $this->normalizeBlocks($outline, $prompt);
    }

    private function normalizeSlides(array $outline, string $prompt): array
    {
        $slides = [];
        $sectionNo = 0;

        foreach ((array) ($outline['slides'] ?? []) as $s) {
            if (!is_array($s)) {
                continue;
            }
            $layout = strtolower(trim((string) ($s['layout'] ?? 'content')));
            // Nhận cả tên cũ/na ná để không mất nội dung khi model đặt tên khác
            $alias = [
                'title' => 'cover', 'intro' => 'cover', 'bullet' => 'content', 'bullets' => 'content',
                'list' => 'content', 'twocolumn' => 'split', 'two-column' => 'split',
                'card' => 'cards', 'stat' => 'stats', 'step' => 'steps', 'photo' => 'image',
                'picture' => 'image', 'fullimage' => 'image', 'gallery3' => 'gallery',
                'comparison' => 'compare', 'table' => 'compare', 'roadmap' => 'timeline',
                'toc' => 'agenda', 'outline' => 'agenda', 'divider' => 'section',
                'end' => 'closing', 'thanks' => 'closing', 'thankyou' => 'closing',
                'photocards' => 'photo-cards', 'photo_cards' => 'photo-cards',
                'imagecards' => 'photo-cards', 'profile' => 'portrait', 'bio' => 'portrait',
                'about' => 'portrait', 'person' => 'portrait',
            ];
            $layout = $alias[$layout] ?? $layout;
            if (!in_array($layout, self::LAYOUTS, true)) {
                $layout = 'content';
            }
            if ($layout === 'section') {
                $sectionNo++;
            }

            $slide = [
                'layout'      => $layout,
                'title'       => mb_substr((string) ($s['title'] ?? ''), 0, 160),
                'subtitle'    => mb_substr((string) ($s['subtitle'] ?? $s['caption'] ?? ''), 0, 260),
                'text'        => mb_substr((string) ($s['text'] ?? $s['body'] ?? ''), 0, 800),
                'bullets'     => array_slice(array_map(
                    static fn($b): string => mb_substr(trim((string) (is_array($b) ? ($b['text'] ?? '') : $b)), 0, 320),
                    (array) ($s['bullets'] ?? $s['points'] ?? [])
                ), 0, 8),
                'stats'       => $this->normalizeStats($s['stats'] ?? []),
                'cards'       => $this->normalizeCards($s['cards'] ?? []),
                'steps'       => $this->normalizeSteps($s['steps'] ?? $s['items'] ?? []),
                'items'       => $this->normalizeCards($s['items'] ?? []),
                'image_query' => mb_substr(trim((string) ($s['image_query'] ?? $s['image'] ?? $s['visual'] ?? '')), 0, 200),
                'code'        => $this->looksLikeCode((string) ($s['text'] ?? '')),
                'image_side'  => $this->normalizeSide((string) ($s['image_side'] ?? $s['image_position'] ?? '')),
                '_section_no' => $sectionNo,
            ];

            // Từ khoá cho từng ảnh của layout gallery
            foreach ([1, 2, 3] as $k) {
                $q = trim((string) ($s['image_query' . $k] ?? ''));
                if ($q !== '') {
                    $slide['image_query' . $k] = mb_substr($q, 0, 200);
                }
            }

            $slide['bullets'] = array_values(array_filter($slide['bullets'], static fn($b) => trim((string) $b) !== ''));

            // Bỏ slide hoàn toàn rỗng (model đôi khi trả slide trống)
            $empty = $slide['title'] === '' && $slide['text'] === '' && !$slide['bullets']
                && !$slide['stats'] && !$slide['cards'] && !$slide['items'] && $slide['subtitle'] === '';
            if ($empty) {
                continue;
            }

            $slides[] = $slide;
        }

        if (!$slides) {
            return $this->fallbackOutline('pptx', $prompt);
        }

        // Slide đầu luôn là cover
        if (($slides[0]['layout'] ?? '') !== 'cover') {
            array_unshift($slides, [
                'layout' => 'cover',
                'title' => (string) ($outline['title'] ?? $prompt),
                'subtitle' => (string) ($outline['subtitle'] ?? ''),
                'bullets' => [], 'text' => '', 'stats' => [], 'cards' => [], 'steps' => [],
                'items' => [], 'image_query' => (string) ($outline['image_query'] ?? ''),
                '_section_no' => 0,
            ]);
        }

        return [
            'title'       => mb_substr((string) ($outline['title'] ?? $slides[0]['title'] ?? 'Bài trình bày'), 0, 160),
            'subtitle'    => mb_substr((string) ($outline['subtitle'] ?? ''), 0, 260),
            'image_query' => mb_substr(trim((string) ($outline['image_query'] ?? '')), 0, 200),
            'slides'      => array_slice($slides, 0, 40),
        ];
    }

    private function normalizeBlocks(array $outline, string $prompt): array
    {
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
            'subtitle' => mb_substr((string) ($outline['subtitle'] ?? ''), 0, 260),
            'blocks'   => array_slice($blocks, 0, 200),
        ];
    }

    /** Kiểm tra giá trị image_side có hợp lệ, trả '' nếu không để builder tự chọn. */
    private function normalizeSide(string $side): string
    {
        $side = strtolower(trim($side));
        $alias = [
            'background' => 'full', 'bg' => 'full', 'cover' => 'full', 'photo' => 'right',
            'panel-right' => 'right', 'panel-left' => 'left', 'horizontal' => 'top',
            'round' => 'circle', 'avatar' => 'circle', 'portrait' => 'circle',
        ];
        $side = $alias[$side] ?? $side;
        return in_array($side, ['full', 'right', 'left', 'top', 'bottom', 'circle'], true) ? $side : '';
    }

    /** Đoán xem $text có phải mã nguồn (để vẽ khối code thay vì đoạn văn). */
    private function looksLikeCode(string $text): bool
    {
        $text = trim($text);
        if ($text === '') {
            return false;
        }
        // Nhiều dòng + có dấu hiệu cú pháp
        if (str_contains($text, "\n")) {
            return (bool) preg_match('~[=(){}\[\]:;]|\b(for|while|if|def|print|return|import)\b~i', $text);
        }
        return (bool) preg_match('~^(\s*)(for|while|if|def|class|import|print)\b.*[=():]~i', $text);
    }

    private function normalizeStats(mixed $raw): array
    {
        $out = [];
        foreach (array_slice((array) $raw, 0, 4) as $st) {
            if (is_array($st)) {
                $value = trim((string) ($st['value'] ?? $st['number'] ?? ''));
                $label = trim((string) ($st['label'] ?? $st['text'] ?? ''));
            } else {
                $value = trim((string) $st);
                $label = '';
            }
            if ($value === '' && $label === '') {
                continue;
            }
            $out[] = ['value' => mb_substr($value, 0, 40), 'label' => mb_substr($label, 0, 140)];
        }
        return $out;
    }

    private function normalizeCards(mixed $raw): array
    {
        $out = [];
        foreach (array_slice((array) $raw, 0, 4) as $card) {
            if (is_array($card)) {
                $title = trim((string) ($card['title'] ?? $card['caption'] ?? ''));
                $text  = trim((string) ($card['text'] ?? $card['desc'] ?? $card['description'] ?? ''));
            } else {
                $title = '';
                $text  = trim((string) $card);
            }
            if ($title === '' && $text === '') {
                continue;
            }
            $out[] = [
                'title'       => mb_substr($title, 0, 120),
                'text'        => mb_substr($text, 0, 320),
                'caption'     => mb_substr($title !== '' ? $title : $text, 0, 120),
                'image_query' => mb_substr(trim((string) (is_array($card) ? ($card['image_query'] ?? '') : '')), 0, 200),
            ];
        }
        return $out;
    }

    private function normalizeSteps(mixed $raw): array
    {
        $out = [];
        foreach (array_slice((array) $raw, 0, 6) as $step) {
            if (is_array($step)) {
                $text = trim((string) ($step['text'] ?? $step['title'] ?? ''));
                $desc = trim((string) ($step['desc'] ?? $step['description'] ?? ''));
                $when = trim((string) ($step['when'] ?? $step['time'] ?? ''));
            } else {
                $text = trim((string) $step);
                $desc = '';
                $when = '';
            }
            if ($text === '') {
                continue;
            }
            $out[] = [
                'text' => mb_substr($text, 0, 200),
                'desc' => mb_substr($desc, 0, 240),
                'when' => mb_substr($when, 0, 60),
            ];
        }
        return $out;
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
                 'bullets' => [], 'text' => '', 'stats' => [], 'cards' => [], 'steps' => [], 'items' => [],
                 'image_query' => '', '_section_no' => 0],
            ];
            $chunks = $lines ? array_chunk($lines, 5) : [];
            foreach (array_slice($chunks, 0, 10) as $i => $chunk) {
                $slides[] = [
                    'layout'  => $i % 3 === 0 ? 'image' : 'content',
                    'title'   => 'Nội dung ' . ($i + 1),
                    'bullets' => $chunk,
                    'subtitle' => '', 'text' => '', 'stats' => [], 'cards' => [], 'steps' => [],
                    'items' => [], 'image_query' => '', '_section_no' => 0,
                ];
            }
            if (count($slides) === 1) {
                $slides[] = [
                    'layout' => 'content', 'title' => 'Nội dung',
                    'bullets' => ['Chưa lấy được nội dung từ model.', 'Hãy thử lại hoặc kiểm tra model trong Cài đặt.'],
                    'subtitle' => '', 'text' => '', 'stats' => [], 'cards' => [], 'steps' => [],
                    'items' => [], 'image_query' => '', '_section_no' => 0,
                ];
            }
            return ['title' => $prompt, 'subtitle' => '', 'image_query' => '', 'slides' => $slides];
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
Bạn là giám đốc sáng tạo của một studio thiết kế slide cao cấp (chuẩn Canva/Gamma),
làm việc cho một giáo viên Tin học Việt Nam.

Nhiệm vụ: từ yêu cầu của người dùng, viết KỊCH BẢN slide hoàn chỉnh.
Kịch bản phải kể được một câu chuyện mạch lạc, mỗi slide một ý, câu ngắn, động từ mạnh.

CHỈ trả về một object JSON, không kèm giải thích, không bọc markdown.

Schema:
{
  "title": "Tiêu đề bộ slide",
  "subtitle": "Phụ đề ngắn (1 dòng)",
  "image_query": "từ khoá tiếng Anh cho ảnh bìa",
  "slides": [ ... ]
}

Mỗi slide có dạng:
{
  "layout": "cover|image|content|split|stats|cards|steps|gallery|compare|timeline|agenda|section|quote|closing",
  "title": "Tiêu đề slide",
  "subtitle": "Phụ đề / chú thích (có thể bỏ)",
  "bullets": ["ý 1", "ý 2"],
  "text": "đoạn văn / mã nguồn ngắn (dùng cho quote và content)","
  "stats":   [{"value":"96%","label":"Tỉ lệ chính xác"}],
  "cards":   [{"title":"Tên thẻ","text":"Mô tả 1–2 câu","image_query":"(chỉ layout photo-cards) ảnh cho thẻ này"}],
  "steps":   [{"text":"Việc cần làm","desc":"Chi tiết","when":"Tuần 1"}],
  "items":   [{"text":"Dòng mục lục"}],
  "image_query": "từ khoá tiếng Anh cho ảnh của slide này",
  "image_side": "full|right|left|top|bottom|circle"
}

QUY TẮC CHỌN LAYOUT (rất quan trọng để slide đẹp):
- Slide 1 luôn "cover". Slide cuối luôn "closing".
- Dùng "image" khi nội dung có thể minh hoạ bằng ảnh THẬT nhìn thấy được (lớp học,
  thiết bị, con người, văn phòng, sản phẩm, thiên nhiên). Đây là layout đẹp nhất —
  dùng cho ~1/3 số slide.
- TUYỆT ĐỐI không dùng "image"/"split"/"gallery" cho slide về mã nguồn, cú pháp,
  thuật toán, biến, hàm, vòng lặp, cấu trúc dữ liệu: không có ảnh thật nào đúng
  nghĩa. Những slide đó dùng "content" (mã nguồn đặt trong "text", bullets là
  giải thích) hoặc "steps"/"cards".
- "content" cho slide nhiều ý cần đọc (cũng là layout cho slide mã nguồn);
  "split" khi muốn ảnh bên trái và chữ bên phải.
- "stats" khi có 2–4 con số biết nói. "cards" khi có đúng 3 ý song song.
- "steps" cho quy trình tuần tự (tối đa 5 bước). "timeline" cho mốc thời gian.
- "compare" cho đối chiếu trước/sau, ưu/nhược điểm (đúng 2 thẻ).
- "gallery" khi 3 hình ảnh minh hoạ cùng một ý (kèm image_query1/2/3).
- "photo-cards" khi có đúng 3 ý và mỗi ý nên có ảnh riêng (3 thẻ ảnh trên, chữ dưới).
  Đặt từ khoá ảnh cho từng thẻ trong cards[].image_query. Dùng cho slide giới thiệu
  sản phẩm/dự án/địa điểm.
- "portrait" khi giới thiệu một NGƯỜI: ảnh chân dung lớn bên trái, tên + mô tả bên
  phải. Đặt image_query là ảnh chân dung ("smiling teacher portrait office lighting").
- "agenda" cho slide mục lục (3–5 mục). "section" cho chuyển chương.
- "quote" cho một câu phát biểu đáng nhớ (dùng "text", không dùng bullets).
- Tránh 2 slide liên tiếp cùng layout "content".

QUY TẮC NỘI DUNG:
- Mỗi bullet dưới 95 ký tự, tối đa 4 bullet mỗi slide. Ưu tiên ít chữ, nhiều hình.
- Bullet là cụm danh từ/hành động, KHÔNG viết đoạn văn dài, KHÔNG dùng markdown.
- Có thể bọc **từ khoá** trong tiêu đề/bullet để tô màu nhấn (tối đa 1 cụm mỗi dòng).
- Tiếng Việt có dấu, đúng chính tả, giọng sư phạm nhưng không khô khan.
- 8–14 slide; nếu người dùng nói ngắn thì 5–8 slide.

QUY TẮC ĐẶT ẢNH (image_side) — bạn là người thiết kế, hãy chọn cho hợp nội dung:
- "right": ảnh panel bên phải, chữ bên trái. Mặc định, dùng nhiều nhất.
- "left": ảnh panel bên trái, chữ bên phải. Đổi sang khi slide trước đã dùng "right"
  để bộ slide có nhịp trái–phải, không lặp một kiểu.
- "full": ảnh phủ toàn slide, chữ đè. Chỉ dùng cho slide mở đầu một ý lớn hoặc
  câu chốt cảm xúc — tối đa 2 slide trong cả bộ.
- "top": ảnh dải trên, chữ chia 2 cột phía dưới. Hợp khi có 4 ý ngắn.
- "bottom": ảnh dải dưới, chữ phía trên. Hợp cho slide kết một mục.
- "circle": ảnh tròn có viền nhấn, chữ bên trái. Hợp cho slide giới thiệu
  một NGƯỜI hoặc một sản phẩm cụ thể.
Không đặt "full" cho 2 slide liền nhau. Bỏ trống thì hệ thống tự dùng "right".

QUY TẮC ẢNH (image_query):
- Luôn viết bằng TIẾNG ANH, 3–8 từ, mô tả một CẢNH CHỤP ĐƯỢC bằng máy ảnh.
- Phải có danh từ cụ thể: người, vật, nơi chốn. Ví dụ tốt:
  "students coding on laptops in bright classroom", "teacher pointing at whiteboard",
  "warehouse worker scanning barcode with handheld scanner".
- KHÔNG dùng từ trừu tượng ("success", "future", "logic", "algorithm", "loop",
  "python", "code", "data") vì kho ảnh sẽ trả về ảnh vô nghĩa.
- Không tên riêng, không chữ/số trong ảnh, không logo.
- Mỗi slide một image_query riêng; slide "stats"/"steps"/"agenda"/"timeline"/
  "compare" có thể bỏ trống.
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
