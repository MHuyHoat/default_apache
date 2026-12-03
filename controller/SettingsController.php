<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/SettingRepository.php';
require_once __DIR__ . '/../service/Ai/Theme.php';

/**
 * Cài đặt hệ thống: tên miền, tích hợp website/tool bên ngoài, menu.
 *
 * Tất cả lưu vào bảng settings để đổi được ngay trên web, không phải sửa .env
 * rồi restart Apache.
 */
class SettingsController extends Controller
{
    public function index(): void
    {
        Security::requireTeacher();

        $repo = new SettingRepository();

        $this->view('admin/settings', [
            'nav'          => 'settings',
            'title'        => 'Cài đặt hệ thống',
            'settings'     => $repo->allSettings(),
            'integrations' => $repo->integrations(),
            'httpHost'     => $_SERVER['HTTP_HOST'] ?? '',
        ], 'admin_layout');
    }

    /* ---------------- Slide & ảnh AI ---------------- */

    /** POST /admin/settings/slide/save — cấu hình bộ màu và nguồn ảnh cho slide. */
    public function saveSlide(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new SettingRepository();
        $theme = (string) $this->post('ai_slide_theme');
        $repo->putMany([
            'ai_slide_theme'       => in_array($theme, Theme::keys(), true) ? $theme : 'midnight',
            'ai_slide_image_ai'    => $this->post('ai_slide_image_ai') !== '' ? '1' : '0',
            'ai_slide_image_key'   => trim((string) $this->post('ai_slide_image_key')),
            'ai_slide_image_model' => trim((string) $this->post('ai_slide_image_model')),
            'ai_slide_image_style' => mb_substr(trim((string) $this->post('ai_slide_image_style')), 0, 200),
            'ai_slide_image_timeout' => (string) max(15, min(120, (int) $this->post('ai_slide_image_timeout'))),
        ]);

        $this->flash('success', 'Đã lưu cấu hình slide.');
        $this->redirect('/admin/settings#slide');
    }

    /* ---------------- Tên miền ---------------- */

    public function saveDomain(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new SettingRepository();
        $repo->putMany([
            'site_name'       => mb_substr($this->post('site_name'), 0, 120),
            'site_url'        => $this->normalizeUrl($this->post('site_url')),
            'dmoj_site_url'   => $this->normalizeUrl($this->post('dmoj_site_url')),
            'dmoj_event_ws'   => $this->normalizeWs($this->post('dmoj_event_ws')),
            'dmoj_event_poll' => $this->normalizeUrl($this->post('dmoj_event_poll')),
        ]);

        $this->flash('success', 'Đã lưu cấu hình tên miền.');
        $this->redirect('/admin/settings');
    }

    /* ---------------- Tích hợp ngoài ---------------- */

    public function saveIntegration(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new SettingRepository();
        $id   = (int) $this->post('id');

        $name = mb_substr(trim($this->post('name')), 0, 80);
        $url  = $this->normalizeUrl($this->post('url'));

        if ($name === '' || $url === '') {
            $this->flash('error', 'Tên và URL không được để trống.');
            $this->redirect('/admin/settings#tich-hop');
        }

        $repo->saveIntegration([
            'id'         => $id,
            'name'       => $name,
            'url'        => $url,
            'icon'       => mb_substr(trim($this->post('icon')), 0, 60) ?: 'fa-solid fa-link',
            'menu_group' => in_array($this->post('menu_group'), ['main', 'admin', 'hidden'], true)
                ? $this->post('menu_group') : 'main',
            'sort_order' => (int) $this->post('sort_order'),
            'is_active'  => $this->post('is_active') === '1' ? 1 : 0,
            'open_new'   => $this->post('open_new') === '1' ? 1 : 0,
        ]);

        $this->flash('success', $id > 0 ? 'Đã cập nhật liên kết.' : 'Đã thêm liên kết mới.');
        $this->redirect('/admin/settings#tich-hop');
    }

    public function deleteIntegration(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new SettingRepository();
        $row  = $repo->findIntegration((int) $this->post('id'));
        if ($row && $row['is_builtin'] === 1) {
            $this->flash('error', 'Không thể xoá liên kết hệ thống. Hãy tắt thay vì xoá.');
            $this->redirect('/admin/settings#tich-hop');
        }

        $repo->deleteIntegration((int) $this->post('id'));
        $this->flash('success', 'Đã xoá liên kết.');
        $this->redirect('/admin/settings#tich-hop');
    }

    /** Đưa danh sách liên kết hệ thống vào DB lần đầu (idempotent). */
    public function seedIntegrations(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        (new SettingRepository())->seedIntegrations();
        $this->flash('success', 'Đã nạp liên kết mặc định.');
        $this->redirect('/admin/settings#tich-hop');
    }

    /* ---------------- Helpers ---------------- */

    private function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (!preg_match('~^https?://~i', $url)) {
            $url = 'https://' . $url;
        }
        return rtrim($url, '/');
    }

    private function normalizeWs(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (!preg_match('~^wss?://~i', $url)) {
            $url = 'wss://' . preg_replace('~^https?://~i', '', $url);
        }
        return str_ends_with($url, '/') ? $url : $url . '/';
    }
}
