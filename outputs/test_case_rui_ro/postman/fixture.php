<?php

use App\Jobs\SubmitTestJob;
use App\Models\CourseGroup;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamConfiguration;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\Role;
use App\Models\Subject;
use App\Models\TeacherSubject;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!app()->environment('testing') || !in_array(config('database.connections.mysql.database'), ['vinaclass_test', 'vinaclass_restore'], true)) {
    throw new LogicException('Run this fixture only in the disposable VinaClass demo environment.');
}

if (($argv[1] ?? '') === 'snapshot') {
    $snapshot = [];
    foreach (['course_groups', 'course_group_students', 'exams', 'exam_attempts', 'exam_attempt_answers'] as $table) {
        $query = DB::table($table);
        if ($table === 'course_group_students') {
            $query->orderBy('course_group_id')->orderBy('student_id');
        } elseif ($table === 'exam_attempt_answers') {
            $query->orderBy('exam_attempt_id')->orderBy('question_id');
        } else {
            $query->orderBy('id');
        }
        $snapshot[$table] = $query->get()->all();
    }
    echo json_encode($snapshot, JSON_THROW_ON_ERROR);
    exit;
}

if (($argv[1] ?? '') === 'load') {
    $size = (int) ($argv[2] ?? 5);
    if ($size < 2 || $size > 100) {
        throw new InvalidArgumentException('Use 2–100 local test students.');
    }
    $group = CourseGroup::query()->where('group_name', 'TEST-A')->firstOrFail();
    $question = Question::query()->where('question_content', '2 + 2 = ?')->firstOrFail();
    $exam = makeExam($group, $question, 'Load ' . bin2hex(random_bytes(4)));
    $accounts = User::query()->where('username', 'like', 'load-sv-%')->orderBy('username')->limit($size)->get();
    $sessions = $accounts->map(function (User $student): array {
        $session = app(AuthSessionService::class)->issueForUser($student, Request::create('/api/login', 'POST'));
        return ['studentId' => $student->id, 'token' => $session['access_token']];
    });
    echo json_encode([
        'exam' => $exam->id,
        'question' => $question->id,
        'answer' => $question->answerOptions()->where('is_correct_answer', true)->value('id'),
        'sessions' => $sessions->all(),
    ], JSON_THROW_ON_ERROR);
    exit;
}

if (($argv[1] ?? '') === 'queue-expired') {
    $group = CourseGroup::query()->where('group_name', 'TEST-A')->firstOrFail();
    $question = Question::query()->where('question_content', '2 + 2 = ?')->firstOrFail();
    $student = User::query()->where('username', 'demo-sv-a')->firstOrFail();
    $exam = makeExam($group, $question, 'Queue ' . bin2hex(random_bytes(4)));
    $attempt = makeExpiredAttempt($student, $exam, $question);
    SubmitTestJob::dispatch($attempt->id)->onConnection('database')->onQueue('qa-expired');
    echo $attempt->id;
    exit;
}

function makeUser(string $username, string $role, string $password): User
{
    return User::query()->create([
        'username' => $username,
        'email' => $username . '@example.test',
        'password' => $password,
        'role_id' => Role::query()->where('code', $role)->firstOrFail()->id,
    ]);
}

function makeExam(CourseGroup $group, Question $question, string $name): Exam
{
    $exam = Exam::query()->create([
        'subject_id' => $group->subject_id, 'creator_id' => $group->teacher_id,
        'exam_name' => $name, 'start_time' => now()->subHour(),
        'end_time' => now()->addHour(), 'duration_minutes' => 20,
    ]);
    $group->exams()->attach($exam->id, [
        'start_time' => $exam->start_time, 'end_time' => $exam->end_time,
    ]);
    ExamQuestion::query()->create([
        'question_id' => $question->id, 'exam_id' => $exam->id,
        'question_order' => 1, 'score' => 10,
    ]);
    ExamConfiguration::query()->create([
        'exam_id' => $exam->id, 'is_enable_resume' => true,
        'show_score' => true, 'show_detail_results' => true,
    ]);
    return $exam;
}

function makeExpiredAttempt(User $student, Exam $exam, Question $question): ExamAttempt
{
    $attempt = ExamAttempt::query()->create([
        'student_id' => $student->id, 'exam_id' => $exam->id,
        'start_time' => now()->subMinutes(21), 'deadline_at' => now()->subMinute(), 'status' => 'IN_PROGRESS',
    ]);
    $attempt->examAttemptAnswers()->create([
        'question_id' => $question->id,
        'answer_option_id' => $question->answerOptions()->where('is_correct_answer', true)->value('id'),
        'is_selected_correct' => true, 'score' => 10,
    ]);
    return $attempt;
}

$password = getenv('DEMO_PASSWORD');
$admin = makeUser('demo-admin', 'ADMIN', $password);
$teacherA = makeUser('demo-gv-a', 'TEACHER', $password);
$teacherB = makeUser('demo-gv-b', 'TEACHER', $password);
$student = makeUser('demo-sv-a', 'STUDENT', $password);
$otherStudent = makeUser('demo-sv-b', 'STUDENT', $password);
$subject = Subject::query()->create(['subject_code' => 'DEMOQA', 'subject_name' => 'Demo kiểm thử', 'credit_count' => 3]);

$groups = [];
foreach (['A' => $teacherA, 'B' => $teacherB] as $suffix => $teacher) {
    TeacherSubject::query()->create(['teacher_id' => $teacher->id, 'subject_id' => $subject->id]);
    $groups[$suffix] = CourseGroup::query()->create([
        'subject_id' => $subject->id, 'teacher_id' => $teacher->id, 'group_name' => "TEST-{$suffix}",
        'join_code' => "DEMOGRP{$suffix}", 'semester' => 1, 'academic_year' => 2026,
    ]);
}
$student->courseGroups()->attach($groups['A']->id);
$otherStudent->courseGroups()->attach($groups['B']->id);
for ($i = 1; $i <= 100; ++$i) {
    $loadStudent = makeUser(sprintf('load-sv-%03d', $i), 'STUDENT', $password);
    $loadStudent->courseGroups()->attach($groups['A']->id);
}
$question = Question::query()->create([
    'subject_id' => $subject->id, 'creator_id' => $teacherA->id,
    'question_content' => '2 + 2 = ?', 'status' => 'private',
]);
$correct = $question->answerOptions()->create(['option_content' => '4', 'is_correct_answer' => true]);
$wrong = $question->answerOptions()->create(['option_content' => '5', 'is_correct_answer' => false]);
$expiredExam = makeExam($groups['A'], $question, 'Đề đã hết giờ');
$expired = makeExpiredAttempt($student, $expiredExam, $question);
echo json_encode([
    'adminLogin' => $admin->username, 'teacherALogin' => $teacherA->username, 'teacherBLogin' => $teacherB->username,
    'studentLogin' => $student->username, 'otherStudentLogin' => $otherStudent->username,
    'teacherAId' => $teacherA->id, 'studentId' => $student->id,
    'subjectId' => $subject->id, 'groupAId' => $groups['A']->id, 'groupBId' => $groups['B']->id,
    'questionId' => $question->id, 'correctId' => $correct->id, 'wrongId' => $wrong->id,
    'expiredExamId' => $expiredExam->id, 'expiredAttemptId' => $expired->id,
], JSON_THROW_ON_ERROR);

