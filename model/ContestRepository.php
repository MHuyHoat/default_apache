<?php
require_once __DIR__ . '/Repository.php';

class ContestRepository extends Repository
{
    protected string $table = 'contests';
    protected string $orderBy = 'COALESCE(due_at, created_at) DESC';
    protected array $fillable = ['title', 'class_name', 'description', 'opens_at', 'due_at', 'is_open'];
    protected array $searchable = ['title', 'class_name', 'description'];

    public function openContests(): array
    {
        return Database::all(
            "SELECT * FROM contests
             WHERE is_open = 1
               AND (opens_at IS NULL OR opens_at <= now())
             ORDER BY COALESCE(due_at, '9999-12-31') ASC"
        );
    }

    public function isAccepting(array $contest): bool
    {
        if ((int) $contest['is_open'] !== 1) {
            return false;
        }
        $now = time();
        if (!empty($contest['opens_at']) && strtotime($contest['opens_at']) > $now) {
            return false;
        }
        if (!empty($contest['due_at']) && strtotime($contest['due_at']) < $now) {
            return false;
        }
        return true;
    }
}
