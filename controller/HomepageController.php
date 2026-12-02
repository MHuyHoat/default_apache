<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/ContestRepository.php';
require_once __DIR__ . '/../model/DmojRepository.php';
require_once __DIR__ . '/../model/ContentRepository.php';
require_once __DIR__ . '/../model/AchievementRepository.php';

/**
 * Trang chủ. Giáo viên đổi được trang chủ hiển thị gì ở /admin/homepage:
 *   - hero title / subtitle
 *   - bật/tắt từng khối (kỳ thi, tài liệu, DMOJ)
 *   - ghim một kỳ thi nổi bật (VD: kỳ thi HSG)
 */
class HomepageController extends Controller
{
    public function index(): void
    {
        $contests    = new ContestRepository();
        $dmojRepo    = new DmojProblemRepository();
        $lessonsRepo = new LessonRepository();

        $showContests = Database::setting('home_show_contests', '1') === '1';
        $showLessons  = Database::setting('home_show_lessons', '1') === '1';
        $showDmoj     = Database::setting('home_show_dmoj', '1') === '1';
        $featuredId   = (int) Database::setting('home_show_featured_exam', '0');

        // Kỳ thi nổi bật (ghim) hoặc kỳ thi đang mở
        $featured = $featuredId > 0 ? $contests->find($featuredId) : null;
        $openContests = $contests->openContests();

        $stats = [
            'open_contests' => count($openContests),
            'submissions'   => (int) Database::scalar('SELECT COUNT(*) FROM submissions', [], 0),
            'problems'      => (int) Database::scalar('SELECT COUNT(*) FROM dmoj_problems WHERE is_published = 1', [], 0),
            'judge_runs'    => (int) Database::scalar('SELECT COUNT(*) FROM dmoj_submissions', [], 0),
            'achievements'  => (new AchievementRepository())->totalAwards(),
        ];

        $this->view('hub/home', [
            'nav'          => 'home',
            'title'        => Database::setting('home_hero_title', 'Mai Huy Hoạt — Giáo viên Tin học'),
            'heroTitle'    => Database::setting('home_hero_title', 'Dạy lập trình bằng sản phẩm thật'),
            'heroSubtitle' => Database::setting('home_hero_subtitle', ''),
            'bannerNote'   => Database::setting('home_banner_note', ''),
            'stats'        => $stats,
            'featured'     => $featured,
            'openContests' => $showContests ? array_slice($openContests, 0, 3) : [],
            'lessons'      => $showLessons ? array_slice($lessonsRepo->withFiles(), 0, 4) : [],
            'problems'     => $showDmoj ? array_slice(
                array_values(array_filter($dmojRepo->published(), fn($p) => (int) $p['is_featured'] === 1)),
                0, 6
            ) : [],
            'signedIn'     => Security::check(),
        ]);
    }

    public function admin(): void
    {
        Security::requireTeacher();

        $contests = (new ContestRepository())->all();

        $this->view('admin/homepage', [
            'nav'      => 'admin',
            'title'    => 'Trang chủ',
            'contests' => $contests,
            'settings' => [
                'hero_title'    => Database::setting('home_hero_title', ''),
                'hero_subtitle' => Database::setting('home_hero_subtitle', ''),
                'banner_note'   => Database::setting('home_banner_note', ''),
                'show_contests' => Database::setting('home_show_contests', '1'),
                'show_lessons'  => Database::setting('home_show_lessons', '1'),
                'show_dmoj'     => Database::setting('home_show_dmoj', '1'),
                'featured_exam' => (int) Database::setting('home_show_featured_exam', '0'),
            ],
        ], 'admin_layout');
    }

    public function save(): void
    {
        Security::requireTeacher();
        $this->requirePost();
        Security::verifyCsrf();

        Database::setSetting('home_hero_title', mb_substr($this->post('hero_title'), 0, 200));
        Database::setSetting('home_hero_subtitle', mb_substr($this->post('hero_subtitle'), 0, 500));
        Database::setSetting('home_banner_note', mb_substr($this->post('banner_note'), 0, 300));
        Database::setSetting('home_show_contests', $this->post('show_contests') === '1' ? '1' : '0');
        Database::setSetting('home_show_lessons', $this->post('show_lessons') === '1' ? '1' : '0');
        Database::setSetting('home_show_dmoj', $this->post('show_dmoj') === '1' ? '1' : '0');
        Database::setSetting('home_show_featured_exam', (string) max(0, (int) $this->post('featured_exam')));

        $this->flash('success', 'Đã lưu cấu hình trang chủ.');
        $this->redirect('/admin/homepage');
    }
}
