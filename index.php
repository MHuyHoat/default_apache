<?php

/**
 * Front Controller của hub.
 * - Bảng route có tham số dạng {id}, {slug}
 * - Mỗi route: [method, controller, action]
 */

declare(strict_types=1);

// PHP mặc định UTC trong khi DB là +07 -> mọi ngày giờ hiển thị phải cùng múi giờ VN
date_default_timezone_set(getenv('APP_TZ') ?: 'Asia/Ho_Chi_Minh');

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
]);

session_start();

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/helpers/Env.php';
Env::load(__DIR__ . '/.env');

require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/helpers/Security.php';
require_once __DIR__ . '/helpers/Access.php';
require_once __DIR__ . '/helpers/View.php';
require_once __DIR__ . '/helpers/Maintenance.php';

// Không hiển thị lỗi chi tiết ra trình duyệt ở production
$debug = (getenv('APP_DEBUG') === '1');
ini_set('display_errors', $debug ? '1' : '0');
error_reporting(E_ALL);

$routes = [
    // Trang công khai
    ['GET',  '/',                               'HomepageController',    'index'],
    ['GET',  '/cv',                             'HubController',         'cv'],
    ['GET',  '/tai-nguyen',                     'ResourceController',    'index'],
    ['POST', '/api/resources/click',            'ResourceController',    'click'],
    ['GET',  '/thanh-tich',                     'AchievementController', 'index'],
    ['GET',  '/thoi-khoa-bieu',                 'TeachingController',    'timetable'],
    ['GET',  '/lich-thi',                       'TeachingController',    'exams'],
    ['GET',  '/chung-nhan',                     'TeachingController',    'certificates'],
    ['GET',  '/on-tap',                         'TeachingController',    'quiz'],

    // Nộp bài theo kỳ thi
    ['GET',  '/ky-thi',                         'ContestController',     'index'],
    ['GET',  '/ky-thi/{id}',                    'ContestController',     'show'],
    ['POST', '/ky-thi/{id}/nop-bai',            'ContestController',     'submit'],

    // Mini judge
    // Cổng sang DMOJ site (hub không chấm code)
    ['GET',  '/dmoj',                           'DmojController',        'index'],
    ['GET',  '/dmoj/leaderboard',               'DmojController',        'leaderboard'],
    ['GET',  '/dmoj/submissions',               'DmojController',        'submissions'],
    ['GET',  '/dmoj/{code}',                    'DmojController',        'problem'],
    ['POST', '/api/dmoj/{code}/submit',         'DmojController',        'submit'],
    ['GET',  '/judge',                          'JudgeController',       'index'],
    ['GET',  '/judge/{code}',                   'JudgeController',       'show'],
    ['POST', '/api/judge/run',                  'JudgeController',       'run'],

    // Bài giảng & blog
    ['GET',  '/bai-giang',                      'LessonController',      'index'],
    ['GET',  '/bai-giang/{id}/xem',             'LessonController',      'showFile'],
    ['GET',  '/bai-giang/{id}/file',            'LessonController',      'stream'],
    ['GET',  '/bai-giang/{id}/tai',             'LessonController',      'download'],
    ['GET',  '/blog',                           'BlogController',        'index'],
    ['GET',  '/blog/{slug}',                    'BlogController',        'show'],

    // Trợ lý AI
    ['GET',  '/ai',                             'AIController',          'chat'],
    ['POST', '/api/ai/chat',                    'AIController',          'apiChat'],
    ['GET',  '/api/ai/conversation/{id}',       'AIController',          'apiConversation'],
    ['POST', '/api/ai/conversation/delete',     'AIController',          'apiDeleteConversation'],
    ['GET',  '/admin/ai',                       'AIController',          'adminIndex'],
    ['GET',  '/admin/ai/stats',                 'AIController',          'adminStats'],
    ['POST', '/admin/ai/service',               'AIController',          'serviceToggle'],
    ['POST', '/admin/ai/model/default',         'AIController',          'setDefaultModel'],
    ['POST', '/admin/ai/model/update',          'AIController',          'updateModel'],
    ['GET',  '/admin/ai/model/detail',          'AIController',          'modelDetail'],
    ['POST', '/admin/ai/model/sync',            'AIController',          'syncModels'],
    ['POST', '/admin/ai/document/add',          'AIController',          'addDocument'],
    ['POST', '/admin/ai/document/delete',       'AIController',          'deleteDocument'],
    ['POST', '/admin/ai/lesson/ingest',         'AIController',          'ingestLesson'],

    // Đăng nhập
    ['GET',  '/login',                          'AuthController',        'loginForm'],
    ['POST', '/login',                          'AuthController',        'login'],
    ['GET',  '/logout',                         'AuthController',        'logout'],
    // Giữ đường dẫn cũ để link cũ vẫn chạy
    ['GET',  '/admin/login',                    'AuthController',        'loginForm'],
    ['POST', '/admin/login',                    'AuthController',        'login'],
    ['GET',  '/admin/logout',                   'AuthController',        'logout'],

    // Quản trị
    ['GET',  '/admin',                          'AdminController',       'index'],
    ['GET',  '/admin/homepage',                 'HomepageController',    'admin'],
    ['POST', '/admin/homepage/save',            'HomepageController',    'save'],

    ['GET',  '/admin/access',                   'AdminController',       'access'],

    // ---- Trợ lý AI: widget công khai (chỉ RAG, không cần đăng nhập) ----
    ['GET',  '/api/ai/widget/config',           'AiChatController',      'widgetConfig'],
    ['POST', '/api/ai/widget/ask',              'AiChatController',      'widgetAsk'],
    ['POST', '/api/ai/widget/reset',            'AiChatController',      'widgetReset'],

    // ---- Trợ lý AI: khu admin (chat, tệp, tạo Word/PPT) ----
    ['GET',  '/admin/ai/chat',                  'AiChatController',      'adminChat'],
    ['GET',  '/admin/ai/preview/{id}',          'AiChatController',      'adminPreview'],
    ['GET',  '/admin/ai/file/{id}',             'AiChatController',      'adminFile'],
    ['POST', '/api/ai/admin/stream',            'AiChatController',      'adminStream'],
    ['GET',  '/api/ai/admin/conversation/{id}', 'AiChatController',      'adminConversation'],
    ['POST', '/api/ai/admin/conversation/delete', 'AiChatController',    'adminDeleteConversation'],
    ['POST', '/api/ai/admin/upload',            'AiChatController',      'adminUpload'],
    ['GET',  '/api/ai/admin/attachment/{id}',   'AiChatController',      'adminAttachment'],
    ['POST', '/api/ai/admin/generate',          'AiChatController',      'adminGenerate'],
    ['POST', '/api/ai/admin/generate-stream',   'AiChatController',      'adminGenerateStream'],
    ['POST', '/api/ai/admin/generate-save',     'AiChatController',      'adminGenerateSave'],
    ['POST', '/api/ai/admin/slide/outline',     'AiChatController',      'adminSlideOutline'],
    ['POST', '/api/ai/admin/slide/revise',      'AiChatController',      'adminSlideRevise'],
    ['POST', '/api/ai/admin/slide/render',      'AiChatController',      'adminSlideRender'],
    ['GET',  '/admin/ai/image/{file}',           'AiChatController',      'adminImage'],
    ['POST', '/api/ai/admin/settings',          'AiChatController',      'adminSaveAiSettings'],

    // ---- Công việc & nhắc việc ----
    ['GET',  '/admin/tasks',                    'TaskController',        'index'],
    ['GET',  '/admin/tasks/telegram-chats',     'TaskController',        'telegramChats'],
    ['POST', '/admin/tasks/create',             'TaskController',        'create'],
    ['POST', '/admin/tasks/update',             'TaskController',        'update'],
    ['POST', '/admin/tasks/toggle',             'TaskController',        'toggle'],
    ['POST', '/admin/tasks/delete',             'TaskController',        'delete'],
    ['POST', '/admin/tasks/test',               'TaskController',        'testNotify'],
    ['POST', '/admin/tasks/channel/save',       'TaskController',        'channelSave'],
    ['POST', '/admin/tasks/channel/delete',     'TaskController',        'channelDelete'],
    ['POST', '/admin/tasks/settings',           'TaskController',        'saveSettings'],
    ['POST', '/api/tasks/parse',                'TaskController',        'apiParse'],
    ['POST', '/api/tasks/save',                 'TaskController',        'apiSave'],

    // Ảnh cho trình soạn thảo bài viết
    ['POST', '/api/media/upload',               'MediaController',       'upload'],
    ['GET',  '/media/{name}',                   'MediaController',       'show'],

    // Cài đặt hệ thống: tên miền + tích hợp ngoài
    ['GET',  '/admin/settings',                 'SettingsController',    'index'],
    ['POST', '/admin/settings/domain',          'SettingsController',    'saveDomain'],
    ['POST', '/admin/settings/slide/save',      'SettingsController',    'saveSlide'],
    ['POST', '/admin/settings/integrations/save',   'SettingsController', 'saveIntegration'],
    ['POST', '/admin/settings/integrations/delete', 'SettingsController', 'deleteIntegration'],
    ['POST', '/admin/settings/integrations/seed',   'SettingsController', 'seedIntegrations'],
    ['POST', '/admin/access/save',              'AdminController',       'accessSave'],
    ['GET',  '/admin/resources',                'AdminController',       'resources'],
    ['POST', '/admin/resources/save',           'AdminController',       'resourceSave'],
    ['POST', '/admin/resources/delete',         'AdminController',       'resourceDelete'],
    ['GET',  '/admin/achievements',             'AdminController',       'achievements'],
    ['POST', '/admin/achievements/save',        'AdminController',       'achievementSave'],
    ['POST', '/admin/achievements/delete',      'AdminController',       'achievementDelete'],
    ['GET',  '/admin/contests',                 'AdminController',       'contests'],
    ['POST', '/admin/contests/save',            'AdminController',       'contestSave'],
    ['POST', '/admin/contests/delete',          'AdminController',       'contestDelete'],
    ['GET',  '/admin/submissions',              'AdminController',       'submissions'],
    ['POST', '/admin/submissions/grade',        'AdminController',       'submissionGrade'],
    ['POST', '/admin/submissions/delete',       'AdminController',       'submissionDelete'],
    ['GET',  '/admin/submissions/{id}/download', 'AdminController',      'submissionDownload'],
    ['GET',  '/admin/lessons',                  'AdminController',       'lessons'],
    ['POST', '/admin/lessons/save',             'AdminController',       'lessonSave'],
    ['POST', '/admin/lessons/delete',           'AdminController',       'lessonDelete'],
    ['POST', '/admin/lessons/file/delete',      'AdminController',       'lessonFileDelete'],
    ['GET',  '/admin/posts',                    'AdminController',       'posts'],
    ['POST', '/admin/posts/save',               'AdminController',       'postSave'],
    ['POST', '/admin/posts/delete',             'AdminController',       'postDelete'],
    // Học sinh (cấp tài khoản)
    // DMOJ: bảng điều khiển máy chủ chấm
    ['GET',  '/admin/dmoj',                     'DmojController',        'adminIndex'],
    ['POST', '/admin/dmoj/start',               'DmojController',        'start'],
    ['POST', '/admin/dmoj/stop',                'DmojController',        'stop'],
    ['POST', '/admin/dmoj/sync',                'DmojController',        'sync'],
    ['POST', '/admin/dmoj/sync-users',          'DmojController',        'syncUsers'],

    ['GET',  '/admin/students',                 'StudentController',     'index'],
    ['POST', '/admin/students/create',          'StudentController',     'create'],
    ['POST', '/admin/students/update',          'StudentController',     'update'],
    ['POST', '/admin/students/reset',           'StudentController',     'resetPassword'],
    ['POST', '/admin/students/import',          'StudentController',     'import'],
    ['GET',  '/admin/students/export',          'StudentController',     'export'],
    ['POST', '/admin/students/delete',          'StudentController',     'delete'],

    // Điểm số
    ['GET',  '/admin/grades',                   'GradeController',       'index'],
    ['POST', '/admin/grades/create',            'GradeController',       'createItem'],
    ['POST', '/admin/grades/delete',            'GradeController',       'deleteItem'],
    ['GET',  '/admin/grades/report',            'GradeController',       'classReport'],
    ['GET',  '/admin/grades/{id}',              'GradeController',       'show'],
    ['POST', '/admin/grades/{id}/save',         'GradeController',       'saveManual'],
    ['POST', '/admin/grades/{id}/import',       'GradeController',       'importExcel'],

    ['GET',  '/admin/classes',                  'TeachingController',    'adminClasses'],
    ['POST', '/admin/classes/save',             'TeachingController',    'classSave'],
    ['POST', '/admin/classes/delete',           'TeachingController',    'classDelete'],
    ['GET',  '/admin/timetable',                'TeachingController',    'adminTimetable'],
    ['POST', '/admin/timetable/save',           'TeachingController',    'timetableSave'],
    ['POST', '/admin/timetable/delete',         'TeachingController',    'timetableDelete'],
    ['GET',  '/admin/attendance',               'TeachingController',    'adminAttendance'],
    ['POST', '/admin/attendance/save',          'TeachingController',    'attendanceSave'],
    ['GET',  '/admin/exams',                    'TeachingController',    'adminExams'],
    ['POST', '/admin/exams/save',               'TeachingController',    'examSave'],
    ['POST', '/admin/exams/delete',             'TeachingController',    'examDelete'],
    ['GET',  '/admin/questions',                'TeachingController',    'adminQuestions'],
    ['POST', '/admin/questions/save',           'TeachingController',    'questionSave'],
    ['POST', '/admin/questions/delete',         'TeachingController',    'questionDelete'],
    ['GET',  '/admin/certificates',             'TeachingController',    'adminCertificates'],
    ['POST', '/admin/certificates/save',        'TeachingController',    'certificateSave'],
    ['POST', '/admin/certificates/delete',      'TeachingController',    'certificateDelete'],
    ['GET',  '/admin/problems',                 'AdminController',       'problems'],
    ['POST', '/admin/problems/save',            'AdminController',       'problemSave'],
    ['POST', '/admin/problems/delete',          'AdminController',       'problemDelete'],

    // Tương thích các route cũ
];

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path   = '/' . trim(rawurldecode($path), '/');
if ($path === '/') {
    $path = '/';
}

