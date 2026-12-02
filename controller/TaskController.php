<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../helpers/Env.php';
require_once __DIR__ . '/../model/TaskRepository.php';
require_once __DIR__ . '/../service/Task/TaskParser.php';
require_once __DIR__ . '/../service/Task/ReminderDispatcher.php';
require_once __DIR__ . '/../service/Task/Mailer.php';
require_once __DIR__ . '/../service/Task/TelegramClient.php';

/**
 * Quản lý công việc & nhắc việc cho giáo viên.
 *
 * Đầu vào: gõ tay, dán văn bản, hoặc nói (Web Speech API ở client).
 * AI hiểu câu -> tạo bản ghi trong bảng tasks -> hệ thống nhắc qua email/Telegram.
 */
class TaskController extends Controller
{
    private TaskRepository $repo;

    public function __construct()
    {
        $this->repo = new TaskRepository();
    }

    /* =========================================================
       Trang quản lý
       ========================================================= */

    public function index(): void
    {
        Security::requireTeacher();

        $status   = $this->query('status', 'pending');
        $category = $this->query('category', 'all');
        $q        = $this->query('q', '');

        $dispatcher = new ReminderDispatcher();
        $mailer     = new Mailer();
        $telegram   = new TelegramClient();

        $this->view('admin/tasks', [
            'nav'         => 'tasks',
            'title'       => 'Công việc & nhắc việc',
            'tasks'       => $this->repo->filtered($status, $category, $q),
            'stats'       => $this->repo->stats(),
            'status'      => $status,
            'category'    => $category,
            'q'           => $q,
            'channels'    => $this->repo->channels(),
            'notifs'      => $this->repo->notifications(30),
            'channelState'=> $dispatcher->status(),
            'mailFrom'    => $mailer->configured() ? 'đã cấu hình' : 'chưa cấu hình',
            'tgReady'     => $telegram->configured(),
            'defaultEmail'=> (string) (Env::get('TASK_DEFAULT_EMAIL', '') ?: ''),
            'aiEnabled'   => Database::setting('task_ai_enabled', '1') === '1',
        ], 'admin_layout');
    }

    /** POST /admin/tasks/create — tạo nhanh bằng form thường. */
    public function create(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $title = mb_substr($this->post('title'), 0, 200);
        if ($title === '') {
            $this->flash('error', 'Chưa nhập tên công việc.');
            $this->redirect('/admin/tasks');
        }

        $due = $this->parseDateTime($this->post('due_at'));
        $lead = (int) ($this->post('remind_lead') ?: Database::setting('task_remind_lead', '30'));

        $id = $this->repo->create([
            'user_id'     => (int) (Security::user()['id'] ?? 0),
            'title'       => $title,
            'detail'      => mb_substr($this->post('detail'), 0, 2000),
            'category'    => $this->safeCategory($this->post('category')),
            'priority'    => $this->safePriority($this->post('priority')),
            'due_at'      => $due,
            'remind_at'   => $this->computeRemind($due, $lead),
            'remind_lead' => $lead,
            'source'      => 'manual',
        ]);

        $this->flash('success', 'Đã thêm công việc #' . $id . '.');
        $this->redirect('/admin/tasks');
    }

    /**
     * POST /api/tasks/parse — AI hiểu câu nói/văn bản, trả về bản nháp.
     * Chưa ghi DB: người dùng xem lại rồi mới xác nhận.
     */
    public function apiParse(): void
    {
        if (!Security::isTeacher()) {
            $this->json(['success' => false, 'error' => 'Chưa đăng nhập.'], 403);
        }

        $data = $this->input();
        $text = trim((string) ($data['text'] ?? ''));
        if ($text === '') {
            $this->json(['success' => false, 'error' => 'Chưa có nội dung.'], 422);
        }
        if (mb_strlen($text) > 1000) {
            $this->json(['success' => false, 'error' => 'Nội dung quá dài (tối đa 1000 ký tự).'], 422);
        }

        $defaultLead = (int) (Database::setting('task_remind_lead', '30') ?: 30);

        try {
            $result = (new TaskParser())->parse($text);
        } catch (Throwable $th) {
            $this->json(['success' => false, 'error' => $th->getMessage()], 500);
        }

        $task = $result['task'];
        $task['remind_at'] = $this->computeRemind($task['due_at'] ?? null, $defaultLead);
        $task['remind_lead'] = $defaultLead;

        $this->json([
            'success'   => true,
            'task'      => $task,
            'source'    => $result['source'],
            'raw_input' => $text,
            'labels'    => [
                'category' => ReminderDispatcher::categoryLabel((string) ($task['category'] ?? 'khac')),
                'priority' => ReminderDispatcher::priorityLabel((string) ($task['priority'] ?? 'normal')),
            ],
        ]);
    }

