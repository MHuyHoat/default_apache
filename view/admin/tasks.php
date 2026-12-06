<?php
/** @var array $tasks @var array $stats @var string $status @var string $category @var string $q
 *  @var array $channels @var array $notifs @var array $channelState @var string $mailFrom
 *  @var bool $tgReady @var string $defaultEmail @var bool $aiEnabled */
$catLabel = ['day' => 'Dạy học', 'grading' => 'Chấm bài', 'exam' => 'Thi cử',
             'meeting' => 'Họp', 'admin' => 'Hành chính', 'personal' => 'Cá nhân', 'khac' => 'Khác'];
$prioLabel = ['high' => 'Cao', 'normal' => 'Vừa', 'low' => 'Thấp'];
$prioColor = ['high' => '#dc2626', 'normal' => '#4f46e5', 'low' => '#64748b'];
?>
<link rel="stylesheet" href="<?= asset('/assets/css/ai-chat.css') ?>">

<div class="flex spread items-center mb-16 wrap gap-12">
    <div>
        <h1 style="font-size:20px;margin:0 0 3px">Công việc &amp; nhắc việc</h1>
        <p class="muted small mb-0">Nhập bằng câu nói tự nhiên — AI hiểu và tạo công việc, nhắc qua email/Telegram.</p>
    </div>
    <div class="flex gap-8">
        <a class="btn btn-ghost btn-sm" href="/admin/tasks?status=done">
            <i class="fa-solid fa-check-double"></i> Đã xong
        </a>
        <a class="btn btn-ghost btn-sm" href="/admin/tasks#kenh">
            <i class="fa-solid fa-bell"></i> Kênh nhận nhắc
        </a>
    </div>
</div>

<!-- ============ Thẻ số liệu ============ -->
<div class="grid grid-4 mb-16">
    <div class="card" style="padding:14px 16px">
        <div class="small muted">Đang chờ</div>
        <div style="font-size:22px;font-weight:800"><?= (int) $stats['pending'] ?></div>
    </div>
    <div class="card" style="padding:14px 16px">
        <div class="small muted">Đến hạn hôm nay</div>
        <div style="font-size:22px;font-weight:800;color:#4f46e5"><?= (int) $stats['today'] ?></div>
    </div>
    <div class="card" style="padding:14px 16px">
        <div class="small muted">Quá hạn</div>
        <div style="font-size:22px;font-weight:800;color:<?= $stats['overdue'] > 0 ? '#dc2626' : 'inherit' ?>">
            <?= (int) $stats['overdue'] ?>
        </div>
    </div>
    <div class="card" style="padding:14px 16px">
        <div class="small muted">Xong 7 ngày qua</div>
        <div style="font-size:22px;font-weight:800;color:#059669"><?= (int) $stats['done_week'] ?></div>
    </div>
</div>

