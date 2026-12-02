<?php

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../model/TeachingRepository.php';
require_once __DIR__ . '/../model/ContestRepository.php';

/**
 * Các chức năng giảng dạy: thời khoá biểu, lịch thi, ngân hàng câu hỏi,
 * tra cứu văn bằng số.
 */
class TeachingController extends Controller
{
    /* =========================================================
       Thời khoá biểu (công khai cho học sinh xem)
       ========================================================= */

    public function timetable(): void
    {
        $timetable = new TimetableRepository();
        $classes   = new ClassRepository();

        $this->view('hub/timetable', [
            'nav'      => 'timetable',
            'title'    => 'Thời khoá biểu — Mai Huy Hoạt',
            'grid'     => $timetable->grid(),
            'weekdays' => TimetableRepository::weekdays(),
            'classes'  => $classes->active(),
        ]);
    }

    /* =========================================================
       Lịch thi (công khai)
       ========================================================= */

    public function exams(): void
    {
        $repo = new ExamScheduleRepository();

        $this->view('hub/exams', [
            'nav'     => 'exams',
            'title'   => 'Lịch thi — Mai Huy Hoạt',
            'upcoming'=> $repo->upcoming(),
            'past'    => $repo->past(),
        ]);
    }

    /* =========================================================
       Tra cứu văn bằng số (công khai)
       ========================================================= */

    public function certificates(): void
    {
        $code    = strtoupper(trim($this->query('code')));
        $result  = null;
        $searched = $code !== '';

        if ($searched) {
            $result = (new CertificateRepository())->byCode($code);
        }

        $this->view('hub/certificates', [
            'nav'      => 'certificates',
            'title'    => 'Tra cứu chứng nhận — Mai Huy Hoạt',
            'code'     => $code,
            'result'   => $result,
            'searched' => $searched,
        ]);
    }

    /* =========================================================
       Ôn tập trắc nghiệm (công khai cho học sinh)
       ========================================================= */

    public function quiz(): void
    {
        $repo  = new QuestionRepository();
        $topic = $this->query('topic');

        $items = Database::all(
            "SELECT * FROM questions WHERE is_public = 1"
            . ($topic !== '' ? ' AND topic = ?' : '')
            . ' ORDER BY topic ASC, difficulty ASC, id ASC',
            $topic !== '' ? [$topic] : []
        );

        $this->view('hub/quiz', [
            'nav'    => 'quiz',
            'title'  => 'Ôn tập trắc nghiệm — Mai Huy Hoạt',
            'items'  => $items,
            'topics' => $repo->topics(),
            'topic'  => $topic,
        ]);
    }

    /* =========================================================
       ADMIN: Lớp học
       ========================================================= */

    public function adminClasses(): void
    {
        Security::requireTeacher();
        $repo = new ClassRepository();

        $this->view('admin/classes', [
            'nav'   => 'admin',
            'title' => 'Quản lý lớp học',
            'items' => $repo->all(),
            'edit'  => isset($_GET['edit']) ? $repo->find((int) $_GET['edit']) : null,
        ], 'admin_layout');
    }

    public function classSave(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new ClassRepository();
        $id   = (int) $this->post('id');
        $data = [
            'name'          => mb_substr($this->post('name'), 0, 80),
            'level'         => $this->post('level', 'thcs'),
            'room'          => mb_substr($this->post('room'), 0, 40),
            'teacher'       => mb_substr($this->post('teacher'), 0, 80),
            'student_count' => max(0, (int) $this->post('student_count')),
            'note'          => mb_substr($this->post('note'), 0, 400),
            'is_active'     => $this->post('is_active', '1') === '1' ? 1 : 0,
        ];

        if ($data['name'] === '') {
            $this->flash('error', 'Tên lớp không được để trống.');
            $this->redirect('/admin/classes');
        }

        $id > 0 ? $repo->update($id, $data) : $repo->create($data);
        $this->flash('success', $id > 0 ? 'Đã cập nhật lớp.' : 'Đã thêm lớp mới.');
        $this->redirect('/admin/classes');
    }

    public function classDelete(): void
    {
        $this->requirePost();
        Security::verifyCsrf();
        (new ClassRepository())->delete((int) $this->post('id'));
        $this->flash('success', 'Đã xoá lớp (kèm thời khoá biểu và điểm danh).');
        $this->redirect('/admin/classes');
    }

    /* =========================================================
       ADMIN: Thời khoá biểu
       ========================================================= */

    public function adminTimetable(): void
    {
        Security::requireTeacher();
        $repo = new TimetableRepository();

        $this->view('admin/timetable', [
            'nav'      => 'admin',
            'title'    => 'Thời khoá biểu',
            'grid'     => $repo->grid(),
            'weekdays' => TimetableRepository::weekdays(),
            'classes'  => (new ClassRepository())->active(),
            'edit'     => isset($_GET['edit']) ? $repo->find((int) $_GET['edit']) : null,
        ], 'admin_layout');
    }

