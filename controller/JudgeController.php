<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/ProblemRepository.php';
require_once __DIR__ . '/../service/JudgeService.php';

class JudgeController extends Controller
{
    public function index(): void
    {
        $repo = new ProblemRepository();
        $topic = $this->query('topic');

        $problems = $repo->publicList();
        $topics   = array_values(array_unique(array_filter(array_column($problems, 'topic'))));
        sort($topics);

        if ($topic !== '') {
            $problems = array_values(array_filter(
                $problems,
                static fn(array $p): bool => $p['topic'] === $topic
            ));
        }

        // Thống kê theo độ khó để hiển thị thanh tiến độ học
        $byDifficulty = ['easy' => 0, 'medium' => 0, 'hard' => 0];
        foreach ($repo->publicList() as $problem) {
            if (isset($byDifficulty[$problem['difficulty']])) {
                $byDifficulty[$problem['difficulty']]++;
            }
        }

        $this->view('hub/judge_list', [
            'nav'          => 'judge',
            'title'        => 'Luyện code Python — Mai Huy Hoạt',
            'problems'     => $problems,
            'topics'       => $topics,
            'topic'        => $topic,
            'byDifficulty' => $byDifficulty,
            'total'        => count($repo->publicList()),
            'available'    => (new JudgeService())->available(),
        ]);
    }

    public function show(array $params = []): void
    {
        $code = (string) ($params['code'] ?? '');
        $repo = new ProblemRepository();
        $problem = $repo->byCode($code);
        if (!$problem) {
            $this->redirect('/judge');
        }

        $this->view('hub/judge_problem', [
            'nav'      => 'judge',
            'title'    => $problem['code'] . ' - ' . $problem['title'],
            'problem'  => $problem,
            'samples'  => $repo->testcases((int) $problem['id'], true),
            'testCount'=> count($repo->testcases((int) $problem['id'])),
            'available'=> (new JudgeService())->available(),
        ]);
    }

    /** API chấm code: trả về JSON để JS hiển thị kết quả từng test. */
    public function run(array $params = []): void
    {
        $this->requirePost();

        $data      = $this->input();
        $problemId = (int) ($data['problem_id'] ?? 0);
        $source    = (string) ($data['source'] ?? '');
        $student   = Security::safeSegment((string) ($data['student'] ?? ''), '');

        if (trim($source) === '') {
            $this->json(['success' => false, 'error' => 'Bạn chưa nhập code.'], 422);
        }

        try {
            $result = (new JudgeService())->judge($problemId, $source, $student);
            $this->json(['success' => true] + $result);
        } catch (Throwable $th) {
            $this->json(['success' => false, 'error' => $th->getMessage()], 400);
        }
    }
}