<!-- ============ Nhập bằng AI ============ -->
<div class="card mb-16" style="background:linear-gradient(135deg,#eef2ff 0%,#f0f9ff 100%);border:1px solid #c7d2fe">
    <div class="flex spread items-center wrap gap-8 mb-8">
        <div>
            <h2 style="font-size:15px;margin:0 0 3px">
                <i class="fa-solid fa-wand-magic-sparkles" style="color:#4f46e5"></i> Tạo công việc bằng câu nói
            </h2>
            <p class="small muted" style="margin:0">
                VD: “nhắc tôi nộp báo cáo tháng 11 trước 5h chiều mai, quan trọng”
            </p>
        </div>
        <label class="aic-chip <?= $aiEnabled ? 'is-on' : '' ?>" id="task-ai-chip">
            <input type="checkbox" id="task-ai-toggle" <?= $aiEnabled ? 'checked' : '' ?>>
            <i class="fa-solid fa-brain"></i> AI hiểu câu
        </label>
    </div>

    <div class="aic-box" style="background:#fff">
        <button class="aic-icon-btn" type="button" id="task-voice" title="Nói để nhập">
            <i class="fa-solid fa-microphone"></i>
        </button>
        <textarea class="aic-input" id="task-input" rows="2"
                  placeholder="Gõ hoặc bấm micro để nói…"></textarea>
        <button class="aic-send" type="button" id="task-parse" title="Phân tích">
            <i class="fa-solid fa-arrow-up"></i>
        </button>
    </div>
    <div class="small muted mt-8" id="task-hint" style="min-height:18px"></div>

    <!-- Bản nháp AI trả về -->
    <div id="task-draft" style="display:none;margin-top:14px">
        <div style="border-top:1px solid #c7d2fe;padding-top:14px">
            <div class="small" style="font-weight:700;margin-bottom:8px">
                <i class="fa-solid fa-clipboard-check"></i> Xem lại rồi lưu
            </div>
            <div class="grid" style="grid-template-columns:2fr 1fr;gap:12px">
                <div class="field" style="margin:0">
                    <label style="font-size:12px">Tên công việc</label>
                    <input class="input" id="draft-title">
                </div>
                <div class="field" style="margin:0">
                    <label style="font-size:12px">Hạn</label>
                    <input class="input" type="datetime-local" id="draft-due">
                </div>
            </div>
            <div class="grid" style="grid-template-columns:1fr 1fr 1fr;gap:12px;margin-top:10px">
                <div class="field" style="margin:0">
                    <label style="font-size:12px">Nhóm</label>
                    <select class="select" id="draft-category">
                        <?php foreach ($catLabel as $k => $v): ?>
                            <option value="<?= $k ?>"><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field" style="margin:0">
                    <label style="font-size:12px">Ưu tiên</label>
                    <select class="select" id="draft-priority">
                        <option value="low">Thấp</option>
                        <option value="normal" selected>Bình thường</option>
                        <option value="high">Cao</option>
                    </select>
                </div>
                <div class="field" style="margin:0">
                    <label style="font-size:12px">Nhắc trước (phút)</label>
                    <input class="input" type="number" id="draft-lead" value="30" min="0" max="10080">
                </div>
            </div>
            <div class="field" style="margin:10px 0 0">
                <label style="font-size:12px">Ghi chú</label>
                <textarea class="textarea" id="draft-detail" style="min-height:56px"></textarea>
            </div>
            <div class="flex gap-8 mt-16">
                <button class="btn btn-primary btn-sm" type="button" id="draft-save">
                    <i class="fa-solid fa-floppy-disk"></i> Lưu công việc
                </button>
                <button class="btn btn-ghost btn-sm" type="button" id="draft-cancel">Huỷ</button>
                <span class="small muted" id="draft-meta" style="margin-left:auto;align-self:center"></span>
            </div>
        </div>
    </div>
</div>

<!-- ============ Bộ lọc ============ -->
<form method="get" action="/admin/tasks" class="flex gap-8 wrap mb-16 items-center">
    <select class="select" name="status" style="width:150px" onchange="this.form.submit()">
        <?php foreach (['pending' => 'Đang chờ', 'done' => 'Đã xong', 'overdue' => 'Quá hạn', 'all' => 'Tất cả'] as $k => $v): ?>
            <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v ?></option>
        <?php endforeach; ?>
    </select>
    <select class="select" name="category" style="width:160px" onchange="this.form.submit()">
        <option value="all">Mọi nhóm</option>
        <?php foreach ($catLabel as $k => $v): ?>
            <option value="<?= $k ?>" <?= $category === $k ? 'selected' : '' ?>><?= $v ?></option>
        <?php endforeach; ?>
    </select>
    <input class="input" name="q" value="<?= e($q) ?>" placeholder="Tìm công việc…" style="width:240px">
    <button class="btn btn-ghost btn-sm" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
    <?php if ($q !== '' || $category !== 'all' || $status !== 'pending'): ?>
        <a class="btn btn-ghost btn-sm" href="/admin/tasks">Xoá lọc</a>
    <?php endif; ?>
</form>

