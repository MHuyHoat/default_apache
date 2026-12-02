<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/ResourceRepository.php';

class ResourceController extends Controller
{
    public function index(): void
    {
        $repo     = new ResourceRepository();
        $category = $this->query('category');

        $this->view('hub/resources', [
            'nav'         => 'resources',
            'title'       => 'Kho tài nguyên — Mai Huy Hoạt',
            'resources'   => $repo->publicList($category ?: null),
            'category'    => $category,
            'categories'  => Database::all(
                'SELECT category, COUNT(*) AS total FROM resources WHERE is_public = 1 GROUP BY category ORDER BY category'
            ),
        ]);
    }

    /** Ghi nhận lượt click để biết tài nguyên nào hữu ích. */
    public function click(): void
    {
        $this->requirePost();
        $data = $this->input();
        $id   = (int) ($data['id'] ?? 0);
        if ($id > 0) {
            (new ResourceRepository())->trackClick($id);
        }
        $this->json(['success' => true]);
    }
}
