<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../service/OllamaClient.php';
require_once __DIR__ . '/../service/RagService.php';
require_once __DIR__ . '/../model/ContentRepository.php';

class AIController extends Controller
{
    private OllamaClient $ollama;

    public function __construct()
    {
        $this->ollama = new OllamaClient();
    }

    /** Giao diện trợ lý AI công khai. */
    public function chat(): void
    {
        $this->requireLogin();
        $models = $this->enabledModels();
        $default = Database::setting('ai_default_model', $models[0]['name'] ?? 'qwen2.5-coder:7b');

        $this->view('hub/ai_chat', [
            'nav'      => 'ai',
            'title'    => 'Trợ lý AI — Mai Huy Hoạt',
            'models'   => $models,
            'default'  => $default,
            'alive'    => $this->ollama->alive(),
            'conversations' => Database::all(
                'SELECT c.*, (SELECT COUNT(*) FROM ai_messages m WHERE m.conversation_id = c.id) AS msg_count
                 FROM ai_conversations c ORDER BY c.updated_at DESC LIMIT 20'
            ),
        ]);
    }

    /** Danh sách model đang bật (từ DB, kèm kiểm tra tồn tại trên Ollama). */
    private function enabledModels(): array
    {
        $rows = Database::all('SELECT * FROM ai_models WHERE is_enabled = 1 ORDER BY kind ASC, name ASC');
        $installed = [];
        if ($this->ollama->alive()) {
            foreach ($this->ollama->models() as $m) {
                $installed[$m['name']] = $m;
            }
        }
        foreach ($rows as &$row) {
            $row['installed'] = isset($installed[$row['name']]);
        }
        return $rows;
    }

    /* =========================================================
       API: chat
       ========================================================= */