<!-- ============ Danh sách ============ -->
<div class="card" style="padding:0;overflow:hidden">
    <?php if (!$tasks): ?>
        <div class="empty" style="padding:48px 20px;text-align:center">
            <i class="fa-regular fa-square-check" style="font-size:30px;color:#cbd5e1"></i>
            <p class="muted" style="margin:10px 0 0">Không có công việc nào khớp bộ lọc.</p>
        </div>
    <?php else: ?>
        <?php foreach ($tasks as $t): ?>
            <?php
            $isDone = $t['status'] === 'done';
            $isOverdue = !$isDone && $t['due_at'] && strtotime($t['due_at']) < time();
            $dueTs = $t['due_at'] ? strtotime($t['due_at']) : null;
            ?>
            <div class="flex spread items-center gap-12"
                 style="padding:13px 16px;border-bottom:1px solid var(--line);<?= $isDone ? 'opacity:.55' : '' ?>">
                <div class="flex gap-12 items-center" style="min-width:0;flex:1">
                    <form method="post" action="/admin/tasks/toggle" style="margin:0">
                        <?= Security::csrfField() ?>
                        <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                        <input type="hidden" name="back" value="<?= e(http_build_query(['status'=>$status,'category'=>$category,'q'=>$q])) ?>">
                        <button type="submit" class="aic-icon-btn"
                                style="width:26px;height:26px;flex:0 0 26px;border:2px solid <?= $isDone ? '#059669' : '#cbd5e1' ?>;
                                       border-radius:50%;color:<?= $isDone ? '#059669' : 'transparent' ?>"
                                title="<?= $isDone ? 'Mở lại' : 'Đánh dấu xong' ?>">
                            <i class="fa-solid fa-check" style="font-size:11px"></i>
                        </button>
                    </form>

                    <div style="min-width:0;flex:1">
                        <div style="font-weight:600;font-size:14px;<?= $isDone ? 'text-decoration:line-through' : '' ?>">
                            <?= e($t['title']) ?>
                        </div>
                        <div class="flex gap-8 wrap small muted" style="margin-top:3px">
                            <span class="tag" style="font-size:10.5px"><?= e($catLabel[$t['category']] ?? 'Khác') ?></span>
                            <span style="color:<?= $prioColor[$t['priority']] ?? '#64748b' ?>">
                                <i class="fa-solid fa-flag" style="font-size:9px"></i>
                                <?= e($prioLabel[$t['priority']] ?? 'Vừa') ?>
                            </span>
                            <?php if ($dueTs): ?>
                                <span style="color:<?= $isOverdue ? '#dc2626' : '#64748b' ?>">
                                    <i class="fa-regular fa-clock" style="font-size:9px"></i>
                                    <?= date('d/m/Y H:i', $dueTs) ?>
                                    <?php if ($isOverdue): ?>
                                        <b>(quá hạn <?= (int) floor((time() - $dueTs) / 86400) ?> ngày)</b>
                                    <?php endif; ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($t['remind_at'] && !$isDone): ?>
                                <span class="muted"><i class="fa-solid fa-bell" style="font-size:9px"></i>
                                    nhắc <?= date('d/m H:i', strtotime($t['remind_at'])) ?></span>
                            <?php endif; ?>
                            <?php if (($t['source'] ?? '') === 'ai' || ($t['source'] ?? '') === 'voice'): ?>
                                <span class="tag" style="font-size:10px;background:#eef2ff;color:#4338ca">
                                    <i class="fa-solid fa-wand-magic-sparkles"></i> AI</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="flex gap-6" style="flex-shrink:0">
                    <form method="post" action="/admin/tasks/test" style="margin:0">
                        <?= Security::csrfField() ?>
                        <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                        <button class="aic-icon-btn" style="width:30px;height:30px;flex:0 0 30px"
                                title="Gửi thử nhắc việc">
                            <i class="fa-regular fa-paper-plane" style="font-size:12px"></i>
                        </button>
                    </form>
                    <form method="post" action="/admin/tasks/delete" style="margin:0"
                          onsubmit="return confirm('Xoá công việc này?')">
                        <?= Security::csrfField() ?>
                        <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                        <button class="aic-icon-btn" style="width:30px;height:30px;flex:0 0 30px" title="Xoá">
                            <i class="fa-solid fa-trash" style="font-size:12px"></i>
                        </button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- ============ Kênh nhận nhắc ============ -->