function route_match(string $pattern, string $path, array &$params): bool
{
    if (!str_contains($pattern, '{')) {
        return $pattern === $path;
    }
    $regex = preg_replace_callback(
        '#\{([a-zA-Z_]+)\}#',
        static fn(array $m): string => '(?P<' . $m[1] . '>[^/]+)',
        $pattern
    );
    $regex = '#^' . $regex . '$#u';
    if (!preg_match($regex, $path, $matches)) {
        return false;
    }
    foreach ($matches as $key => $value) {
        if (!is_int($key)) {
            $params[$key] = $value;
        }
    }
    return true;
}

// ---------- Bảo trì chủ động ----------
// Bật bằng cờ tệp (bin/maintenance.sh on) hoặc MAINTENANCE_MODE=1.
// Admin đã đăng nhập / IP allowlist / cookie bypass vẫn vào được để sửa lỗi.
if (Maintenance::isForced()
    && !Maintenance::isExemptPath($path)
    && !Maintenance::canBypass()
) {
    Maintenance::redirectToMaintenance($path, 'maintenance');
}
Maintenance::clearLoopMark();

// Phân quyền theo nhóm chức năng (giáo viên có thể chỉnh trong /admin/access)
Access::guard($path);

$matched = false;

foreach ($routes as [$routeMethod, $pattern, $controllerName, $action]) {
    $params = [];
    if (!route_match($pattern, $path, $params)) {
        continue;
    }
    if ($routeMethod !== 'ANY' && $routeMethod !== $method) {
        continue;
    }

    $matched = true;

    // Chặn LFI: tên controller/action phải là định danh hợp lệ
    if (!preg_match('/^[A-Za-z0-9_]+$/', $controllerName) || !preg_match('/^[A-Za-z0-9_]+$/', $action)) {
        http_response_code(400);
        exit('Route không hợp lệ');
    }

    try {
        $controller = new $controllerName();
        $controller->{$action}($params);
    } catch (Throwable $th) {
        error_log('[hub] ' . $th->getMessage() . ' @ ' . $th->getFile() . ':' . $th->getLine());

        // Lỗi runtime: API trả JSON 503; trang HTML chuyển sang trang bảo trì
        // (trừ khi admin đang sửa lỗi hoặc MAINTENANCE_REDIRECT_ON_ERROR=0).
        if ($debug || Maintenance::canBypass()
            || !Maintenance::redirectOnError()
        ) {
            http_response_code(500);
            if ($debug) {
                echo '<pre>' . htmlspecialchars((string) $th) . '</pre>';
            } else {
                echo 'Đã xảy ra lỗi. Vui lòng thử lại sau.';
            }
        } else {
            Maintenance::redirectToMaintenance($path, 'error');
        }
    }
    break;
}

if (!$matched) {
    http_response_code(404);
    require __DIR__ . '/view/404.php';
}
