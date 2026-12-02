<?php

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/OllamaClient.php';

/**
 * RAG + GraphRAG trên PostgreSQL + pgvector.
 *
 * RAG:     chia tài liệu thành chunk → embed → tìm theo cosine similarity.
 * GraphRAG: trích thực thể + quan hệ từ tài liệu → mở rộng ngữ cảnh theo đồ thị
 *           (hàng xóm 1-2 bước của thực thể liên quan).
 */
class RagService
{
    public const EMBED_MODEL = 'nomic-embed-text';
    public const CHUNK_CHARS = 1100;
    public const CHUNK_OVERLAP = 180;

    private OllamaClient $ollama;

    public function __construct(?OllamaClient $ollama = null)
    {
        $this->ollama = $ollama ?? new OllamaClient();
    }

    /* =========================================================
       Ingestion
       ========================================================= */

    /** Thêm tài liệu, tự chia chunk + embed. Trả về id tài liệu. */
    public function ingest(
        string $title,
        string $content,
        string $sourceType = 'note',
        string $sourceUrl = '',
        string $tags = '',
        bool $isPublic = true
    ): int {
        $content = trim($content);
        if ($content === '') {
            throw new RuntimeException('Nội dung tài liệu rỗng.');
        }

        $documentId = Database::insert('ai_documents', [
            'title'       => mb_substr($title, 0, 200) ?: 'Tài liệu không tên',
            'source_type' => $sourceType,
            'source_url'  => $sourceUrl,
            'content'     => $content,
            'tags'        => $tags,
            'is_public'   => $isPublic ? 1 : 0,
        ]);

        $this->indexDocument($documentId, $content);

        return $documentId;
    }

    /**
     * Chia nội dung thành chunk theo đoạn văn, giữ ngữ cảnh.
     * @return string[]
     */
    public function chunk(string $text): array
    {
        $text = preg_replace("/\r\n?/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        if (mb_strlen($text) <= self::CHUNK_CHARS) {
            return [trim($text)];
        }

        $paragraphs = preg_split("/\n\s*\n/", $text) ?: [$text];
        $chunks = [];
        $buffer = '';

        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                continue;
            }

            // Đoạn quá dài thì cắt cứng theo câu
            if (mb_strlen($paragraph) > self::CHUNK_CHARS) {
                if ($buffer !== '') {
                    $chunks[] = trim($buffer);
                    $buffer = '';
                }
                foreach (preg_split('/(?<=[.!?])\s+/u', $paragraph) ?: [$paragraph] as $sentence) {
                    if (mb_strlen($buffer) + mb_strlen($sentence) > self::CHUNK_CHARS) {
                        if ($buffer !== '') {
                            $chunks[] = trim($buffer);
                        }
                        $buffer = $sentence;
                    } else {
                        $buffer .= ' ' . $sentence;
                    }
                }
                continue;
            }

