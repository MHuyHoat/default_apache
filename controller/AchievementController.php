<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/AchievementRepository.php';

class AchievementController extends Controller
{
    public function index(): void
    {
        $repo  = new AchievementRepository();
        $class = $this->query('class');

        $this->view('hub/achievements', [
            'nav'       => 'achievements',
            'title'     => 'Bảng vàng thành tích — Mai Huy Hoạt',
            'grouped'   => $repo->groupedByStudent($class ?: null),
            'classes'   => $repo->classes(),
            'class'     => $class,
            'total'     => $repo->totalAwards(),
        ]);
    }
}
