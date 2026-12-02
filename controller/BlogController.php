<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/ContentRepository.php';

class BlogController extends Controller
{
    public function index(): void
    {
        $this->view('hub/blog', [
            'nav'   => 'blog',
            'title' => 'Góc viết — Mai Huy Hoạt',
            'posts' => (new PostRepository())->publicList(50),
        ]);
    }

    public function show(array $params = []): void
    {
        $slug = (string) ($params['slug'] ?? '');
        $post = (new PostRepository())->bySlug($slug);
        if (!$post || (int) $post['is_public'] !== 1) {
            $this->redirect('/blog');
        }

        $this->view('hub/post', [
            'nav'   => 'blog',
            'title' => $post['title'] . ' — Mai Huy Hoạt',
            'post'  => $post,
        ]);
    }
}