    /**
     * POST /api/ai/chat
     * {message, model, conversation_id?, use_rag, use_graph}
     */
    public function apiChat(): void
    {
        $this->requireLogin();
        $this->requirePost();

        $data    = $this->input();
        $message = trim((string) ($data['message'] ?? ''));
        if ($message === '') {
            $this->json(['success' => false, 'error' => 'Bạn chưa nhập câu hỏi.'], 422);
        }
        if (mb_strlen($message) > 8000) {
            $this->json(['success' => false, 'error' => 'Câu hỏi quá dài (tối đa 8000 ký tự).'], 422);
        }

        $model = (string) ($data['model'] ?? Database::setting('ai_default_model', 'qwen2.5-coder:7b'));
        if (!Database::one('SELECT 1 FROM ai_models WHERE name = ? AND is_enabled = 1', [$model])) {
            $this->json(['success' => false, 'error' => 'Model không hợp lệ hoặc đã tắt.'], 422);
        }

        if (!$this->ollama->alive()) {
            $this->json([
                'success' => false,
                'error'   => 'Ollama chưa chạy. Vào /admin/ai để bật hoặc chạy: ollama serve',
            ], 503);
        }

        $useRag   = !empty($data['use_rag']);
        $useGraph = !empty($data['use_graph']);
        $conversationId = (int) ($data['conversation_id'] ?? 0);

        // Tạo cuộc trò chuyện mới nếu chưa có
        if ($conversationId <= 0) {
            $conversationId = Database::insert('ai_conversations', [
                'title' => mb_substr($message, 0, 80),
                'model' => $model,
            ]);
        }

        // Lấy lịch sử (10 lượt gần nhất) để model giữ ngữ cảnh
        $history = Database::all(
            'SELECT role, content FROM ai_messages
             WHERE conversation_id = ? AND role IN (\'user\',\'assistant\')
             ORDER BY id DESC LIMIT 10',
            [$conversationId]
        );
        $history = array_reverse($history);

        $sources = [];
        $messages = [];

        if ($useRag) {
            $rag = new RagService($this->ollama);
            $built = $rag->buildPrompt($message, $useGraph);
            $messages[] = ['role' => 'system', 'content' => $built['prompt']];
            $sources = $built['sources'];
        }

        foreach ($history as $turn) {
            $messages[] = ['role' => $turn['role'], 'content' => $turn['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        try {
            $result = $this->ollama->chat($model, $messages, ['temperature' => 0.4]);
        } catch (Throwable $th) {
            $this->json(['success' => false, 'error' => $th->getMessage()], 500);
        }

        $ragService = new RagService($this->ollama);
        $ragService->recordUsage(
            $conversationId,
            'user',
            $message,
            $model,
            0,
            0,
            0
        );
        $usage = $ragService->recordUsage(
            $conversationId,
            'assistant',
            $result['content'],
            $model,
            $result['prompt_tokens'],
            $result['output_tokens'],
            $result['duration_ms'],
            $sources
        );

        $this->json([
            'success'          => true,
            'content'          => $result['content'],
            'model'            => $result['model'],
            'conversation_id'  => $conversationId,
            'prompt_tokens'    => $result['prompt_tokens'],
            'output_tokens'    => $result['output_tokens'],
            'total_tokens'     => $usage['total_tokens'],
            'cost_usd'         => $usage['cost_usd'],
            'duration_ms'      => $result['duration_ms'],
            'sources'          => $sources,
        ]);
    }

    /** POST /api/ai/conversation/delete */
    public function apiDeleteConversation(): void
    {
        $this->requireLogin();
        $this->requirePost();
        $id = (int) ($this->input()['id'] ?? 0);
        if ($id > 0) {
            Database::delete('ai_conversations', $id);
        }
        $this->json(['success' => true]);
    }

    /** GET /api/ai/conversation/{id} — lấy lịch sử. */
    public function apiConversation(array $params = []): void
    {
        $this->requireLogin();
        $id = (int) ($params['id'] ?? 0);
        $conv = Database::one('SELECT * FROM ai_conversations WHERE id = ?', [$id]);
        if (!$conv) {
            $this->json(['success' => false, 'error' => 'Không tìm thấy'], 404);
        }
        $messages = Database::all(
            'SELECT id, role, content, model, total_tokens, cost_usd, duration_ms, sources, created_at
             FROM ai_messages WHERE conversation_id = ? ORDER BY id ASC',
            [$id]
        );
        foreach ($messages as &$m) {
            $m['sources'] = json_decode($m['sources'] ?: '[]', true) ?: [];
        }
        $this->json(['success' => true, 'conversation' => $conv, 'messages' => $messages]);
    }

    /* =========================================================
       Admin: cấu hình AI
       ========================================================= */

    public function adminIndex(): void
    {
        Security::requireTeacher();

        $rag   = new RagService($this->ollama);
        $alive = $this->ollama->alive();

        // Dữ liệu thật từ Ollama Cloud (không phải số tự tính)
        $account = $alive ? $this->ollama->account() : null;
        $balance = $alive ? $this->ollama->balance() : null;
        $usage   = $alive ? $this->ollama->usage('7d') : null;

        // Danh sách model lấy trực tiếp từ Ollama, không dựa vào bảng DB
        $installed = $alive ? $this->ollama->models() : [];
        $localPrices = [];
        foreach (Database::all('SELECT * FROM ai_models') as $row) {
            $localPrices[$row['name']] = $row;
        }
        $models = [];
        foreach ($installed as $m) {
            $name    = (string) ($m['name'] ?? '');
            $details = $m['details'] ?? [];
            $models[] = [
                'name'            => $name,
                'size'            => (int) ($m['size'] ?? 0),
                'modified_at'     => (string) ($m['modified_at'] ?? ''),
                'family'          => (string) ($details['family'] ?? ''),
                'parameter_size'  => (string) ($details['parameter_size'] ?? ''),
                'quantization'    => (string) ($details['quantization_level'] ?? ''),
                'context_length'  => (int) ($details['context_length'] ?? 0),
                'is_cloud'        => str_contains($name, 'cloud') || (string) ($details['format'] ?? '') === '',
                'is_embedding'    => str_contains(strtolower($name), 'embed'),
                'db'              => $localPrices[$name] ?? null,
            ];
        }

        $this->view('admin/ai', [
            'nav'     => 'admin',
            'title'   => 'Cấu hình AI',
            'alive'   => $alive,
            'account' => $account,
            'balance' => $balance,
            'usage'   => $usage,
            'models'  => $models,
            'stats'   => $rag->stats(),
            'docs'    => Database::all(
                'SELECT d.*, (SELECT COUNT(*) FROM ai_chunks c WHERE c.document_id = d.id) AS chunks
                 FROM ai_documents d ORDER BY d.id DESC LIMIT 100'
            ),
            'host'    => $this->ollama->host(),
            'default' => Database::setting('ai_default_model', 'qwen2.5-coder:7b'),
        ], 'admin_layout');
    }

    /** Bật/tắt service Ollama từ web. */
    public function serviceToggle(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $action = $this->post('action');
        $result = $action === 'stop'
            ? $this->ollama->stopService()
            : $this->ollama->startService();

        $this->flash($result['ok'] ? 'success' : 'error', $result['message']);
        $this->redirect('/admin/ai');
    }

    /** Đổi model mặc định. */
    public function setDefaultModel(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $model = $this->post('model');
        if (Database::one('SELECT 1 FROM ai_models WHERE name = ?', [$model])) {
            Database::setSetting('ai_default_model', $model);
            $this->flash('success', 'Đã đặt model mặc định: ' . $model);
        } else {
            $this->flash('error', 'Model không tồn tại.');
        }
        $this->redirect('/admin/ai');
    }

    /** Bật/tắt model + cập nhật giá token. */
    public function updateModel(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $name = $this->post('name');
        if ($name === '') {
            $this->redirect('/admin/ai');
        }

        Database::query(
            'UPDATE ai_models SET is_enabled = ?, price_in_per_1k = ?, price_out_per_1k = ?, label = ?, updated_at = now()
             WHERE name = ?',
            [
                $this->post('is_enabled') === '1' ? 1 : 0,
                (float) $this->post('price_in_per_1k', '0'),
                (float) $this->post('price_out_per_1k', '0'),
                mb_substr($this->post('label'), 0, 80),
                $name,
            ]
        );
        $this->flash('success', 'Đã cập nhật model ' . $name);
        $this->redirect('/admin/ai');
    }

    /** Trang chi tiết một model (metadata + khả năng + tham số). */
    public function modelDetail(): void
    {
        Security::requireTeacher();

        $name = $this->query('name');
        if ($name === '') {
            $this->redirect('/admin/ai');
        }

        $detail = $this->ollama->alive() ? $this->ollama->details($name) : null;
        $usage  = $this->ollama->alive() ? $this->ollama->usage('30d') : null;

        $modelUsage = null;
        foreach ($usage['by_model'] ?? [] as $row) {
            if ($row['model'] === $name || str_contains($row['model'], explode(':', $name)[0])) {
                $modelUsage = $row;
                break;
            }
        }

        $this->view('admin/ai_model', [
            'nav'        => 'admin',
            'title'      => 'Model ' . $name,
            'name'       => $name,
            'detail'     => $detail,
            'modelUsage' => $modelUsage,
            'db'         => Database::one('SELECT * FROM ai_models WHERE name = ?', [$name]),
            'alive'      => $this->ollama->alive(),
        ], 'admin_layout');
    }

    /** Đồng bộ danh sách model từ Ollama vào DB. */
    public function syncModels(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        if (!$this->ollama->alive()) {
            $this->flash('error', 'Ollama chưa chạy nên không đồng bộ được.');
            $this->redirect('/admin/ai');
        }

        $count = 0;
        foreach ($this->ollama->models() as $m) {
            $name = (string) ($m['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $existing = Database::one('SELECT name FROM ai_models WHERE name = ?', [$name]);
            if (!$existing) {
                $isEmbed = str_contains($name, 'embed');
                Database::insert('ai_models', [
                    'name'           => $name,
                    'label'          => $name,
                    'kind'           => str_contains($name, ':cloud') ? 'cloud' : 'local',
                    'context_window' => (int) ($m['details']['context_length'] ?? 8192),
                    'is_enabled'     => $isEmbed ? 0 : 1,
                ]);
                $count++;
            }
        }
        $this->flash('success', "Đã đồng bộ $count model mới từ Ollama.");
        $this->redirect('/admin/ai');
    }

    /** Thêm tài liệu vào kho tri thức (RAG + GraphRAG). */
    public function addDocument(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $title   = $this->post('title');
        $content = $this->post('content');
        if ($title === '' || $content === '') {
            $this->flash('error', 'Tiêu đề và nội dung không được để trống.');
            $this->redirect('/admin/ai');
        }

        try {
            $rag = new RagService($this->ollama);
            $docId = $rag->ingest(
                $title,
                $content,
                $this->post('source_type', 'note'),
                $this->post('source_url'),
                $this->post('tags'),
                $this->post('is_public') === '1'
            );

            $graphEnabled = $this->post('build_graph') === '1';
            if ($graphEnabled) {
                $model = $this->post('graph_model', 'qwen2.5-coder:7b');
                try {
                    $graph = $rag->buildGraph($docId, $model);
                    $this->flash('success', sprintf(
                        'Đã thêm tài liệu (#%d), tạo %d thực thể và %d quan hệ.',
                        $docId, $graph['entities'], $graph['relations']
                    ));
                } catch (Throwable $th) {
                    $this->flash('info', 'Đã thêm tài liệu nhưng chưa tạo được đồ thị: ' . $th->getMessage());
                }
            } else {
                $this->flash('success', 'Đã thêm tài liệu #' . $docId . ' vào kho tri thức.');
            }
        } catch (Throwable $th) {
            $this->flash('error', 'Lỗi: ' . $th->getMessage());
        }

        $this->redirect('/admin/ai');
    }

    /** Nạp tài liệu buổi học vào kho tri thức để AI trả lời. */
    public function ingestLesson(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $lessonId = (int) $this->post('lesson_id');
        $lesson = (new LessonRepository())->find($lessonId);
        if (!$lesson) {
            $this->flash('error', 'Không tìm thấy buổi học.');
            $this->redirect('/admin/ai');
        }

        $parts = [$lesson['title'], $lesson['summary']];
        foreach ((new LessonRepository())->filesOf($lessonId) as $file) {
            $parts[] = $file['title'];
        }
        $content = trim(implode("\n\n", array_filter($parts)));
        if ($content === '') {
            $this->flash('error', 'Buổi học chưa có nội dung để nạp.');
            $this->redirect('/admin/ai');
        }

        try {
            $rag = new RagService($this->ollama);
            $docId = $rag->ingest(
                'Buổi học: ' . $lesson['title'],
                $content,
                'lesson',
                '/bai-giang',
                $lesson['class_name'] ?: $lesson['level']
            );
            try {
                $rag->buildGraph($docId, $this->post('graph_model', 'qwen2.5-coder:7b'));
            } catch (Throwable) {
                // Đồ thị là phần thêm, lỗi không chặn
            }
            $this->flash('success', 'Đã nạp buổi học vào kho tri thức AI.');
        } catch (Throwable $th) {
            $this->flash('error', 'Lỗi: ' . $th->getMessage());
        }
        $this->redirect('/admin/ai');
    }

    public function deleteDocument(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();
        Database::delete('ai_documents', (int) $this->post('id'));
        $this->flash('success', 'Đã xoá tài liệu khỏi kho tri thức.');
        $this->redirect('/admin/ai');
    }

    /** Trang thống kê chi tiết token & chi phí. */
    public function adminStats(): void
    {
        Security::requireTeacher();
        $rag   = new RagService($this->ollama);
        $alive = $this->ollama->alive();
        $range = $this->query('range', '7d');
        if (!in_array($range, ['24h', '7d', '30d', '90d'], true)) {
            $range = '7d';
        }

        $this->view('admin/ai_stats', [
            'nav'     => 'admin',
            'title'   => 'Thống kê AI',
            'alive'   => $alive,
            'range'   => $range,
            'account' => $alive ? $this->ollama->account() : null,
            'balance' => $alive ? $this->ollama->balance() : null,
            'usage'   => $alive ? $this->ollama->usage($range) : null,
            'stats'   => $rag->stats(),
            'recent'  => Database::all(
                'SELECT m.*, c.title FROM ai_messages m
                 LEFT JOIN ai_conversations c ON c.id = m.conversation_id
                 WHERE m.role = \'assistant\'
                 ORDER BY m.id DESC LIMIT 50'
            ),
        ], 'admin_layout');
    }
}
