<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../service/Ai/AiManager.php';
require_once __DIR__ . '/../service/Ai/DocumentExtractor.php';
require_once __DIR__ . '/../service/Ai/DocumentGenerator.php';
require_once __DIR__ . '/../service/Ai/Theme.php';
require_once __DIR__ . '/../service/Ai/SlideImageService.php';
require_once __DIR__ . '/../service/RagService.php';
require_once __DIR__ . '/../service/OllamaClient.php';

/**
 * Trợ lý AI — hai phạm vi tách biệt.
 *
 * PUBLIC (học sinh, không cần đăng nhập):
 *   /api/ai/widget/*   widget nổi ở góc dưới, CHỈ trả lời từ kho tài liệu (RAG).
 *                      Không cho tạo tài liệu, không gọi API ngoài.
 *
 * ADMIN (giáo viên, đã đăng nhập):
 *   /admin/ai/chat     giao diện chat kiểu Gemini: chọn provider (Ollama/DeepSeek),
 *                      gửi kèm tệp, ghi âm, tạo Word/PowerPoint, xem trước.
 *   /api/ai/admin/*    các endpoint tương ứng.
 */
class AiChatController extends Controller
{
    private AiManager $ai;
    private OllamaClient $ollama;
    /**
     * Thư mục lưu tệp — dùng đường dẫn TUYỆT ĐỐI, không dùng __DIR__ . '/../..'.
     *
     * Apache chạy với ProtectSystem=full: realpath() KHÔNG đi qua '..' để thoát
     * khỏi thư mục làm việc, nên '/var/www/root/controller/../../storage/x'
     * trả về false và mọi tệp đều 404. Phải dùng đường dẫn chuẩn hoá sẵn.
     */
    private const UPLOAD_DIR   = '/var/www/root/storage/ai/uploads';
    private const GENERATED_DIR = '/var/www/root/storage/ai/generated';
    private const IMAGE_DIR    = '/var/www/root/storage/ai/images';

    public function __construct()
    {
        $this->ai = new AiManager();
        $this->ollama = new OllamaClient();
    }

    /* =========================================================
       PUBLIC — widget RAG cho học sinh
       ========================================================= */

    /** Cấu hình widget để JS biết có bật hay không. */
    public function widgetConfig(): void
    {
        $enabled = Database::setting('ai_public_enabled', '1') === '1';
        $scope = $this->ai->forScope('public');

        $this->json([
            'enabled'     => $enabled && $scope['provider']->available(),
            'provider'    => $scope['provider_id'],
            'model'       => $scope['model'],
            'ragOnly'     => true,
            'ratePerHour' => (int) (Database::setting('ai_public_rate', '20') ?: 20),
        ]);
    }

    /**
     * POST /api/ai/widget/ask — chỉ RAG, không lưu lịch sử dài, không tạo tệp.
     * Chống lạm dụng bằng rate limit theo session + IP.
     */
    public function widgetAsk(): void
    {
        if (Database::setting('ai_public_enabled', '1') !== '1') {
            $this->json(['success' => false, 'error' => 'Trợ lý AI đang tạm tắt.'], 503);
        }

        $data = $this->input();
        $question = trim((string) ($data['message'] ?? ''));
        if ($question === '') {
            $this->json(['success' => false, 'error' => 'Bạn chưa nhập câu hỏi.'], 422);
        }
        if (mb_strlen($question) > 800) {
            $this->json(['success' => false, 'error' => 'Câu hỏi quá dài (tối đa 800 ký tự).'], 422);
        }

        // Giới hạn số câu hỏi / giờ cho mỗi phiên
        $limit = (int) (Database::setting('ai_public_rate', '20') ?: 20);
        $bucket = $_SESSION['ai_public_bucket'] ?? ['start' => time(), 'count' => 0];
        if (time() - (int) $bucket['start'] > 3600) {
            $bucket = ['start' => time(), 'count' => 0];
        }
        if ((int) $bucket['count'] >= $limit) {
            $this->json([
                'success' => false,
                'error'   => "Bạn đã hỏi $limit câu trong 1 giờ. Vui lòng thử lại sau.",
            ], 429);
        }
        $bucket['count'] = (int) $bucket['count'] + 1;
        $_SESSION['ai_public_bucket'] = $bucket;

        $scope = $this->ai->forScope('public');
        $provider = $scope['provider'];

        if (!$provider->available()) {
            $this->json(['success' => false, 'error' => 'Trợ lý AI đang bảo trì. Vui lòng quay lại sau.'], 503);
        }

        // RAG: lấy ngữ cảnh từ kho tài liệu đã nạp
        $rag = new RagService($this->ollama);
        $built = $rag->buildPrompt($question, false, 5);
        $sources = $built['sources'];

        $messages = [
            ['role' => 'system', 'content' => $built['prompt']],
            ['role' => 'user',   'content' => $question],
        ];

        // Hội thoại ngắn trong session để hỏi tiếp được
        $history = $_SESSION['ai_public_history'] ?? [];
        if ($history) {
            // Chèn lịch sử ngắn trước câu hỏi hiện tại (tối đa 4 lượt)
            $messages = [['role' => 'system', 'content' => $built['prompt']]];
            foreach (array_slice($history, -8) as $turn) {
                $messages[] = $turn;
            }
            $messages[] = ['role' => 'user', 'content' => $question];
        }

        try {
            $result = $provider->chat($scope['model'], $messages, ['temperature' => 0.3, 'max_tokens' => 800]);
        } catch (Throwable $th) {
            $this->json(['success' => false, 'error' => 'Không gọi được máy chủ AI: ' . $th->getMessage()], 502);
        }

        $history[] = ['role' => 'user', 'content' => $question];
        $history[] = ['role' => 'assistant', 'content' => $result['content']];
        $_SESSION['ai_public_history'] = array_slice($history, -16);

        $this->json([
            'success' => true,
            'content' => $result['content'],
            'sources' => array_map(static fn(array $s): array => [
                'title'      => $s['title'],
                'similarity' => round((float) $s['similarity'], 3),
            ], $sources),
            'remaining' => max(0, $limit - $bucket['count']),
        ]);
    }

