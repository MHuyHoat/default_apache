<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/ResourceRepository.php';
require_once __DIR__ . '/../model/AchievementRepository.php';
require_once __DIR__ . '/../model/ContestRepository.php';
require_once __DIR__ . '/../model/ContentRepository.php';
require_once __DIR__ . '/../model/ProblemRepository.php';

class HubController extends Controller
{
    public function index(): void
    {
        $resources       = new ResourceRepository();
        $achievements    = new AchievementRepository();
        $contests        = new ContestRepository();
        $posts           = new PostRepository();

        $stats = [
            'open_contests' => count($contests->openContests()),
            'submissions'   => (int) Database::scalar('SELECT COUNT(*) FROM submissions', [], 0),
            'problems'      => (int) Database::scalar('SELECT COUNT(*) FROM problems WHERE is_public = 1', [], 0),
            'judge_runs'    => (int) Database::scalar('SELECT COUNT(*) FROM judge_runs', [], 0),
            'achievements'  => $achievements->count(),
        ];

        $this->view('hub/home', [
            'nav'          => 'home',
            'title'        => 'Mai Huy Hoạt — Giáo viên Tin học & Backend Developer',
            'stats'        => $stats,
            'openContests' => array_slice($contests->openContests(), 0, 3),
            'lessons'      => array_slice((new LessonRepository())->withFiles(), 0, 4),
            'problems'     => array_slice((new ProblemRepository())->publicList(), 0, 5),
        ]);
    }

    public function cv(): void
    {
        $this->view('hub/cv', [
            'nav'   => 'cv',
            'title' => 'CV — Mai Huy Hoạt',
        ]);
    }
}
