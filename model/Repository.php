<?php

require_once __DIR__ . '/../config/Database.php';

/**
 * CRUD chung trên một bảng, chỉ cho phép các cột trong $fillable.
 * Mọi truy vấn đi qua Database (prepared statement).
 */
abstract class Repository
{
    protected string $table = '';
    protected string $orderBy = 'id DESC';
    protected array $fillable = [];

    public function find(int $id): ?array
    {
        return Database::one("SELECT * FROM {$this->table} WHERE id = ?", [$id]);
    }

    public function all(array $filters = []): array
    {
        [$where, $params] = $this->buildWhere($filters);
        $sql = "SELECT * FROM {$this->table} {$where} ORDER BY {$this->orderBy}";
        return Database::all($sql, $params);
    }

    public function count(array $filters = []): int
    {
        [$where, $params] = $this->buildWhere($filters);
        return (int) Database::scalar("SELECT COUNT(*) FROM {$this->table} {$where}", $params, 0);
    }

    public function create(array $data): int
    {
        return Database::insert($this->table, $this->filter($data));
    }

    public function update(int $id, array $data): int
    {
        return Database::update($this->table, $id, $this->filter($data));
    }

    public function delete(int $id): int
    {
        return Database::delete($this->table, $id);
    }

    protected function filter(array $data): array
    {
        return array_intersect_key($data, array_flip($this->fillable));
    }

    /**
     * Filter dạng ['column' => value, 'column' => ['op' => 'LIKE', 'value' => '%x%']]
     * hoặc ['q' => 'keyword'] để tìm trên $searchable.
     */
    protected array $searchable = [];

    protected function buildWhere(array $filters): array
    {
        $clauses = [];
        $params  = [];

        foreach ($filters as $column => $value) {
            if ($column === 'q' || $value === '' || $value === null) {
                continue;
            }
            $op = '=';
            if (is_array($value)) {
                $op    = strtoupper($value['op'] ?? '=');
                $value = $value['value'] ?? '';
            }
            if (!in_array($op, ['=', '!=', '>', '<', '>=', '<=', 'LIKE'], true)) {
                continue;
            }
            $clauses[] = $this->quoteIdent($column) . " {$op} ?";
            $params[]  = $value;
        }

        if (!empty($filters['q']) && $this->searchable) {
            $parts = [];
            foreach ($this->searchable as $column) {
                $parts[]  = $this->quoteIdent($column) . ' LIKE ?';
                $params[] = '%' . $filters['q'] . '%';
            }
            $clauses[] = '(' . implode(' OR ', $parts) . ')';
        }

        return [$clauses ? 'WHERE ' . implode(' AND ', $clauses) : '', $params];
    }

    private function quoteIdent(string $name): string
    {
        return '"' . preg_replace('/[^a-zA-Z0-9_]/', '', $name) . '"';
    }
}