            if (mb_strlen($buffer) + mb_strlen($paragraph) + 2 > self::CHUNK_CHARS) {
                $chunks[] = trim($buffer);
                // overlap: giữ phần cuối chunk trước để không mất ngữ cảnh
                $buffer = mb_substr($buffer, max(0, mb_strlen($buffer) - self::CHUNK_OVERLAP));
                $buffer .= "\n\n" . $paragraph;
            } else {
                $buffer .= ($buffer === '' ? '' : "\n\n") . $paragraph;
            }
        }

        if (trim($buffer) !== '') {
            $chunks[] = trim($buffer);
        }

        return array_values(array_filter($chunks, static fn($c) => trim($c) !== ''));
    }

    /** Embed từng chunk và lưu vector. */
    public function indexDocument(int $documentId, string $content): int
    {
        $chunks = $this->chunk($content);
        Database::query('DELETE FROM ai_chunks WHERE document_id = ?', [$documentId]);

        $count = 0;
        foreach ($chunks as $ordinal => $chunk) {
            $vector = $this->ollama->embed(self::EMBED_MODEL, $chunk);
            Database::insert('ai_chunks', [
                'document_id' => $documentId,
                'ordinal'     => $ordinal,
                'content'     => $chunk,
                'tokens'      => (int) ceil(mb_strlen($chunk) / 3.5),
                'embedding'   => $vector ? Database::vector($vector) : null,
            ]);
            $count++;
        }
        return $count;
    }

    /* =========================================================
       RAG retrieval
       ========================================================= */

    /**
     * Tìm các chunk liên quan nhất.
     * @return array<int, array{content:string,title:string,document_id:int,similarity:float}>
     */
    public function retrieve(string $question, int $limit = 6, float $minSimilarity = 0.25): array
    {
        $vector = $this->ollama->embed(self::EMBED_MODEL, $question);
        if (!$vector) {
            return [];
        }
        $literal = Database::vector($vector);

        $rows = Database::all(
            "SELECT c.id, c.document_id, c.content, d.title,
                    1 - (c.embedding <=> ?::vector) AS similarity
             FROM ai_chunks c
             JOIN ai_documents d ON d.id = c.document_id
             WHERE c.embedding IS NOT NULL
               AND d.is_public = 1
             ORDER BY c.embedding <=> ?::vector
             LIMIT ?",
            [$literal, $literal, $limit]
        );

        $results = [];
        foreach ($rows as $row) {
            $sim = (float) $row['similarity'];
            if ($sim < $minSimilarity) {
                continue;
            }
            $results[] = [
                'content'     => $row['content'],
                'title'       => $row['title'],
                'document_id' => (int) $row['document_id'],
                'similarity'  => round($sim, 4),
            ];
        }
        return $results;
    }

    /* =========================================================
       GraphRAG
       ========================================================= */

    /**
     * Trích thực thể + quan hệ từ một tài liệu bằng LLM rồi lưu vào đồ thị.
     * Dùng model local, prompt yêu cầu JSON thuần.
     */
    public function buildGraph(int $documentId, string $model = 'qwen2.5-coder:7b'): array
    {
        $doc = Database::one('SELECT * FROM ai_documents WHERE id = ?', [$documentId]);
        if (!$doc) {
            throw new RuntimeException('Không tìm thấy tài liệu.');
        }

        $excerpt = mb_substr($doc['content'], 0, 6000);
        $prompt = <<<PROMPT
Bạn là công cụ trích xuất tri thức. Đọc đoạn văn sau và trả về DUY NHẤT một JSON hợp lệ,
không giải thích, không markdown.

Định dạng:
{"entities":[{"name":"...","type":"person|concept|tool|organization|topic","description":"..."}],
 "relations":[{"source":"tên thực thể 1","target":"tên thực thể 2","relation":"mô tả ngắn"}]}

Quy tắc: tối đa 12 thực thể, tối đa 20 quan hệ. Tên thực thể ngắn gọn, tiếng Việt hoặc tiếng Anh.
Chỉ dùng thực thể đã khai báo trong "entities" cho "source"/"target".

ĐOẠN VĂN:
{$excerpt}
PROMPT;

        $response = $this->ollama->chat($model, [
            ['role' => 'user', 'content' => $prompt],
        ], ['temperature' => 0.1]);

        $json = $this->extractJson($response['content']);
        if ($json === null) {
            throw new RuntimeException('Không phân tích được JSON từ model. Thử model lớn hơn.');
        }

        $entities = is_array($json['entities'] ?? null) ? $json['entities'] : [];
        $relations = is_array($json['relations'] ?? null) ? $json['relations'] : [];

        $idMap = [];
        foreach ($entities as $entity) {
            $name = trim((string) ($entity['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 120) {
                continue;
            }
            $type = preg_replace('/[^a-z_]/', '', strtolower((string) ($entity['type'] ?? 'concept'))) ?: 'concept';
            $desc = mb_substr(trim((string) ($entity['description'] ?? '')), 0, 500);

            $existing = Database::one(
                'SELECT id FROM ai_entities WHERE name = ? AND type = ?',
                [$name, $type]
            );

            if ($existing) {
                $idMap[$name] = (int) $existing['id'];
            } else {
                $vector = $this->ollama->embed(self::EMBED_MODEL, $name . ' ' . $desc);
                $idMap[$name] = Database::insert('ai_entities', [
                    'name'        => $name,
                    'type'        => $type,
                    'description' => $desc,
                    'document_id' => $documentId,
                    'embedding'   => $vector ? Database::vector($vector) : null,
                ]);
            }
        }

        $created = 0;
        foreach ($relations as $rel) {
            $source = trim((string) ($rel['source'] ?? ''));
            $target = trim((string) ($rel['target'] ?? ''));
            $label  = mb_substr(trim((string) ($rel['relation'] ?? 'related_to')), 0, 80) ?: 'related_to';

            if (!isset($idMap[$source], $idMap[$target]) || $idMap[$source] === $idMap[$target]) {
                continue;
            }

            Database::query(
                'INSERT INTO ai_relations (source_id, target_id, relation, document_id)
                 VALUES (?, ?, ?, ?)
                 ON CONFLICT (source_id, target_id, relation) DO NOTHING',
                [$idMap[$source], $idMap[$target], $label, $documentId]
            );
            $created++;
        }

        return ['entities' => count($idMap), 'relations' => $created];
    }

    /** Tìm thực thể gần câu hỏi, rồi mở rộng theo đồ thị. */
    public function graphContext(string $question, int $depth = 1, int $maxEntities = 8): array
    {
        $vector = $this->ollama->embed(self::EMBED_MODEL, $question);
        if (!$vector) {
            return ['entities' => [], 'relations' => []];
        }
        $literal = Database::vector($vector);

        $seeds = Database::all(
            "SELECT id, name, type, description,
                    1 - (embedding <=> ?::vector) AS similarity
             FROM ai_entities
             WHERE embedding IS NOT NULL
             ORDER BY embedding <=> ?::vector
             LIMIT ?",
            [$literal, $literal, $maxEntities]
        );

        if (!$seeds) {
            return ['entities' => [], 'relations' => []];
        }

        $seedIds = array_map('intval', array_column($seeds, 'id'));
        $placeholders = implode(', ', array_fill(0, count($seedIds), '?'));

        // Hàng xóm 1 bước (hoặc nhiều bước nếu depth > 1)
        $relations = Database::all(
            "SELECT r.relation, s.name AS source_name, t.name AS target_name
             FROM ai_relations r
             JOIN ai_entities s ON s.id = r.source_id
             JOIN ai_entities t ON t.id = r.target_id
             WHERE r.source_id IN ($placeholders) OR r.target_id IN ($placeholders)
             LIMIT 60",
            array_merge($seedIds, $seedIds)
        );

        return [
            'entities'  => $seeds,
            'relations' => $relations,
        ];
    }

    /* =========================================================
       Prompt building
       ========================================================= */

    /**
     * Ghép ngữ cảnh RAG (+ GraphRAG nếu bật) thành system prompt.
     * @return array{prompt:string,sources:array}
     */
    public function buildPrompt(string $question, bool $useGraph = true, int $chunkLimit = 6): array
    {
        $chunks = $this->retrieve($question, $chunkLimit);

        $context = '';
        $sources = [];
        foreach ($chunks as $i => $chunk) {
            $context .= sprintf("[Nguồn %d: %s]\n%s\n\n", $i + 1, $chunk['title'], $chunk['content']);
            $sources[] = [
                'title'      => $chunk['title'],
                'similarity' => $chunk['similarity'],
                'document_id'=> $chunk['document_id'],
            ];
        }

        if ($useGraph) {
            $graph = $this->graphContext($question);
            if ($graph['relations']) {
                $context .= "[Quan hệ tri thức]\n";
                foreach (array_slice($graph['relations'], 0, 20) as $rel) {
                    $context .= sprintf("- %s --%s--> %s\n", $rel['source_name'], $rel['relation'], $rel['target_name']);
                }
                $context .= "\n";
            }
        }

        $system = $context === ''
            ? 'Bạn là trợ lý dạy học của thầy Mai Huy Hoạt. Trả lời ngắn gọn, chính xác bằng tiếng Việt.'
            : "Bạn là trợ lý dạy học của thầy Mai Huy Hoạt. Hãy trả lời dựa trên NGỮ CẢNH dưới đây.\n"
              . "Nếu ngữ cảnh không đủ, nói rõ là chưa có tài liệu và trả lời bằng kiến thức chung.\n"
              . "Trích nguồn bằng [Nguồn N] khi dùng thông tin từ đó.\n\n=== NGỮ CẢNH ===\n{$context}=== HẾT NGỮ CẢNH ===";

        return ['prompt' => $system, 'sources' => $sources];
    }

    /* =========================================================
       Usage & cost tracking
       ========================================================= */

    /** Ghi nhận token + tính tiền theo bảng giá trong ai_models. */
    public function recordUsage(
        int $conversationId,
        string $role,
        string $content,
        string $model,
        int $promptTokens,
        int $outputTokens,
        int $durationMs,
        array $sources = []
    ): array {
        $price = Database::one(
            'SELECT price_in_per_1k, price_out_per_1k FROM ai_models WHERE name = ?',
            [$model]
        );
        $inPer1k  = (float) ($price['price_in_per_1k'] ?? 0);
        $outPer1k = (float) ($price['price_out_per_1k'] ?? 0);

        $cost = ($promptTokens / 1000) * $inPer1k + ($outputTokens / 1000) * $outPer1k;
        $total = $promptTokens + $outputTokens;

        Database::insert('ai_messages', [
            'conversation_id' => $conversationId,
            'role'            => $role,
            'content'         => $content,
            'model'           => $model,
            'prompt_tokens'   => $promptTokens,
            'output_tokens'   => $outputTokens,
            'total_tokens'    => $total,
            'duration_ms'     => $durationMs,
            'cost_usd'        => $cost,
            'sources'         => json_encode($sources, JSON_UNESCAPED_UNICODE),
        ]);

        Database::query(
            "INSERT INTO ai_usage_daily (day, requests, prompt_tokens, output_tokens, total_tokens, cost_usd)
             VALUES (CURRENT_DATE, 1, ?, ?, ?, ?)
             ON CONFLICT (day) DO UPDATE SET
                requests      = ai_usage_daily.requests + 1,
                prompt_tokens = ai_usage_daily.prompt_tokens + EXCLUDED.prompt_tokens,
                output_tokens = ai_usage_daily.output_tokens + EXCLUDED.output_tokens,
                total_tokens  = ai_usage_daily.total_tokens + EXCLUDED.total_tokens,
                cost_usd      = ai_usage_daily.cost_usd + EXCLUDED.cost_usd",
            [$promptTokens, $outputTokens, $total, $cost]
        );

        Database::query('UPDATE ai_conversations SET updated_at = now() WHERE id = ?', [$conversationId]);

        return ['total_tokens' => $total, 'cost_usd' => round($cost, 6)];
    }

    public function stats(): array
    {
        $today = Database::one('SELECT * FROM ai_usage_daily WHERE day = CURRENT_DATE');
        $month = Database::one(
            "SELECT COALESCE(SUM(requests),0) AS requests,
                    COALESCE(SUM(prompt_tokens),0) AS prompt_tokens,
                    COALESCE(SUM(output_tokens),0) AS output_tokens,
                    COALESCE(SUM(total_tokens),0) AS total_tokens,
                    COALESCE(SUM(cost_usd),0) AS cost_usd
             FROM ai_usage_daily WHERE day >= date_trunc('month', CURRENT_DATE)"
        );
        $allTime = Database::one(
            'SELECT COALESCE(SUM(total_tokens),0) AS total_tokens,
                    COALESCE(SUM(cost_usd),0) AS cost_usd,
                    COALESCE(SUM(requests),0) AS requests
             FROM ai_usage_daily'
        );
        $byModel = Database::all(
            "SELECT model, COUNT(*) AS messages,
                    COALESCE(SUM(total_tokens),0) AS tokens,
                    COALESCE(SUM(cost_usd),0) AS cost
             FROM ai_messages WHERE role = 'assistant'
             GROUP BY model ORDER BY tokens DESC"
        );
        $days = Database::all(
            'SELECT day, requests, total_tokens, cost_usd FROM ai_usage_daily ORDER BY day DESC LIMIT 14'
        );

        return [
            'today'    => $today ?: ['requests' => 0, 'total_tokens' => 0, 'cost_usd' => 0],
            'month'    => $month,
            'all_time' => $allTime,
            'by_model' => $byModel,
            'days'     => array_reverse($days),
            'documents'=> (int) Database::scalar('SELECT COUNT(*) FROM ai_documents', [], 0),
            'chunks'   => (int) Database::scalar('SELECT COUNT(*) FROM ai_chunks', [], 0),
            'entities' => (int) Database::scalar('SELECT COUNT(*) FROM ai_entities', [], 0),
            'relations'=> (int) Database::scalar('SELECT COUNT(*) FROM ai_relations', [], 0),
        ];
    }

    private function extractJson(string $text): ?array
    {
        // Bỏ code fence nếu model bọc trong ```json ... ```
        if (preg_match('/```(?:json)?\s*(\{.*?\})\s*```/s', $text, $m)) {
            $text = $m[1];
        } elseif (preg_match('/(\{.*\})/s', $text, $m)) {
            $text = $m[1];
        }
        $decoded = json_decode($text, true);
        return is_array($decoded) ? $decoded : null;
    }
}