    /** POST /api/tasks/save — lưu bản nháp đã xác nhận vào DB. */
    public function apiSave(): void
    {
        if (!Security::isTeacher()) {
            $this->json(['success' => false, 'error' => 'Chưa đăng nhập.'], 403);
        }
        $data = $this->input();
        $token = (string) ($data['_csrf'] ?? '');
        if (!hash_equals(Security::csrfToken(), $token)) {
            $this->json(['success' => false, 'error' => 'Phiên làm việc hết hạn.'], 419);
        }

        $title = mb_substr(trim((string) ($data['title'] ?? '')), 0, 200);
        if ($title === '') {
            $this->json(['success' => false, 'error' => 'Thiếu tên công việc.'], 422);
        }

        $due  = $this->parseDateTime((string) ($data['due_at'] ?? ''));
        $lead = (int) ($data['remind_lead'] ?? Database::setting('task_remind_lead', '30'));

        $id = $this->repo->create([
            'user_id'       => (int) (Security::user()['id'] ?? 0),
            'title'         => $title,
            'detail'        => mb_substr((string) ($data['detail'] ?? ''), 0, 2000),
            'category'      => $this->safeCategory((string) ($data['category'] ?? 'khac')),
            'priority'      => $this->safePriority((string) ($data['priority'] ?? 'normal')),
            'due_at'        => $due,
            'remind_at'     => $this->computeRemind($due, $lead),
            'remind_lead'   => $lead,
            'source'        => in_array($data['source'] ?? '', ['manual', 'voice', 'text', 'ai'], true)
                ? $data['source'] : 'ai',
            'raw_input'     => mb_substr((string) ($data['raw_input'] ?? ''), 0, 1000),
            'ai_model'      => mb_substr((string) ($data['ai_model'] ?? ''), 0, 80),
            'ai_confidence' => (float) ($data['confidence'] ?? 0),
        ]);

        $this->json(['success' => true, 'id' => $id, 'message' => 'Đã lưu công việc.']);
    }

    /** POST /admin/tasks/update */
    public function update(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $id = (int) $this->post('id');
        $task = $this->repo->find($id);
        if (!$task) {
            $this->flash('error', 'Không tìm thấy công việc.');
            $this->redirect('/admin/tasks');
        }

        $due  = $this->parseDateTime($this->post('due_at'));
        $lead = (int) ($this->post('remind_lead') ?: $task['remind_lead']);

        $this->repo->update0($id, [
            'title'       => mb_substr($this->post('title'), 0, 200),
            'detail'      => mb_substr($this->post('detail'), 0, 2000),
            'category'    => $this->safeCategory($this->post('category')),
            'priority'    => $this->safePriority($this->post('priority')),
            'due_at'      => $due,
            'remind_at'   => $this->computeRemind($due, $lead),
            'remind_lead' => $lead,
        ]);

        $this->flash('success', 'Đã cập nhật công việc.');
        $this->redirect('/admin/tasks');
    }

    /** POST /admin/tasks/toggle — xong ↔ mở lại. */
    public function toggle(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $id = (int) $this->post('id');
        $task = $this->repo->find($id);
        if ($task) {
            $task['status'] === 'done' ? $this->repo->reopen($id) : $this->repo->markDone($id);
        }
        $this->redirect('/admin/tasks' . ($this->post('back') !== '' ? '?' . $this->post('back') : ''));
    }