    public function timetableSave(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new TimetableRepository();
        $id   = (int) $this->post('id');
        $data = [
            'class_id'   => (int) $this->post('class_id') ?: null,
            'weekday'    => max(1, min(7, (int) $this->post('weekday', '2'))),
            'start_time' => $this->post('start_time', '08:00'),
            'end_time'   => $this->post('end_time', '09:30'),
            'room'       => mb_substr($this->post('room'), 0, 40),
            'topic'      => mb_substr($this->post('topic'), 0, 200),
        ];

        if ($data['start_time'] >= $data['end_time']) {
            $this->flash('error', 'Giờ kết thúc phải sau giờ bắt đầu.');
            $this->redirect('/admin/timetable');
        }

        $id > 0 ? $repo->update($id, $data) : $repo->create($data);
        $this->flash('success', 'Đã lưu tiết học.');
        $this->redirect('/admin/timetable');
    }

    public function timetableDelete(): void
    {
        $this->requirePost();
        Security::verifyCsrf();
        (new TimetableRepository())->delete((int) $this->post('id'));
        $this->flash('success', 'Đã xoá tiết học.');
        $this->redirect('/admin/timetable');
    }

    /* =========================================================
       ADMIN: Lịch thi
       ========================================================= */

    public function adminExams(): void
    {
        Security::requireTeacher();
        $repo = new ExamScheduleRepository();

        $this->view('admin/exams', [
            'nav'   => 'admin',
            'title' => 'Lịch thi',
            'items' => $repo->all(),
            'edit'  => isset($_GET['edit']) ? $repo->find((int) $_GET['edit']) : null,
        ], 'admin_layout');
    }

    public function examSave(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new ExamScheduleRepository();
        $id   = (int) $this->post('id');
        $date = $this->post('exam_date');

        if ($this->post('title') === '' || $date === '') {
            $this->flash('error', 'Tên kỳ thi và ngày thi là bắt buộc.');
            $this->redirect('/admin/exams');
        }

        $data = [
            'title'        => mb_substr($this->post('title'), 0, 160),
            'class_name'   => mb_substr($this->post('class_name'), 0, 60),
            'exam_date'    => $date,
            'duration_min' => max(5, (int) $this->post('duration_min', '90')),
            'room'         => mb_substr($this->post('room'), 0, 40),
            'note'         => mb_substr($this->post('note'), 0, 400),
        ];

        $id > 0 ? $repo->update($id, $data) : $repo->create($data);
        $this->flash('success', $id > 0 ? 'Đã cập nhật lịch thi.' : 'Đã thêm lịch thi.');
        $this->redirect('/admin/exams');
    }

    public function examDelete(): void
    {
        $this->requirePost();
        Security::verifyCsrf();
        (new ExamScheduleRepository())->delete((int) $this->post('id'));
        $this->flash('success', 'Đã xoá lịch thi.');
        $this->redirect('/admin/exams');
    }

    /* =========================================================
       ADMIN: Điểm danh
       ========================================================= */

    public function adminAttendance(): void
    {
        Security::requireTeacher();
        $classId = (int) $this->query('class');
        $date    = $this->query('date') ?: date('Y-m-d');

        $attendance = new AttendanceRepository();
        $classes    = new ClassRepository();

        $this->view('admin/attendance', [
            'nav'     => 'admin',
            'title'   => 'Điểm danh',
            'classes' => $classes->active(),
            'classId' => $classId,
            'date'    => $date,
            'rows'    => $classId > 0 ? $attendance->forSession($classId, $date) : [],
            'summary' => $attendance->summary($classId ?: null),
            'statuses'=> AttendanceRepository::statuses(),
        ], 'admin_layout');
    }

    /** Lưu điểm danh cả buổi: mảng học sinh + trạng thái. */
    public function attendanceSave(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $classId = (int) $this->post('class_id');
        $date    = $this->post('session_date') ?: date('Y-m-d');
        $names   = $_POST['student_name'] ?? [];
        $states  = $_POST['status'] ?? [];
        $notes   = $_POST['note'] ?? [];

        if ($classId <= 0 || !is_array($names) || !$names) {
            $this->flash('error', 'Chưa chọn lớp hoặc danh sách học sinh trống.');
            $this->redirect('/admin/attendance?class=' . $classId . '&date=' . urlencode($date));
        }

        $repo = new AttendanceRepository();
        // Ghi đè buổi điểm danh này để tránh trùng
        Database::query('DELETE FROM attendance WHERE class_id = ? AND session_date = ?', [$classId, $date]);

        $saved = 0;
        foreach ($names as $i => $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            $status = (string) ($states[$i] ?? 'present');
            if (!array_key_exists($status, AttendanceRepository::statuses())) {
                $status = 'present';
            }
            $repo->create([
                'class_id'     => $classId,
                'session_date' => $date,
                'student_name' => mb_substr($name, 0, 80),
                'status'       => $status,
                'note'         => mb_substr((string) ($notes[$i] ?? ''), 0, 200),
            ]);
            $saved++;
        }

        $this->flash('success', "Đã lưu điểm danh $saved học sinh cho ngày " . date('d/m/Y', strtotime($date)) . '.');
        $this->redirect('/admin/attendance?class=' . $classId . '&date=' . urlencode($date));
    }