    /** POST /api/ai/widget/reset — xoá ngữ cảnh phiên. */
    public function widgetReset(): void
    {
        unset($_SESSION['ai_public_history']);
        $this->json(['success' => true]);
    }

    /* =========================================================
       ADMIN — giao diện chat
       ========================================================= */

    public function adminChat(): void
    {
        Security::requireTeacher();

        $providers = [];
        foreach ($this->ai->all() as $id => $p) {
            $providers[$id] = [
                'id'        => $id,
                'label'     => $p->label(),
                'available' => $p->available(),
                'models'    => $p->models(),
            ];
        }

        $scope = $this->ai->forScope('admin');

        $this->view('admin/ai_chat', [
            'nav'        => 'ai_chat',
            'title'      => 'Trợ lý AI',
            'providers'  => $providers,
            'scope'      => $scope,
            'themes'     => Theme::all(),
            'defaultTheme' => (string) (Database::setting('ai_slide_theme', 'midnight') ?: 'midnight'),
            'imagesEnabled' => Database::setting('ai_slide_image_ai', '1') === '1',
            'brand'      => (string) (Database::setting('site_owner', '') ?: 'Mai Huy Hoạt'),
            'ragEnabled' => $this->ai->ragEnabled(),
            'graphEnabled' => $this->ai->graphEnabled(),
            'conversations' => Database::all(
                "SELECT c.*, (SELECT COUNT(*) FROM ai_messages m WHERE m.conversation_id = c.id) AS msg_count
                 FROM ai_conversations c WHERE c.scope = 'admin'
                 ORDER BY c.updated_at DESC LIMIT 30"
            ),
            'generated' => Database::all(
                'SELECT * FROM ai_generated ORDER BY id DESC LIMIT 10'
            ),
            'attachmentsEnabled' => true,
        ], 'admin_layout');
    }