<div class="card mt-24" id="kenh">
    <h2 style="font-size:15px;margin:0 0 4px"><i class="fa-solid fa-bell"></i> Kênh nhận nhắc</h2>
    <p class="muted small" style="margin:0 0 14px">
        Hệ thống gửi nhắc qua các kênh đang bật. Chưa khai báo kênh riêng thì dùng địa chỉ mặc định bên dưới.
    </p>

    <div class="grid grid-2 mb-16" style="gap:12px">
        <div class="flex items-center gap-8 small" style="padding:10px 12px;background:var(--canvas);border-radius:9px">
            <i class="fa-solid fa-envelope" style="color:<?= $channelState['email'] ? '#059669' : '#dc2626' ?>"></i>
            <span>Email: <b><?= e($mailFrom) ?></b></span>
        </div>
        <div class="flex items-center gap-8 small" style="padding:10px 12px;background:var(--canvas);border-radius:9px">
            <i class="fa-brands fa-telegram" style="color:<?= $tgReady ? '#059669' : '#dc2626' ?>"></i>
            <span>Telegram: <b><?= $tgReady ? 'đã cấu hình' : 'chưa có token/chat id' ?></b></span>
        </div>
    </div>

    <?php if ($channels): ?>
        <div class="table-wrap mb-16">
            <table class="hub-table">
                <thead><tr><th>Kênh</th><th>Địa chỉ / Chat ID</th><th>Nhãn</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($channels as $ch): ?>
                        <tr>
                            <td class="small">
                                <i class="fa-solid fa-<?= $ch['kind'] === 'email' ? 'envelope' : 'paper-plane' ?>"></i>
                                <?= $ch['kind'] === 'email' ? 'Email' : 'Telegram' ?>
                            </td>
                            <td class="small mono"><?= e($ch['address']) ?></td>
                            <td class="small muted"><?= e($ch['label']) ?></td>
                            <td class="text-right">
                                <form method="post" action="/admin/tasks/channel/delete" style="margin:0"
                                      onsubmit="return confirm('Xoá kênh này?')">
                                    <?= Security::csrfField() ?>
                                    <input type="hidden" name="id" value="<?= (int) $ch['id'] ?>">
                                    <button class="aic-icon-btn" style="width:26px;height:26px">
                                        <i class="fa-solid fa-xmark" style="font-size:11px"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <form method="post" action="/admin/tasks/channel/save">
        <?= Security::csrfField() ?>
        <div class="grid" style="grid-template-columns:130px 1fr 1fr 90px;gap:10px;align-items:end">
            <div class="field" style="margin:0">
                <label style="font-size:12px">Kênh</label>
                <select class="select" name="kind">
                    <option value="email">Email</option>
                    <option value="telegram">Telegram</option>
                </select>
            </div>
            <div class="field" style="margin:0">
                <label style="font-size:12px">Địa chỉ / Chat ID</label>
                <input class="input" name="address" placeholder="thay@email.com hoặc 123456789" required>
            </div>
            <div class="field" style="margin:0">
                <label style="font-size:12px">Nhãn</label>
                <input class="input" name="label" placeholder="Email công việc">
            </div>
            <div class="field" style="margin:0">
                <label style="font-size:12px">Bật</label>
                <select class="select" name="is_active">
                    <option value="1">Có</option>
                    <option value="0">Không</option>
                </select>
            </div>
        </div>
        <button class="btn btn-primary btn-sm mt-16" type="submit">
            <i class="fa-solid fa-plus"></i> Thêm kênh
        </button>
    </form>

    <hr style="border:none;border-top:1px solid var(--line);margin:20px 0">

    <form method="post" action="/admin/tasks/settings">
        <?= Security::csrfField() ?>
        <div class="grid" style="grid-template-columns:1fr 1fr 1fr;gap:12px">
            <div class="field" style="margin:0">
                <label style="font-size:12px">Email mặc định (khi chưa có kênh riêng)</label>
                <input class="input" name="default_email" value="<?= e($defaultEmail) ?>"
                       placeholder="maihuyhoat@gmail.com">
            </div>
            <div class="field" style="margin:0">
                <label style="font-size:12px">Telegram chat ID mặc định</label>
                <div class="flex gap-6">
                    <input class="input" name="telegram_chat_id" id="tg-chat"
                           value="<?= e(Database::setting('telegram_chat_id', '')) ?>" placeholder="123456789">
                    <button class="btn btn-ghost btn-sm" type="button" id="tg-discover" title="Lấy chat ID từ bot">
                        <i class="fa-solid fa-rotate"></i>
                    </button>
                </div>
            </div>
            <div class="field" style="margin:0">
                <label style="font-size:12px">Nhắc trước mặc định (phút)</label>
                <input class="input" type="number" name="remind_lead" min="0" max="10080"
                       value="<?= (int) Database::setting('task_remind_lead', '30') ?>">
            </div>
        </div>
        <div class="field" style="margin:12px 0 0">
            <label class="aic-chip <?= $aiEnabled ? 'is-on' : '' ?>">
                <input type="checkbox" name="ai_enabled" value="1" <?= $aiEnabled ? 'checked' : '' ?>>
                <i class="fa-solid fa-brain"></i> Dùng AI để hiểu câu nói
            </label>
        </div>
        <button class="btn btn-primary btn-sm mt-16" type="submit">
            <i class="fa-solid fa-floppy-disk"></i> Lưu cài đặt
        </button>
    </form>

    <div class="flash flash-info" style="margin-top:16px">
        <b>Điền khoá ở đâu?</b> Mở tệp <code>.env</code> trong thư mục dự án và điền:
        <code>SMTP_HOST</code>, <code>SMTP_PORT</code>, <code>SMTP_USER</code>, <code>SMTP_PASS</code>,
        <code>MAIL_FROM</code> (cho email) và <code>TELEGRAM_BOT_TOKEN</code>, <code>TELEGRAM_CHAT_ID</code>
        (cho Telegram). Lấy token bằng cách chat <code>@BotFather</code> → <code>/newbot</code>.
        Telegram cũng có thể điền ngay trong ô phía trên.
    </div>
