<?php

require_once __DIR__ . '/Repository.php';
require_once __DIR__ . '/../helpers/Str.php';

/**
 * Cài đặt hệ thống (bảng settings) + danh sách tích hợp website/tool bên ngoài.
 *
 * Nhóm cài đặt:
 *   site_name, site_url            — tên và tên miền của hub
 *   dmoj_site_url                  — tên miền của DMOJ (code.<domain>)
 *   dmoj_event_ws / _poll          — endpoint realtime của DMOJ event daemon
 */
class SettingRepository extends Repository
{
    /** Toàn bộ settings dạng key => value. */
    public function allSettings(): array
    {
        $rows = Database::all('SELECT key, value FROM settings');
        $out  = [];
        foreach ($rows as $row) {
            $out[$row['key']] = (string) $row['value'];
        }
        return $out;
    }

    public function get(string $key, string $default = ''): string
    {
        return Database::setting($key, $default) ?? $default;
    }

    public function put(string $key, string $value): void
    {
        Database::setSetting($key, $value);
    }

    public function putMany(array $pairs): void
    {
        foreach ($pairs as $key => $value) {
            Database::setSetting((string) $key, (string) $value);
        }
    }

    /* ---------------- Tích hợp ngoài ---------------- */

    public function integrations(bool $onlyActive = false): array
    {
        $sql = 'SELECT * FROM integrations';
        if ($onlyActive) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY sort_order, id';
        return Database::all($sql);
    }

    /** Liên kết hiển thị trên menu chính của hub. */
    public function menuLinks(): array
    {
        return Database::all(
            "SELECT * FROM integrations
             WHERE is_active = 1 AND menu_group = 'main'
             ORDER BY sort_order, id"
        );
    }

    public function findIntegration(int $id): ?array
    {
        return Database::one('SELECT * FROM integrations WHERE id = ?', [$id]);
    }

    public function saveIntegration(array $data): int
    {
        $fields = [
            'name'       => $data['name'],
            'url'        => $data['url'],
            'icon'       => $data['icon'],
            'menu_group' => $data['menu_group'],
            'sort_order' => (int) $data['sort_order'],
            'is_active'  => (int) $data['is_active'],
            'open_new'   => (int) $data['open_new'],
        ];

        if ((int) ($data['id'] ?? 0) > 0) {
            Database::update('integrations', (int) $data['id'], $fields);
            return (int) $data['id'];
        }

        $fields['slug']     = $this->uniqueSlug($data['name']);
        $fields['is_builtin'] = 0;

        return Database::insert('integrations', $fields);
    }

    public function deleteIntegration(int $id): void
    {
        Database::query('DELETE FROM integrations WHERE id = ? AND is_builtin = 0', [$id]);
    }

    /** Nạp các liên kết hệ thống mặc định (chỉ thêm nếu chưa có slug đó). */
    public function seedIntegrations(): void
    {
        $defaults = [
            ['slug' => 'dmoj',    'name' => 'Luyện code (DMOJ)', 'url' => '', 'icon' => 'fa-solid fa-code',
             'menu_group' => 'main', 'sort_order' => 10, 'open_new' => 1],
            ['slug' => 'github',  'name' => 'GitHub', 'url' => 'https://github.com/MHuyHoat',
             'icon' => 'fa-brands fa-github', 'menu_group' => 'main', 'sort_order' => 20, 'open_new' => 1],
        ];

        foreach ($defaults as $row) {
            $exists = Database::scalar(
                'SELECT COUNT(*) FROM integrations WHERE slug = ?',
                [$row['slug']],
                0
            );
            if ((int) $exists > 0) {
                continue;
            }
            $row['is_active']  = 1;
            $row['is_builtin'] = 1;
            Database::insert('integrations', $row);
        }
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'lien-ket';
        }
        $slug = $base;
        $i = 1;
        while ((int) Database::scalar('SELECT COUNT(*) FROM integrations WHERE slug = ?', [$slug], 0) > 0) {
            $slug = $base . '-' . (++$i);
        }
        return $slug;
    }
}