    /**
     * POST /api/ai/admin/stream — chat có stream (SSE).
     *
     * Body JSON: {message, provider, model, conversation_id?, use_rag, use_graph,
     *             attachment_ids:[], temperature}
     * Trả về text/event-stream gồm các sự kiện:
     *   meta   — id hội thoại + tài liệu tham chiếu
     *   delta  — từng đoạn văn bản
     *   done   — token, thời gian, chi phí
     *   error  — lỗi
     */
    public function adminStream(): void
    {
        if (!Security::isTeacher()) {
            $this->sse(['type' => 'error', 'message' => 'Chưa đăng nhập giáo viên.']);
            return;
        }

        $data = $this->input();
        $message = trim((string) ($data['message'] ?? ''));
        if ($message === '') {
            $this->sse(['type' => 'error', 'message' => 'Bạn chưa nhập nội dung.']);
            return;
        }

        $providerId = (string) ($data['provider'] ?? 'ollama');
        $provider   = $this->ai->provider($providerId);
        if (!$provider->available()) {
            $this->sse(['type' => 'error', 'message' => $provider->label() . ' chưa sẵn sàng.']);
            return;
        }

        $model = (string) ($data['model'] ?? '');
        if ($model === '') {
            $model = $this->ai->forScope('admin')['model'];
        }

        $conversationId = (int) ($data['conversation_id'] ?? 0);
        if ($conversationId <= 0) {
            $conversationId = Database::insert('ai_conversations', [
                'title'   => mb_substr($message, 0, 80),
                'model'   => $model,
                'scope'   => 'admin',
                'provider'=> $providerId,
                'user_id' => (int) (Security::user()['id'] ?? 0),
            ]);
        }

        // ---- Tệp đính kèm => ngữ cảnh ----
        $attachmentIds = array_map('intval', (array) ($data['attachment_ids'] ?? []));
        $attachContext = '';
        $attachList = [];
        foreach ($attachmentIds as $aid) {
            $row = Database::one('SELECT * FROM ai_attachments WHERE id = ?', [$aid]);
            if (!$row) {
                continue;
            }
            $attachList[] = ['id' => (int) $row['id'], 'name' => (string) $row['file_name']];
            if ((string) $row['extracted_text'] !== '') {
                $attachContext .= "\n\n=== TỆP: " . $row['file_name'] . " ===\n" . $row['extracted_text'];
            }
        }

        // ---- RAG ----
        $sources = [];
        $system = 'Bạn là trợ lý công việc cho giáo viên Tin học Mai Huy Hoạt. '
            . 'Trả lời bằng tiếng Việt, ngắn gọn, có cấu trúc, dùng markdown khi hữu ích.';

        if (!empty($data['use_rag']) && $this->ai->ragEnabled()) {
            try {
                $rag = new RagService($this->ollama);
                $built = $rag->buildPrompt($message, !empty($data['use_graph']) && $this->ai->graphEnabled(), 6);
                $system = $built['prompt'];
                $sources = $built['sources'];
            } catch (Throwable) {
                // RAG lỗi không chặn chat
            }
        }

        if ($attachContext !== '') {
            $system .= "\n\nNgười dùng gửi kèm tệp. Hãy dùng nội dung dưới đây để trả lời; "
                . "nếu tệp không liên quan thì nói rõ.\n" . $attachContext;
        }

        // ---- Lịch sử ----
        $history = Database::all(
            "SELECT role, content FROM ai_messages
             WHERE conversation_id = ? AND role IN ('user','assistant')
             ORDER BY id DESC LIMIT 12",
            [$conversationId]
        );
        $messages = [['role' => 'system', 'content' => $system]];
        foreach (array_reverse($history) as $turn) {
            $messages[] = ['role' => $turn['role'], 'content' => $turn['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        // Lưu câu hỏi trước khi stream để không mất nếu client ngắt
        $userMsgId = Database::insert('ai_messages', [
            'conversation_id' => $conversationId,
            'role'            => 'user',
            'content'         => $message,
            'model'           => $model,
            'sources'         => json_encode(array_map(
                static fn(array $s): array => ['title' => $s['title'], 'similarity' => round((float) $s['similarity'], 3)],
                $sources
            ), JSON_UNESCAPED_UNICODE),
        ]);

        // Gắn tệp vào câu hỏi này
        foreach ($attachmentIds as $aid) {
            Database::update('ai_attachments', $aid, ['message_id' => $userMsgId]);
        }

        $this->sse([
            'type'            => 'meta',
            'conversation_id' => $conversationId,
            'message_id'      => $userMsgId,
            'sources'         => array_map(static fn(array $s): array => [
                'title' => $s['title'], 'similarity' => round((float) $s['similarity'], 3),
            ], $sources),
            'attachments'     => $attachList,
        ], false);   // false = không kết thúc response, còn stream tiếp

        $accumulated = '';
        try {
            $result = $provider->stream(
                $model,
                $messages,
                ['temperature' => (float) ($data['temperature'] ?? 0.5)],
                function (string $chunk) use (&$accumulated): void {
                    $accumulated .= $chunk;
                    $this->sse(['type' => 'delta', 'text' => $chunk], false);
                }
            );
        } catch (Throwable $th) {
            $this->sse(['type' => 'error', 'message' => $th->getMessage()]);
            return;
        }

        $content = $result['content'] !== '' ? $result['content'] : $accumulated;

        $rag = new RagService($this->ollama);
        $usage = $rag->recordUsage(
            $conversationId,
            'assistant',
            $content,
            $model,
            (int) $result['prompt_tokens'],
            (int) $result['output_tokens'],
            (int) $result['duration_ms'],
            $sources
        );

        Database::query('UPDATE ai_conversations SET updated_at = now(), model = ?, provider = ? WHERE id = ?',
            [$model, $providerId, $conversationId]);

        $this->sse([
            'type'          => 'done',
            'conversation_id' => $conversationId,
            'content'       => $content,
            'model'         => $result['model'],
            'tokens'        => $usage['total_tokens'],
            'cost_usd'      => $usage['cost_usd'],
            'duration_ms'   => $result['duration_ms'],
        ]);
    }

    /** GET /api/ai/admin/conversation/{id} — lịch sử hội thoại admin. */
    public function adminConversation(array $params = []): void
    {
        if (!Security::isTeacher()) {
            $this->json(['success' => false, 'error' => 'Chưa đăng nhập.'], 403);
        }
        $id = (int) ($params['id'] ?? 0);
        $conv = Database::one("SELECT * FROM ai_conversations WHERE id = ? AND scope = 'admin'", [$id]);
        if (!$conv) {
            $this->json(['success' => false, 'error' => 'Không tìm thấy hội thoại.'], 404);
        }

        $messages = Database::all(
            'SELECT id, role, content, model, total_tokens, cost_usd, duration_ms, sources, created_at
             FROM ai_messages WHERE conversation_id = ? ORDER BY id ASC',
            [$id]
        );
        foreach ($messages as &$m) {
            $m['sources'] = json_decode((string) $m['sources'], true) ?: [];
            $m['attachments'] = Database::all(
                'SELECT id, file_name, ext, size_bytes, page_count FROM ai_attachments WHERE message_id = ?',
                [(int) $m['id']]
            );
        }

        $this->json(['success' => true, 'conversation' => $conv, 'messages' => $messages]);
    }

    /** POST /api/ai/admin/conversation/delete */
    public function adminDeleteConversation(): void
    {
        if (!Security::isTeacher()) {
            $this->json(['success' => false], 403);
        }
        $id = (int) ($this->input()['id'] ?? 0);
        if ($id > 0) {
            Database::query("DELETE FROM ai_conversations WHERE id = ? AND scope = 'admin'", [$id]);
        }
        $this->json(['success' => true]);
    }

    /* ---------------- Tệp đính kèm ---------------- */

    /**
     * POST /api/ai/admin/upload (multipart: file[])
     * Trích văn bản ngay khi nhận để chat dùng được luôn.
     */
    public function adminUpload(): void
    {
        if (!Security::isTeacher()) {
            $this->json(['success' => false, 'error' => 'Chưa đăng nhập.'], 403);
        }
        $token = $_POST['_csrf'] ?? '';
        if (!is_string($token) || !hash_equals(Security::csrfToken(), $token)) {
            $this->json(['success' => false, 'error' => 'Phiên làm việc hết hạn, tải lại trang.'], 419);
        }

        $files = $_FILES['files'] ?? $_FILES['file'] ?? null;
        if (!is_array($files)) {
            $this->json(['success' => false, 'error' => 'Không nhận được tệp.'], 400);
        }

        $allowed = [
            'pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'odt', 'odp', 'ods',
            'txt', 'md', 'csv', 'json', 'xml', 'yml', 'yaml', 'html',
            'py', 'js', 'php', 'java', 'cpp', 'c', 'sql',
            'png', 'jpg', 'jpeg', 'gif', 'webp',
        ];
        $maxSize = 25 * 1024 * 1024;

        $dir = self::UPLOAD_DIR;
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            $this->json(['success' => false, 'error' => 'Không tạo được thư mục lưu tệp.'], 500);
        }

        $extractor = new DocumentExtractor();
        $saved = [];
        $errors = [];

        // Chuẩn hoá mảng nhiều tệp
        $count = is_array($files['name']) ? count($files['name']) : 1;
        for ($i = 0; $i < $count; $i++) {
            $name = is_array($files['name']) ? (string) $files['name'][$i] : (string) $files['name'];
            $tmp  = is_array($files['tmp_name']) ? (string) $files['tmp_name'][$i] : (string) $files['tmp_name'];
            $size = is_array($files['size']) ? (int) $files['size'][$i] : (int) $files['size'];
            $err  = is_array($files['error']) ? (int) $files['error'][$i] : (int) $files['error'];

            if ($err !== UPLOAD_ERR_OK) {
                $errors[] = $name . ': lỗi tải lên (' . $err . ')';
                continue;
            }
            if ($size > $maxSize) {
                $errors[] = $name . ': quá 25MB';
                continue;
            }
            $ext = Security::extOf($name);
            if (!in_array($ext, $allowed, true)) {
                $errors[] = $name . ': định dạng .' . $ext . ' chưa hỗ trợ';
                continue;
            }

            $stored = sprintf('%s_%s.%s', date('Ymd_His'), bin2hex(random_bytes(5)), $ext);
            $target = $dir . '/' . $stored;
            if (!move_uploaded_file($tmp, $target)) {
                $errors[] = $name . ': không lưu được';
                continue;
            }
            @chmod($target, 0644);

            $extracted = $extractor->extract($target, $name);

            $id = Database::insert('ai_attachments', [
                'file_name'      => mb_substr($name, 0, 200),
                'stored_name'    => $stored,
                'ext'            => $ext,
                'mime'           => (string) ($files['type'][$i] ?? ''),
                'size_bytes'     => filesize($target),
                'extracted_text' => $extracted['text'],
                'page_count'     => (int) $extracted['pages'],
                'status'         => $extracted['text'] !== '' ? 'ready' : ($extracted['warning'] === 'image' ? 'image' : 'empty'),
                'error'          => $extracted['warning'] === 'image' ? '' : $extracted['warning'],
            ]);

            $saved[] = [
                'id'      => $id,
                'name'    => $name,
                'ext'     => $ext,
                'size'    => filesize($target),
                'pages'   => (int) $extracted['pages'],
                'chars'   => mb_strlen($extracted['text']),
                'status'  => $extracted['text'] !== '' ? 'ready' : ($extracted['warning'] === 'image' ? 'image' : 'empty'),
                'warning' => $extracted['warning'] === 'image' ? '' : $extracted['warning'],
            ];
        }

        $this->json(['success' => $saved !== [], 'files' => $saved, 'errors' => $errors]);
    }

    /** GET /api/ai/admin/attachment/{id} — tải tệp gốc. */
    public function adminAttachment(array $params = []): void
    {
        if (!Security::isTeacher()) {
            http_response_code(403);
            exit('Chưa đăng nhập');
        }
        $row = Database::one('SELECT * FROM ai_attachments WHERE id = ?', [(int) ($params['id'] ?? 0)]);
        if (!$row) {
            http_response_code(404);
            exit('Không tìm thấy tệp');
        }
        $path = Security::resolveInside(self::UPLOAD_DIR, (string) $row['stored_name']);
        if ($path === null || !is_file($path)) {
            http_response_code(404);
            exit('Không tìm thấy tệp');
        }

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: ' . self::disposition('attachment', basename((string) $row['file_name'])));
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    /* ---------------- Duyệt kịch bản slide (3 bước) ---------------- */

    /**
     * POST /api/ai/admin/slide/outline — bước 1: chỉ soạn kịch bản, KHÔNG tạo tệp.
     *
     * Body: {kind, prompt, theme, conversation_id, attachment_ids[], slides?, audience?}
     * Trả:  {success, outline:{title,subtitle,slides[]}, theme, layouts}
     */
    public function adminSlideOutline(): void
    {
        if (!Security::isTeacher()) {
            $this->json(['success' => false, 'error' => 'Chưa đăng nhập.'], 403);
        }
        $data = $this->input();
        $token = (string) ($data['_csrf'] ?? '');
        if (!hash_equals(Security::csrfToken(), $token)) {
            $this->json(['success' => false, 'error' => 'Phiên làm việc hết hạn.'], 419);
        }

        $kind   = (string) ($data['kind'] ?? 'pptx') === 'docx' ? 'docx' : 'pptx';
        $prompt = trim((string) ($data['prompt'] ?? ''));
        if ($prompt === '') {
            $this->json(['success' => false, 'error' => 'Chưa có nội dung yêu cầu.'], 422);
        }

        $extra = $this->attachmentContext($data);
        $opts  = [
            'slides'   => (int) ($data['slides'] ?? 0),
            'audience' => trim((string) ($data['audience'] ?? '')),
        ];

        try {
            $outline = (new DocumentGenerator($this->ai))->outline($kind, $prompt, $extra, $opts);
        } catch (Throwable $th) {
            $this->json(['success' => false, 'error' => $th->getMessage()], 500);
        }

        $this->json([
            'success' => true,
            'kind'    => $kind,
            'outline' => $outline,
            'layouts' => DocumentGenerator::LAYOUTS,
        ]);
    }

    /**
     * POST /api/ai/admin/slide/revise — bước 2: sửa kịch bản theo yêu cầu.
     *
     * Body: {kind, outline, instruction, attachment_ids[]}
     * Trả:  {success, outline, changed:bool}
     */
    public function adminSlideRevise(): void
    {
        if (!Security::isTeacher()) {
            $this->json(['success' => false, 'error' => 'Chưa đăng nhập.'], 403);
        }
        $data = $this->input();
        $token = (string) ($data['_csrf'] ?? '');
        if (!hash_equals(Security::csrfToken(), $token)) {
            $this->json(['success' => false, 'error' => 'Phiên làm việc hết hạn.'], 419);
        }

        $kind        = (string) ($data['kind'] ?? 'pptx') === 'docx' ? 'docx' : 'pptx';
        $outline     = (array) ($data['outline'] ?? []);
        $instruction = trim((string) ($data['instruction'] ?? ''));

        if (!$outline) {
            $this->json(['success' => false, 'error' => 'Chưa có kịch bản để sửa.'], 422);
        }
        if ($instruction === '') {
            $this->json(['success' => false, 'error' => 'Chưa nhập yêu cầu chỉnh sửa.'], 422);
        }

        $before = json_encode($outline, JSON_UNESCAPED_UNICODE);
        try {
            $next = (new DocumentGenerator($this->ai))
                ->revise($kind, $outline, $instruction, $this->attachmentContext($data));
        } catch (Throwable $th) {
            $this->json(['success' => false, 'error' => $th->getMessage()], 500);
        }

        $this->json([
            'success' => true,
            'outline' => $next,
            'changed' => json_encode($next, JSON_UNESCAPED_UNICODE) !== $before,
        ]);
    }

    /**
     * POST /api/ai/admin/slide/render — bước 3: tìm ảnh cho từng slide rồi dựng tệp.
     *
     * Body: {kind, outline, theme, conversation_id, images:bool}
     * SSE:  image (i/total) → stage → done
     */
    public function adminSlideRender(): void
    {
        if (!Security::isTeacher()) {
            $this->sse(['type' => 'error', 'message' => 'Chưa đăng nhập.']);
            return;
        }
        $data  = $this->input();
        $token = (string) ($data['_csrf'] ?? '');
        if (!hash_equals(Security::csrfToken(), $token)) {
            $this->sse(['type' => 'error', 'message' => 'Phiên làm việc hết hạn.']);
            return;
        }

        $kind    = (string) ($data['kind'] ?? 'pptx') === 'docx' ? 'docx' : 'pptx';
        $outline = (array) ($data['outline'] ?? []);
        $theme   = (string) ($data['theme'] ?? 'midnight');
        $convId  = (int) ($data['conversation_id'] ?? 0);
        $images  = !isset($data['images']) || $data['images'] !== false;

        if (!$outline) {
            $this->sse(['type' => 'error', 'message' => 'Chưa có kịch bản để dựng tệp.']);
            return;
        }

        $title = (string) ($outline['title'] ?? 'Tài liệu');

        $this->sse([
            'type'    => 'stage',
            'stage'   => 'images',
            'message' => $images ? 'Đang tìm ảnh phù hợp cho từng slide…' : 'Đang chuẩn bị dựng tệp…',
        ], false);

        // findMany() có thể gọi không tham số (khi ảnh đã cache) nên cho mặc định.
        $emit = function (int $done = 0, int $total = 0) use ($images, $outline): void {
            if (!$images) {
                return;
            }
            if ($total <= 0) {
                $total = count((array) ($outline['slides'] ?? []));
            }
            $slideNo = max(0, $done - 1);
            $this->sse([
                'type'    => 'image',
                'index'   => $slideNo,
                'total'   => $total,
                'percent' => $total > 0 ? (int) round($done / $total * 100) : 0,
                'message' => "Đang tạo ảnh cho slide " . min($done, $total) . "/{$total}…",
            ], false);
        };

        try {
            $generator = new DocumentGenerator($this->ai);
            $result = $generator->buildFromOutline($kind, $outline, $theme, $convId, $title, [
                'images'      => $images,
                'on_progress' => $emit,
            ]);
        } catch (Throwable $th) {
            $this->sse(['type' => 'error', 'message' => $th->getMessage()]);
            return;
        }

        $built = (array) ($result['outline'] ?? $outline);
        if ($kind === 'pptx') {
            $built['slides'] = array_map(static function (array $s): array {
                if (!empty($s['image_file'])) {
                    $s['image_url'] = SlideImageService::url((string) $s['image_file']);
                }
                foreach ([1, 2, 3] as $k) {
                    if (!empty($s['image_file' . $k])) {
                        $s['image_url' . $k] = SlideImageService::url((string) $s['image_file' . $k]);
                    }
                }
                return $s;
            }, (array) ($built['slides'] ?? []));
        }

        $this->sse([
            'type'     => 'done',
            'id'       => $result['id'],
            'kind'     => $result['kind'],
            'title'    => $result['title'],
            'theme'    => $result['theme'],
            'size'     => $result['size'],
            'download' => '/admin/ai/file/' . $result['id'],
            'preview'  => '/admin/ai/preview/' . $result['id'],
            'outline'  => $built,
        ]);
    }

    /** GET /admin/ai/image/{file} — phục vụ ảnh do AI tìm/sinh cho slide. */
    public function adminImage(array $params = []): void
    {
        if (!Security::isTeacher()) {
            http_response_code(403);
            exit('Chưa đăng nhập');
        }
        $file = (string) ($params['file'] ?? '');
        $path = SlideImageService::path($file);
        if ($path === null) {
            http_response_code(404);
            exit('Không tìm thấy ảnh');
        }
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=604800');
        readfile($path);
        exit;
    }

    /** Gom nội dung các tệp đính kèm thành ngữ cảnh văn bản cho LLM. */
    private function attachmentContext(array $data, int $maxChars = 60000): string
    {
        $extra = '';
        foreach (array_map('intval', (array) ($data['attachment_ids'] ?? [])) as $aid) {
            $row = Database::one('SELECT * FROM ai_attachments WHERE id = ?', [$aid]);
            if (!$row || (string) $row['extracted_text'] === '') {
                continue;
            }
            $extra .= "\n\n=== " . $row['file_name'] . " ===\n" . $row['extracted_text'];
            if (mb_strlen($extra) > $maxChars) {
                $extra = mb_substr($extra, 0, $maxChars) . '\n…(lược bớt)';
                break;
            }
        }
        return $extra;
    }

    /* ---------------- Tạo Word / PowerPoint ---------------- */

    /** POST /api/ai/admin/generate — {kind:'docx'|'pptx', prompt, theme, conversation_id} */
    public function adminGenerate(): void
    {
        if (!Security::isTeacher()) {
            $this->json(['success' => false, 'error' => 'Chưa đăng nhập.'], 403);
        }
        $token = $this->input()['_csrf'] ?? '';
        if (!is_string($token) || !hash_equals(Security::csrfToken(), $token)) {
            $this->json(['success' => false, 'error' => 'Phiên làm việc hết hạn.'], 419);
        }

        $data   = $this->input();
        $kind   = (string) ($data['kind'] ?? 'pptx');
        $prompt = trim((string) ($data['prompt'] ?? ''));
        $theme  = (string) ($data['theme'] ?? 'aurora');
        $convId = (int) ($data['conversation_id'] ?? 0);

        if ($prompt === '') {
            $this->json(['success' => false, 'error' => 'Chưa có nội dung yêu cầu.'], 422);
        }

        // Ngữ cảnh từ tệp đính kèm (nếu có)
        $extra = '';
        foreach (array_map('intval', (array) ($data['attachment_ids'] ?? [])) as $aid) {
            $row = Database::one('SELECT * FROM ai_attachments WHERE id = ?', [$aid]);
            if ($row && (string) $row['extracted_text'] !== '') {
                $extra .= "\n\n=== " . $row['file_name'] . " ===\n" . $row['extracted_text'];
            }
        }

        try {
            $result = (new DocumentGenerator($this->ai))
                ->generate($kind, $prompt, $theme, $convId, $extra);
        } catch (Throwable $th) {
            $this->json(['success' => false, 'error' => $th->getMessage()], 500);
        }

        $this->json([
            'success'    => true,
            'id'         => $result['id'],
            'kind'       => $result['kind'],
            'title'      => $result['title'],
            'theme'      => $result['theme'],
            'file_name'  => $result['file_name'],
            'size'       => $result['size'],
            'download'   => '/admin/ai/file/' . $result['id'],
            'preview'    => '/admin/ai/preview/' . $result['id'],
            'outline'    => $result['outline'],
        ]);
    }

    /**
     * POST /api/ai/admin/generate-stream — tạo tài liệu và đẩy tiến trình qua SSE.
     *
     * Khác với adminGenerate (chờ xong mới trả), endpoint này gửi sự kiện:
     *   stage  — đang ở bước nào ("Đang đọc tệp…", "AI soạn dàn ý…")
     *   slide  — từng slide xuất hiện dần để xem trước ngay trong chat
     *   done   — thông tin tệp đã tạo + link tải
     *   error  — lỗi
     */
    public function adminGenerateStream(): void
    {
        if (!Security::isTeacher()) {
            $this->sse(['type' => 'error', 'message' => 'Chưa đăng nhập.']);
            return;
        }

        $data = $this->input();
        $token = (string) ($data['_csrf'] ?? '');
        if (!hash_equals(Security::csrfToken(), $token)) {
            $this->sse(['type' => 'error', 'message' => 'Phiên làm việc hết hạn.']);
            return;
        }

        $kind   = (string) ($data['kind'] ?? 'pptx') === 'docx' ? 'docx' : 'pptx';
        $prompt = trim((string) ($data['prompt'] ?? ''));
        $theme  = (string) ($data['theme'] ?? 'aurora');
        $convId = (int) ($data['conversation_id'] ?? 0);

        if ($prompt === '') {
            $this->sse(['type' => 'error', 'message' => 'Chưa có nội dung yêu cầu.']);
            return;
        }

        // Ngữ cảnh từ tệp đính kèm
        $extra = '';
        $fileCount = 0;
        foreach (array_map('intval', (array) ($data['attachment_ids'] ?? [])) as $aid) {
            $row = Database::one('SELECT * FROM ai_attachments WHERE id = ?', [$aid]);
            if ($row && (string) $row['extracted_text'] !== '') {
                $extra .= "\n\n=== " . $row['file_name'] . " ===\n" . $row['extracted_text'];
                $fileCount++;
            }
        }

        $this->sse([
            'type'    => 'stage',
            'stage'   => 'reading',
            'message' => $fileCount > 0
                ? "Đang đọc {$fileCount} tệp đính kèm…"
                : 'Đang chuẩn bị nội dung…',
        ], false);

        $this->sse([
            'type'    => 'stage',
            'stage'   => 'outline',
            'message' => 'AI đang soạn dàn ý' . ($kind === 'pptx' ? ' slide' : ' văn bản') . '…',
        ], false);

        try {
            $generator = new DocumentGenerator($this->ai);
            // Lấy outline trước để phát dần từng slide
            $outline = $generator->outlineOnly($kind, $prompt, $extra);

            if ($kind === 'pptx') {
                $slides = (array) ($outline['slides'] ?? []);
                $total = count($slides);
                foreach ($slides as $i => $slide) {
                    $this->sse([
                        'type'  => 'slide',
                        'index' => $i,
                        'total' => $total,
                        'slide' => $slide,
                    ], false);
                    usleep(70000); // nhịp nhỏ để người dùng thấy tiến trình
                }
            } else {
                $blocks = (array) ($outline['blocks'] ?? []);
                $this->sse([
                    'type'   => 'doc',
                    'total'  => count($blocks),
                    'blocks' => array_slice($blocks, 0, 60),
                ], false);
            }

            $this->sse([
                'type'    => 'stage',
                'stage'   => 'building',
                'message' => 'Đang dựng tệp ' . ($kind === 'pptx' ? 'PowerPoint' : 'Word') . '…',
            ], false);

            $result = $generator->buildFromOutline($kind, $outline, $theme, $convId, $prompt);

            $this->sse([
                'type'      => 'done',
                'id'        => $result['id'],
                'kind'      => $result['kind'],
                'title'     => $result['title'],
                'size'      => $result['size'],
                'download'  => '/admin/ai/file/' . $result['id'],
                'preview'   => '/admin/ai/preview/' . $result['id'],
                'outline'   => $outline,
            ]);
        } catch (Throwable $th) {
            $this->sse(['type' => 'error', 'message' => $th->getMessage()]);
        }
    }

    /**
     * POST /api/ai/admin/generate-save — lưu lại sau khi người dùng sửa outline.
     * Cho phép chỉnh trực tiếp nội dung slide rồi xuất tệp mới.
     */
    public function adminGenerateSave(): void
    {
        if (!Security::isTeacher()) {
            $this->json(['success' => false, 'error' => 'Chưa đăng nhập.'], 403);
        }
        $data = $this->input();
        $token = (string) ($data['_csrf'] ?? '');
        if (!hash_equals(Security::csrfToken(), $token)) {
            $this->json(['success' => false, 'error' => 'Phiên làm việc hết hạn.'], 419);
        }

        $kind    = (string) ($data['kind'] ?? 'pptx') === 'docx' ? 'docx' : 'pptx';
        $theme   = (string) ($data['theme'] ?? 'aurora');
        $outline = (array) ($data['outline'] ?? []);
        $convId  = (int) ($data['conversation_id'] ?? 0);
        $title   = mb_substr((string) ($data['title'] ?? 'Tài liệu'), 0, 160);

        if (!$outline) {
            $this->json(['success' => false, 'error' => 'Không có nội dung để lưu.'], 422);
        }

        try {
            $result = (new DocumentGenerator($this->ai))
                ->buildFromOutline($kind, $outline, $theme, $convId, $title);
        } catch (Throwable $th) {
            $this->json(['success' => false, 'error' => $th->getMessage()], 500);
        }

        $this->json([
            'success'  => true,
            'id'       => $result['id'],
            'title'    => $result['title'],
            'size'     => $result['size'],
            'download' => '/admin/ai/file/' . $result['id'],
            'preview'  => '/admin/ai/preview/' . $result['id'],
        ]);
    }

    /** GET /admin/ai/file/{id} — tải tệp đã tạo. */
    public function adminFile(array $params = []): void
    {
        Security::requireTeacher();
        $row = Database::one('SELECT * FROM ai_generated WHERE id = ?', [(int) ($params['id'] ?? 0)]);
        if (!$row) {
            http_response_code(404);
            exit('Không tìm thấy tệp');
        }
        $path = Security::resolveInside(self::GENERATED_DIR, (string) $row['file_name']);
        if ($path === null || !is_file($path)) {
            http_response_code(404);
            exit('Không tìm thấy tệp');
        }

        // Tên tệp phải được mã hoá theo RFC 5987: header HTTP chỉ cho phép ASCII,
        // đặt thẳng tiếng Việt vào filename="..." sẽ làm PHP 500.
        $downloadName = basename((string) $row['title']) . '.' . $row['kind'];

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: ' . self::disposition('attachment', $downloadName));
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    /**
     * Tạo header Content-Disposition an toàn cho tên tệp có dấu.
     * Dùng cả filename= (ASCII fallback) và filename*= (UTF-8, RFC 5987).
     */
    public static function disposition(string $type, string $name): string
    {
        $ascii = preg_replace('~[^\x20-\x7E]~', '_', $name) ?? 'file';
        $ascii = str_replace(['"', '\\'], '', $ascii);
        return sprintf(
            '%s; filename="%s"; filename*=UTF-8\'\'%s',
            $type,
            $ascii !== '' ? $ascii : 'file',
            rawurlencode($name)
        );
    }

    /** GET /admin/ai/preview/{id} — xem trước outline dạng slide/trang. */
    public function adminPreview(array $params = []): void
    {
        Security::requireTeacher();
        $row = Database::one('SELECT * FROM ai_generated WHERE id = ?', [(int) ($params['id'] ?? 0)]);
        if (!$row) {
            http_response_code(404);
            exit('Không tìm thấy tài liệu');
        }

        $outline = json_decode((string) $row['outline_json'], true) ?: [];

        $this->view('admin/ai_preview', [
            'nav'     => 'ai_chat',
            'title'   => 'Xem trước: ' . $row['title'],
            'doc'     => $row,
            'outline' => $outline,
            'theme'   => Theme::get((string) $row['theme']),
        ], 'admin_layout');
    }

    /** POST /api/ai/admin/settings — lưu provider/model cho từng phạm vi. */
    public function adminSaveAiSettings(): void
    {
        if (!Security::isTeacher()) {
            $this->json(['success' => false], 403);
        }
        $token = $_POST['_csrf'] ?? '';
        if (!is_string($token) || !hash_equals(Security::csrfToken(), $token)) {
            $this->json(['success' => false, 'error' => 'CSRF không hợp lệ.'], 419);
        }

        $pairs = [];
        foreach ([
            'ai_admin_provider', 'ai_admin_model',
            'ai_public_provider', 'ai_public_model',
            'deepseek_base_url', 'deepseek_model', 'deepseek_api_key',
            'ai_public_enabled', 'ai_public_rate',
            'ai_rag_enabled', 'ai_graphrag_enabled', 'ai_slide_theme',
            'ai_slide_image_ai', 'ai_slide_image_key', 'ai_slide_image_model',
            'ai_slide_image_style', 'ai_slide_image_timeout',
        ] as $key) {
            if (isset($_POST[$key])) {
                $pairs[$key] = trim((string) $_POST[$key]);
            }
        }
        // Checkbox không gửi khi bỏ chọn
        foreach (['ai_public_enabled', 'ai_rag_enabled', 'ai_graphrag_enabled', 'ai_slide_image_ai'] as $key) {
            if (!isset($_POST[$key])) {
                $pairs[$key] = '0';
            }
        }

        foreach ($pairs as $k => $v) {
            Database::setSetting($k, $v);
        }

        $this->flash('success', 'Đã lưu cấu hình AI.');
        $this->redirect('/admin/settings#ai');
    }

    /* =========================================================
       SSE helper
       ========================================================= */

    /**
     * Gửi một sự kiện SSE. $close=true để kết thúc response.
     */
    private function sse(array $payload, bool $close = true): void
    {
        if (!headers_sent()) {
            // Tắt nén + buffer để từng sự kiện tới trình duyệt ngay lập tức.
            @ini_set('zlib.output_compression', '0');
            @ini_set('output_buffering', '0');
            @ini_set('implicit_flush', '1');
            header('Content-Type: text/event-stream; charset=utf-8');
            header('Cache-Control: no-cache, no-store, must-revalidate');
            header('X-Accel-Buffering: no');   // tắt buffer của nginx đứng trước
            header('Connection: keep-alive');
        }

        echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n\n";

        // PHP mặc định output_buffering=4096 nên phải xả sạch mọi tầng buffer,
        // nếu không trình duyệt chỉ nhận được dữ liệu khi đủ 4KB (hoặc khi kết thúc).
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        @flush();

        if ($close) {
            exit;
        }
    }
}