    /** POST /admin/tasks/delete */
    public function delete(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $id = (int) $this->post('id');
        Database::delete('tasks', $id);
        $this->flash('success', 'Đã xoá công việc.');
        $this->redirect('/admin/tasks');
    }

    /** POST /admin/tasks/test — gửi thử nhắc cho 1 việc. */
    public function testNotify(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $id = (int) $this->post('id');
        $task = $this->repo->find($id);
        if (!$task) {
            $this->flash('error', 'Không tìm thấy công việc.');
            $this->redirect('/admin/tasks');
        }

        $result = (new ReminderDispatcher())->notifyTask($task, 'reminder');
        $this->flash(
            $result['ok'] ? 'success' : 'error',
            ($result['ok'] ? 'Đã gửi thử: ' : 'Gửi thất bại: ') . implode(' · ', $result['channels'])
        );
        $this->redirect('/admin/tasks');
    }

    /* =========================================================
       Kênh nhận nhắc
       ========================================================= */

    /** POST /admin/tasks/channel/save */
    public function channelSave(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $this->repo->saveChannel([
            'id'      => (int) $this->post('id'),
            'user_id' => (int) (Security::user()['id'] ?? 0),
            'kind'    => $this->post('kind'),
            'address' => $this->post('address'),
            'label'   => $this->post('label'),
            'is_active' => $this->post('is_active') === '1' ? 1 : 0,
        ]);

        $this->flash('success', 'Đã lưu kênh nhận nhắc.');
        $this->redirect('/admin/tasks#kenh');
    }

    /** POST /admin/tasks/channel/delete */
    public function channelDelete(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        $this->repo->deleteChannel((int) $this->post('id'));
        $this->flash('success', 'Đã xoá kênh.');
        $this->redirect('/admin/tasks#kenh');
    }

    /** POST /admin/tasks/settings — bật/tắt AI, số phút nhắc trước. */
    public function saveSettings(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        Database::setSetting('task_ai_enabled', $this->post('ai_enabled') === '1' ? '1' : '0');
        Database::setSetting('task_remind_lead', (string) max(0, (int) $this->post('remind_lead')));
        Database::setSetting('task_default_email', $this->post('default_email'));
        Database::setSetting('telegram_chat_id', $this->post('telegram_chat_id'));

        $this->flash('success', 'Đã lưu cài đặt nhắc việc.');
        $this->redirect('/admin/tasks#kenh');
    }

    /** GET /admin/tasks/telegram-chats — lấy chat_id từ bot. */
    public function telegramChats(): void
    {
        if (!Security::isTeacher()) {
            $this->json(['success' => false], 403);
        }
        $res = (new TelegramClient())->discoverChats();
        $this->json($res);
    }

    /* =========================================================
       Tiện ích
       ========================================================= */

    /** Nhận 'Y-m-d\TH:i' từ input datetime-local, hoặc 'Y-m-d H:i:s'. */
    private function parseDateTime(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $value = str_replace('T', ' ', $value);
        try {
            $dt = new DateTimeImmutable($value, new DateTimeZone('Asia/Ho_Chi_Minh'));
            return $dt->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return null;
        }
    }

    /** remind_at = due_at - remind_lead phút (không tính nếu không có hạn). */
    private function computeRemind(?string $due, int $leadMinutes): ?string
    {
        if ($due === null || $due === '') {
            return null;
        }
        $leadMinutes = max(0, min(10080, $leadMinutes)); // tối đa 7 ngày
        $ts = strtotime($due);
        if ($ts === false) {
            return null;
        }
        return date('Y-m-d H:i:s', $ts - $leadMinutes * 60);
    }

    private function safeCategory(string $value): string
    {
        $allowed = ['day', 'grading', 'exam', 'meeting', 'admin', 'personal', 'khac'];
        return in_array($value, $allowed, true) ? $value : 'khac';
    }

    private function safePriority(string $value): string
    {
        return in_array($value, ['low', 'normal', 'high'], true) ? $value : 'normal';
    }
}
