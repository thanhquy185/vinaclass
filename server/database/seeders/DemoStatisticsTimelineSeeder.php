<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Gives the local demo exams a deterministic, chronological history for reports.
 * It deliberately leaves exams and attempts outside the known fixtures alone.
 */
class DemoStatisticsTimelineSeeder extends Seeder
{
    private const SUBJECTS = [
        'Lập trình C', 'Cấu trúc dữ liệu và giải thuật',
        'Lập trình hướng đối tượng', 'Cơ sở dữ liệu', 'Hệ điều hành',
        'Mạng máy tính', 'Phân tích thiết kế hệ thống', 'Lập trình Java',
        'Lập trình Web', 'Phát triển ứng dụng Web',
    ];

    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            return;
        }

        $fixtures = $this->fixtures();
        if (app()->environment('local')) {
            $this->backup($fixtures);
        }

        DB::transaction(function () use ($fixtures): void {
            foreach ($fixtures as $subjectIndex => $fixture) {
                $firstStart = Carbon::parse(sprintf('2026-%02d-04 08:00:00', $subjectIndex + 1));
                $questionDate = $firstStart->copy()->subMonthNoOverflow()->startOfMonth();

                foreach ($fixture['questions'] as $index => $question) {
                    $created = $questionDate->copy()->addDays(2 + ($index % 19))
                        ->setTime(9 + ($index % 7), ($index * 7) % 60);
                    DB::table('questions')->where('id', $question->id)->update([
                        'created_at' => $created, 'updated_at' => $created,
                    ]);
                    DB::table('answer_options')->where('question_id', $question->id)->update([
                        'created_at' => $created->copy()->addMinutes(1),
                        'updated_at' => $created->copy()->addMinutes(1),
                    ]);
                }

                foreach ($fixture['exams'] as $examIndex => $exam) {
                    $newStart = $firstStart->copy()->addDays($examIndex * 7);
                    $oldStart = Carbon::parse($exam->start_time);
                    $oldEnd = Carbon::parse($exam->end_time);
                    $seconds = $oldStart->diffInSeconds($newStart, false);
                    $newEnd = $oldEnd->copy()->addSeconds($seconds);
                    $created = $newStart->copy()->subDays(10);

                    DB::table('exams')->where('id', $exam->id)->update([
                        'start_time' => $newStart, 'end_time' => $newEnd,
                        'created_at' => $created, 'updated_at' => $created,
                    ]);
                    DB::table('exam_configurations')->where('exam_id', $exam->id)->update([
                        'created_at' => $created->copy()->addMinutes(5),
                        'updated_at' => $created->copy()->addMinutes(5),
                    ]);

                    foreach ($fixture['assignments'][$exam->id] as $assignment) {
                        DB::table('exam_assignments')
                            ->where('exam_id', $exam->id)
                            ->where('course_group_id', $assignment->course_group_id)
                            ->update([
                                'start_time' => Carbon::parse($assignment->start_time)->addSeconds($seconds),
                                'end_time' => Carbon::parse($assignment->end_time)->addSeconds($seconds),
                            ]);
                    }

                    foreach ($fixture['links'][$exam->id] as $linkIndex => $link) {
                        $linked = $created->copy()->addDay()->addMinutes($linkIndex + 1);
                        DB::table('exam_questions')
                            ->where('exam_id', $exam->id)
                            ->where('question_id', $link->question_id)
                            ->update(['created_at' => $linked, 'updated_at' => $linked]);
                    }

                    foreach ($fixture['attempts'][$exam->id] as $attempt) {
                        $oldAttemptStart = Carbon::parse($attempt->start_time);
                        $started = $newStart->copy()->setTimeFromTimeString($oldAttemptStart->format('H:i:s'));
                        $submitted = $attempt->submission_time
                            ? $started->copy()->addSeconds($oldAttemptStart->diffInSeconds(Carbon::parse($attempt->submission_time), false))
                            : null;
                        $deadline = $attempt->deadline_at
                            ? $started->copy()->addSeconds($oldAttemptStart->diffInSeconds(Carbon::parse($attempt->deadline_at), false))
                            : null;
                        DB::table('exam_attempts')->where('id', $attempt->id)->update([
                            'start_time' => $started, 'submission_time' => $submitted,
                            'deadline_at' => $deadline, 'created_at' => $started,
                            'updated_at' => $submitted ?? $started,
                        ]);
                        $answerTime = $submitted ?? $started;
                        DB::table('exam_attempt_answers')->where('exam_attempt_id', $attempt->id)->update([
                            'created_at' => $answerTime, 'updated_at' => $answerTime,
                        ]);
                    }
                }
            }
        });
    }

    private function fixtures(): array
    {
        $fixtures = [];
        foreach (self::SUBJECTS as $subjectIndex => $name) {
            $subject = DB::table('subjects')->where('subject_name', $name)->first();
            if (!$subject) {
                throw new RuntimeException("Missing demo subject: {$name}");
            }
            $names = [
                "Kiểm tra thường xuyên 1 - {$name}",
                "Kiểm tra thường xuyên 2 - {$name}",
                "Đề thi giữa kỳ {$name}",
                "Đề thi cuối kỳ {$name}",
            ];
            $exams = [];
            $assignments = [];
            $links = [];
            $attempts = [];
            foreach ($names as $examName) {
                $matches = DB::table('exams')->where('subject_id', $subject->id)
                    ->where('exam_name', $examName)->get();
                if ($matches->count() !== 1) {
                    throw new RuntimeException("Expected exactly one demo exam: {$examName}");
                }
                $exam = $matches->first();
                $exams[] = $exam;
                $assignments[$exam->id] = DB::table('exam_assignments')
                    ->where('exam_id', $exam->id)->get()->all();
                $links[$exam->id] = DB::table('exam_questions')
                    ->where('exam_id', $exam->id)->orderBy('question_order')->get()->all();
                $attempts[$exam->id] = DB::table('exam_attempts')
                    ->join('users', 'users.id', '=', 'exam_attempts.student_id')
                    ->where('exam_id', $exam->id)
                    ->where('exam_attempts.status', 'SUBMITTED')
                    ->whereIn('users.username', array_merge(array_map(
                        fn (int $number): string => sprintf('31235601%02d', $number),
                        range(1, 20)
                    ), ['sinhvien', '3194758206']))
                    ->select('exam_attempts.*')->get()->all();
            }
            $questions = DB::table('questions')->where('subject_id', $subject->id)
                ->orderBy('id')->get()->all();
            $expectedQuestions = $subjectIndex < 2 ? 26 : 10;
            if (count($questions) !== $expectedQuestions) {
                throw new RuntimeException("Unexpected question count for demo subject: {$name}");
            }
            $fixtures[] = compact('exams', 'assignments', 'links', 'attempts', 'questions');
        }

        $counts = collect($fixtures)->reduce(function (array $total, array $fixture): array {
            $total['exams'] += count($fixture['exams']);
            $total['assignments'] += array_sum(array_map('count', $fixture['assignments']));
            $total['links'] += array_sum(array_map('count', $fixture['links']));
            $total['attempts'] += array_sum(array_map('count', $fixture['attempts']));
            return $total;
        }, ['exams' => 0, 'assignments' => 0, 'links' => 0, 'attempts' => 0]);
        if ($counts !== ['exams' => 40, 'assignments' => 80, 'links' => 320, 'attempts' => 810]) {
            throw new RuntimeException('Demo timeline fixture counts changed; no dates were updated.');
        }

        return $fixtures;
    }

    private function backup(array $fixtures): void
    {
        $examIds = collect($fixtures)->flatMap(fn ($fixture) => array_column($fixture['exams'], 'id'))->all();
        $questionIds = collect($fixtures)->flatMap(fn ($fixture) => array_column($fixture['questions'], 'id'))->all();
        $attemptIds = collect($fixtures)->flatMap(fn ($fixture) => collect($fixture['attempts'])
            ->flatMap(fn ($attempts) => array_column($attempts, 'id')))->all();
        $tables = [
            'exams' => ['id', $examIds],
            'exam_configurations' => ['exam_id', $examIds],
            'exam_assignments' => ['exam_id', $examIds],
            'exam_questions' => ['exam_id', $examIds],
            'questions' => ['id', $questionIds],
            'answer_options' => ['question_id', $questionIds],
            'exam_attempts' => ['id', $attemptIds],
            'exam_attempt_answers' => ['exam_attempt_id', $attemptIds],
        ];
        $snapshot = [];
        foreach ($tables as $table => [$key, $ids]) {
            $snapshot[$table] = DB::table($table)->whereIn($key, $ids)->get()->all();
        }
        $path = storage_path('app/demo-timeline-backup-' . now()->format('Ymd-His') . '.json');
        $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $json) === false) {
            throw new RuntimeException('Could not back up the local demo timeline.');
        }
        $this->command?->info("Demo timeline backup: {$path}");
    }
}
