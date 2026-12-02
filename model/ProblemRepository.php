<?php
require_once __DIR__ . '/Repository.php';

class ProblemRepository extends Repository
{
    protected string $table = 'problems';
    protected string $orderBy = 'id ASC';
    protected array $fillable = [
        'code', 'title', 'statement', 'input_spec', 'output_spec',
        'time_limit', 'memory_limit', 'difficulty', 'topic', 'is_public',
    ];
    protected array $searchable = ['code', 'title', 'topic'];

    public function publicList(): array
    {
        return Database::all('SELECT * FROM problems WHERE is_public = 1 ORDER BY id ASC');
    }

    public function byCode(string $code): ?array
    {
        return Database::one('SELECT * FROM problems WHERE code = ?', [$code]);
    }

    public function testcases(int $problemId, bool $sampleOnly = false): array
    {
        $sql = 'SELECT * FROM testcases WHERE problem_id = ?';
        if ($sampleOnly) {
            $sql .= ' AND is_sample = 1';
        }
        $sql .= ' ORDER BY ordinal ASC, id ASC';
        return Database::all($sql, [$problemId]);
    }

    public function replaceTestcases(int $problemId, array $cases): void
    {
        Database::query('DELETE FROM testcases WHERE problem_id = ?', [$problemId]);
        $ordinal = 1;
        foreach ($cases as $case) {
            Database::insert('testcases', [
                'problem_id' => $problemId,
                'ordinal'    => $ordinal++,
                'input'      => (string) ($case['input'] ?? ''),
                'expected'   => (string) ($case['expected'] ?? ''),
                'is_sample'  => empty($case['is_sample']) ? 0 : 1,
            ]);
        }
    }
}