</div>

<!-- ============ Nhật ký gửi ============ -->
<?php if ($notifs): ?>
<div class="card mt-24">
    <h2 style="font-size:15px;margin:0 0 12px"><i class="fa-solid fa-list-check"></i> Lần gửi gần đây</h2>
    <div class="table-wrap">
        <table class="hub-table">
            <thead><tr><th>Thời điểm</th><th>Công việc</th><th>Kênh</th><th>Nơi nhận</th><th>Kết quả</th></tr></thead>
            <tbody>
                <?php foreach ($notifs as $n): ?>
                    <tr>
                        <td class="small nowrap"><?= vn_date($n['created_at']) ?></td>
                        <td class="small"><?= e($n['title'] ?? '—') ?></td>
                        <td class="small mono"><?= e($n['channel']) ?></td>
                        <td class="small muted"><?= e($n['target']) ?></td>
                        <td>
                            <?php if ($n['status'] === 'sent'): ?>
                                <span class="tag tag-green" style="font-size:10.5px">đã gửi</span>
                            <?php else: ?>
                                <span class="tag tag-red" style="font-size:10.5px" title="<?= e($n['detail']) ?>">lỗi</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<script>
window.TASK_CFG = { csrf: <?= json_encode(Security::csrfToken()) ?> };
</script>
<script src="<?= asset('/assets/js/voice-input.js') ?>"></script>
<script src="<?= asset('/assets/js/tasks.js') ?>"></script>