    /* =========================================================
       ADMIN: Ngân hàng câu hỏi
       ========================================================= */

    public function adminQuestions(): void
    {
        Security::requireTeacher();
        $repo = new QuestionRepository();

        $filters = [];
        $topic = $this->query('topic');
        if ($topic !== '') {
            $filters['topic'] = $topic;
        }

        $this->view('admin/questions', [
            'nav'      => 'admin',
            'title'    => 'Ngân hàng câu hỏi',
            'items'    => $repo->all($filters),
            'matrix'   => $repo->matrix(),
            'topics'   => $repo->topics(),
            'topic'    => $topic,
            'edit'     => isset($_GET['edit']) ? $repo->find((int) $_GET['edit']) : null,
        ], 'admin_layout');
    }

    public function questionSave(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new QuestionRepository();
        $id   = (int) $this->post('id');
        $data = [
            'topic'       => mb_substr($this->post('topic'), 0, 80),
            'level'       => $this->post('level', 'thcs'),
            'difficulty'  => $this->post('difficulty', 'easy'),
            'content'     => mb_substr($this->post('content'), 0, 2000),
            'option_a'    => mb_substr($this->post('option_a'), 0, 400),
            'option_b'    => mb_substr($this->post('option_b'), 0, 400),
            'option_c'    => mb_substr($this->post('option_c'), 0, 400),
            'option_d'    => mb_substr($this->post('option_d'), 0, 400),
            'answer'      => strtoupper($this->post('answer', 'A')),
            'explanation' => mb_substr($this->post('explanation'), 0, 1200),
            'is_public'   => $this->post('is_public', '0') === '1' ? 1 : 0,
        ];

        if ($data['content'] === '' || !in_array($data['answer'], ['A', 'B', 'C', 'D'], true)) {
            $this->flash('error', 'Nội dung câu hỏi bắt buộc, đáp án phải là A/B/C/D.');
            $this->redirect('/admin/questions');
        }

        $id > 0 ? $repo->update($id, $data) : $repo->create($data);
        $this->flash('success', $id > 0 ? 'Đã cập nhật câu hỏi.' : 'Đã thêm câu hỏi.');
        $this->redirect('/admin/questions');
    }

    public function questionDelete(): void
    {
        $this->requirePost();
        Security::verifyCsrf();
        (new QuestionRepository())->delete((int) $this->post('id'));
        $this->flash('success', 'Đã xoá câu hỏi.');
        $this->redirect('/admin/questions');
    }

    /* =========================================================
       ADMIN: Văn bằng số
       ========================================================= */

    public function adminCertificates(): void
    {
        Security::requireTeacher();
        $repo = new CertificateRepository();

        $this->view('admin/certificates', [
            'nav'   => 'admin',
            'title' => 'Chứng nhận số',
            'items' => $repo->all(),
            'edit'  => isset($_GET['edit']) ? $repo->find((int) $_GET['edit']) : null,
        ], 'admin_layout');
    }

    public function certificateSave(): void
    {
        $this->requirePost();
        Security::verifyCsrf();

        $repo = new CertificateRepository();
        $id   = (int) $this->post('id');
        $code = $this->post('code') ?: CertificateRepository::generateCode();

        if ($this->post('student_name') === '' || $this->post('title') === '') {
            $this->flash('error', 'Tên học sinh và tên chứng nhận là bắt buộc.');
            $this->redirect('/admin/certificates');
        }

        $data = [
            'code'         => strtoupper(mb_substr($code, 0, 40)),
            'student_name' => mb_substr($this->post('student_name'), 0, 120),
            'title'        => mb_substr($this->post('title'), 0, 200),
            'issuer'       => mb_substr($this->post('issuer'), 0, 120),
            'issued_on'    => $this->post('issued_on') ?: date('Y-m-d'),
            'score'        => mb_substr($this->post('score'), 0, 40),
            'note'         => mb_substr($this->post('note'), 0, 400),
            'is_public'    => $this->post('is_public', '1') === '1' ? 1 : 0,
        ];

        if ($id > 0) {
            $repo->update($id, $data);
            $this->flash('success', 'Đã cập nhật chứng nhận.');
        } else {
            if (Database::one('SELECT id FROM certificates WHERE code = ?', [$data['code']])) {
                $this->flash('error', 'Mã chứng nhận đã tồn tại.');
                $this->redirect('/admin/certificates');
            }
            $repo->create($data);
            $this->flash('success', 'Đã cấp chứng nhận với mã ' . $data['code'] . '.');
        }
        $this->redirect('/admin/certificates');
    }

    public function certificateDelete(): void
    {
        $this->requirePost();
        Security::verifyCsrf();
        (new CertificateRepository())->delete((int) $this->post('id'));
        $this->flash('success', 'Đã xoá chứng nhận.');
        $this->redirect('/admin/certificates');
    }
}
