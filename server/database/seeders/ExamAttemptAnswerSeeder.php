<?php

namespace Database\Seeders;

use App\Models\AnswerOption;
use App\Models\Chapter;
use App\Models\Difficulty;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptAnswer;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ExamAttemptAnswerSeeder extends Seeder
{
    /** These are synthetic demo answers, never a reconstruction of real student choices. */
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            return;
        }

        DB::transaction(function (): void {
            $cExam = Exam::query()->where('exam_name', 'Đề thi giữa kỳ Lập trình C')->first();
            $dsaExam = Exam::query()->where('exam_name', 'Đề thi giữa kỳ Cấu trúc dữ liệu và giải thuật')->first();
            $oopExam = Exam::query()->where('exam_name', 'Đề thi giữa kỳ Lập trình hướng đối tượng')->first();
            $oopFinal = Exam::query()->where('exam_name', 'Đề thi cuối kỳ Lập trình hướng đối tượng')->first();
            $databaseExam = Exam::query()->where('exam_name', 'Đề thi giữa kỳ Cơ sở dữ liệu')->first();
            $databaseFinal = Exam::query()->where('exam_name', 'Đề thi cuối kỳ Cơ sở dữ liệu')->first();
            if (!$cExam || !$dsaExam || !$oopExam || !$oopFinal || !$databaseExam || !$databaseFinal) {
                throw new RuntimeException('Thiếu đề thi mẫu để tạo dữ liệu bài làm.');
            }

            $this->ensureOopQuestions($oopExam);
            $this->attachQuestions($oopExam, $oopFinal);
            $this->ensureDatabaseQuestions($databaseExam);
            $this->attachQuestions($databaseExam, $databaseFinal);

            $demoExamIds = Exam::query()->whereBetween('id', [1, 8])->pluck('id')->all();
            if (count($demoExamIds) !== 8) {
                throw new RuntimeException('Thiếu đề thi của bốn lớp mẫu.');
            }
            $this->normalizeDemoClassAssignments($demoExamIds);
            $this->seedMissingDemoAttempts($demoExamIds);

            // Only replace recognizable synthetic placeholders that have no answer details.
            $attempts = ExamAttempt::query()
                ->whereIn('exam_id', $demoExamIds)
                ->where('status', 'SUBMITTED')
                ->where('total_score', 8.75)
                ->where('correct_answer_count', 35)
                ->whereDoesntHave('examAttemptAnswers')
                ->orderBy('id')
                ->get();

            $exams = Exam::query()
                ->with('questions.answerOptions')
                ->whereIn('id', $demoExamIds)
                ->get()
                ->keyBy('id');

            foreach ($attempts as $attempt) {
                $exam = $exams->get($attempt->exam_id);
                $questions = $exam?->questions;
                if (!$questions || $questions->count() !== 10) {
                    throw new RuntimeException("Đề thi {$attempt->exam_id} không có đủ 10 câu hỏi mẫu.");
                }

                $correctTarget = 6 + (($attempt->student_id + $attempt->exam_id) % 5);
                $correctCount = 0;
                $totalScore = 0;
                $startTime = $exam->start_time->copy()->addMinutes($attempt->student_id % 4);
                $submissionTime = $startTime->copy()->addMinutes(18 + ($attempt->student_id % 6));
                $answerRows = [];

                foreach ($questions->values() as $index => $question) {
                    $correctOption = $question->answerOptions->firstWhere('is_correct_answer', true);
                    $wrongOptions = $question->answerOptions->where('is_correct_answer', false)->values();
                    if (!$correctOption || $wrongOptions->isEmpty()) {
                        throw new RuntimeException("Câu hỏi {$question->id} thiếu đáp án mẫu.");
                    }

                    $isCorrect = (($index + $attempt->student_id) % 10) < $correctTarget;
                    $selected = $isCorrect
                        ? $correctOption
                        : $wrongOptions[($attempt->student_id + $index) % $wrongOptions->count()];
                    $score = $isCorrect ? (float) ($question->pivot->score ?? $question->default_score) : 0;
                    $correctCount += (int) $isCorrect;
                    $totalScore += $score;

                    $answerRows[] = [
                        'exam_attempt_id' => $attempt->id,
                        'question_id' => $question->id,
                        'answer_option_id' => $selected->id,
                        'is_selected_correct' => $isCorrect,
                        'score' => $score,
                        'created_at' => $submissionTime,
                        'updated_at' => $submissionTime,
                    ];
                }

                ExamAttemptAnswer::query()->insert($answerRows);
                $attempt->update([
                    'start_time' => $startTime,
                    'submission_time' => $submissionTime,
                    'total_score' => round($totalScore, 2),
                    'correct_answer_count' => $correctCount,
                ]);
            }

            $this->seedUnfinishedAttempts($exams, [$cExam->id, $dsaExam->id]);
        });
    }

    private function seedUnfinishedAttempts($exams, array $examIds): void
    {
        $student = User::query()->where('username', 'sinhvien')->first();
        if (!$student) {
            return;
        }

        $attempts = ExamAttempt::query()
            ->where('student_id', $student->id)
            ->whereIn('exam_id', $examIds)
            ->whereIn('status', ['IN_PROGRESS', 'SAVED', 'CANCELLED'])
            ->whereDoesntHave('examAttemptAnswers')
            ->get();

        foreach ($attempts as $attempt) {
            $questions = $exams->get($attempt->exam_id)?->questions;
            if (!$questions || $questions->count() !== 10) {
                throw new RuntimeException("Đề thi {$attempt->exam_id} không có đủ câu hỏi mẫu.");
            }

            $answeredCount = match ($attempt->status) {
                'SAVED' => 4,
                'CANCELLED' => 3,
                default => 2,
            };
            $answerRows = [];
            foreach ($questions->values() as $index => $question) {
                $correctOption = $question->answerOptions->firstWhere('is_correct_answer', true);
                $wrongOption = $question->answerOptions->firstWhere('is_correct_answer', false);
                if (!$correctOption || !$wrongOption) {
                    throw new RuntimeException("Câu hỏi {$question->id} thiếu đáp án mẫu.");
                }

                $answered = $index < $answeredCount;
                $isCorrect = $answered && ($index % 3 !== 0);
                $selected = $answered ? ($isCorrect ? $correctOption : $wrongOption) : null;
                $answerRows[] = [
                    'exam_attempt_id' => $attempt->id,
                    'question_id' => $question->id,
                    'answer_option_id' => $selected?->id,
                    'is_selected_correct' => $answered ? $isCorrect : null,
                    'score' => $answered && $isCorrect
                        ? (float) ($question->pivot->score ?? $question->default_score)
                        : ($answered ? 0 : null),
                    'created_at' => $attempt->start_time,
                    'updated_at' => $attempt->updated_at,
                ];
            }

            ExamAttemptAnswer::query()->insert($answerRows);
            $attempt->update(['total_score' => null, 'correct_answer_count' => null]);
        }
    }

    private function normalizeDemoClassAssignments(array $examIds): void
    {
        // The original fixture assigned exams by group ID, but each subject has two groups.
        // Copy existing demo enrollment into the previously empty OOP/DB groups so their
        // historical attempts and new results belong to a matching class.
        foreach ([5 => 3, 7 => 4] as $targetGroupId => $sourceGroupId) {
            if (DB::table('course_group_students')->where('course_group_id', $targetGroupId)->exists()) {
                continue;
            }
            foreach (DB::table('course_group_students')->where('course_group_id', $sourceGroupId)->pluck('student_id') as $studentId) {
                DB::table('course_group_students')->insertOrIgnore([
                    'student_id' => $studentId,
                    'course_group_id' => $targetGroupId,
                ]);
            }
        }

        foreach ([1, 2, 3, 4, 5, 7] as $groupId) {
            $subjectId = DB::table('course_groups')->where('id', $groupId)->value('subject_id');
            $matchingExams = Exam::query()->whereIn('id', $examIds)
                ->where('subject_id', $subjectId)->get();
            if ($matchingExams->count() !== 2) {
                throw new RuntimeException("Lớp mẫu {$groupId} không có đủ hai đề cùng môn.");
            }

            // These six groups are local fixtures; discard only their mismatched demo assignments.
            DB::table('exam_assignments')->where('course_group_id', $groupId)
                ->whereIn('exam_id', range(1, 20))
                ->whereNotIn('exam_id', $matchingExams->pluck('id')->all())
                ->delete();
            foreach ($matchingExams as $exam) {
                DB::table('exam_assignments')->insertOrIgnore([
                    'exam_id' => $exam->id,
                    'course_group_id' => $groupId,
                    'start_time' => $exam->start_time,
                    'end_time' => $exam->end_time,
                ]);
            }
        }
    }

    private function seedMissingDemoAttempts(array $examIds): void
    {
        $assignments = DB::table('exam_assignments as assignment')
            ->join('course_groups as course_group', 'course_group.id', '=', 'assignment.course_group_id')
            ->join('exams as exam', 'exam.id', '=', 'assignment.exam_id')
            ->whereIn('assignment.exam_id', $examIds)
            ->whereIn('assignment.course_group_id', [1, 2, 3, 4, 5, 7])
            ->whereColumn('exam.subject_id', 'course_group.subject_id')
            ->select('assignment.exam_id', 'assignment.course_group_id', 'assignment.start_time')
            ->get();

        foreach ($assignments as $assignment) {
            $studentIds = DB::table('course_group_students')
                ->where('course_group_id', $assignment->course_group_id)
                ->pluck('student_id');

            foreach ($studentIds as $studentId) {
                if (ExamAttempt::query()->where('exam_id', $assignment->exam_id)
                    ->where('student_id', $studentId)->exists()) {
                    continue;
                }

                $startTime = \Illuminate\Support\Carbon::parse($assignment->start_time)
                    ->addMinutes($studentId % 4);
                ExamAttempt::query()->create([
                    'student_id' => $studentId,
                    'exam_id' => $assignment->exam_id,
                    'start_time' => $startTime,
                    'submission_time' => $startTime->copy()->addMinutes(18 + ($studentId % 6)),
                    'status' => 'SUBMITTED',
                    // The detail rows below replace these recognizable demo placeholders.
                    'total_score' => 8.75,
                    'correct_answer_count' => 35,
                ]);
            }
        }
    }

    private function attachQuestions(Exam $source, Exam $target): void
    {
        foreach ($source->questions as $index => $question) {
            ExamQuestion::query()->firstOrCreate(
                ['exam_id' => $target->id, 'question_id' => $question->id],
                ['question_order' => $index + 1, 'score' => $question->pivot->score ?? 1]
            );
        }
    }

    private function ensureDatabaseQuestions(Exam $exam): void
    {
        if ($exam->questions()->exists()) {
            return;
        }

        $chapterIds = Chapter::query()->where('subject_id', $exam->subject_id)
            ->orderBy('id')->pluck('id');
        $difficultyId = Difficulty::query()->orderBy('id')->value('id');
        if ($chapterIds->isEmpty() || !$difficultyId) {
            throw new RuntimeException('Thiếu chương hoặc độ khó cho đề Cơ sở dữ liệu mẫu.');
        }

        $items = [
            ['Khóa chính trong một bảng dùng để làm gì?', 'Xác định duy nhất mỗi hàng', 'Mã hóa toàn bộ bảng', 'Sắp xếp mọi cột', 'Tạo bản sao dữ liệu'],
            ['Khóa ngoại dùng để biểu diễn điều gì?', 'Liên kết dữ liệu giữa các bảng', 'Khóa toàn bộ cơ sở dữ liệu', 'Đổi tên một bảng', 'Xóa các hàng trùng'],
            ['Chuẩn hóa dữ liệu giúp giảm vấn đề nào?', 'Dư thừa dữ liệu và bất nhất khi cập nhật', 'Số lượng truy vấn được phép', 'Dung lượng bộ nhớ RAM', 'Số người dùng đăng nhập'],
            ['Lệnh SELECT trong SQL dùng để làm gì?', 'Truy vấn dữ liệu', 'Xóa một bảng', 'Tạo người dùng', 'Sao lưu máy chủ'],
            ['Mệnh đề WHERE trong SQL có tác dụng gì?', 'Lọc các hàng theo điều kiện', 'Sắp xếp cột', 'Đếm số bảng', 'Đổi tên cơ sở dữ liệu'],
            ['INNER JOIN trả về những hàng nào?', 'Các hàng khớp điều kiện nối ở cả hai bảng', 'Mọi hàng của bảng bên trái', 'Mọi hàng của bảng bên phải', 'Chỉ các hàng không khớp'],
            ['GROUP BY dùng để làm gì?', 'Nhóm các hàng có cùng giá trị để tổng hợp', 'Xóa các nhóm quyền', 'Tạo khóa chính', 'Giới hạn số hàng trả về'],
            ['Tính nguyên tử của giao dịch có nghĩa là gì?', 'Toàn bộ thao tác cùng thành công hoặc cùng hủy', 'Giao dịch luôn chạy nhanh', 'Chỉ một người được truy cập', 'Dữ liệu luôn ở một bảng'],
            ['Chỉ mục trên cột thường giúp cải thiện điều gì?', 'Tốc độ tìm kiếm theo cột đó', 'Tính đúng của mọi phép tính', 'Số lượng khóa ngoại', 'Dung lượng tệp sao lưu'],
            ['Quan hệ nhiều nhiều thường được cài đặt bằng gì?', 'Bảng trung gian chứa các khóa ngoại', 'Một cột văn bản dài', 'Một khóa chính duy nhất', 'Hai bảng không liên kết'],
        ];

        foreach ($items as $index => [$content, $correct, $wrongOne, $wrongTwo, $wrongThree]) {
            $question = Question::query()->firstOrCreate(
                ['subject_id' => $exam->subject_id, 'question_content' => $content],
                [
                    'chapter_id' => $chapterIds[$index < 5 ? 0 : min(1, $chapterIds->count() - 1)],
                    'difficulty_id' => $difficultyId,
                    'answer_explanation' => $correct . '.',
                    'default_score' => 1,
                    'creator_id' => $exam->creator_id,
                    'usage_count' => 0,
                    'status' => 'public',
                    'is_deleted' => false,
                ]
            );
            foreach ([$correct, $wrongOne, $wrongTwo, $wrongThree] as $optionIndex => $option) {
                AnswerOption::query()->firstOrCreate(
                    ['question_id' => $question->id, 'option_content' => $option],
                    ['is_correct_answer' => $optionIndex === 0]
                );
            }
            ExamQuestion::query()->firstOrCreate(
                ['exam_id' => $exam->id, 'question_id' => $question->id],
                ['question_order' => $index + 1, 'score' => 1]
            );
        }
    }

    private function ensureOopQuestions(Exam $exam): void
    {
        if ($exam->questions()->exists()) {
            return;
        }

        $chapterIds = Chapter::query()->where('subject_id', $exam->subject_id)->orderBy('id')->pluck('id');
        $difficultyId = Difficulty::query()->orderBy('id')->value('id');
        if ($chapterIds->isEmpty() || !$difficultyId) {
            throw new RuntimeException('Thiếu chương hoặc độ khó cho đề thi hướng đối tượng mẫu.');
        }

        $items = [
            ['Đóng gói trong lập trình hướng đối tượng là gì?', 'Ẩn dữ liệu và kiểm soát truy cập', 'Sao chép toàn bộ mã nguồn', 'Tạo nhiều tiến trình', 'Sắp xếp dữ liệu'],
            ['Kế thừa cho phép lớp con làm gì?', 'Tái sử dụng thuộc tính và phương thức của lớp cha', 'Xóa lớp cha', 'Truy cập mọi biến cục bộ', 'Bỏ qua hàm tạo'],
            ['Đa hình thể hiện điều gì?', 'Cùng lời gọi nhưng cách thực hiện khác nhau', 'Một lớp chỉ có một đối tượng', 'Mọi biến có cùng kiểu', 'Chỉ dùng một phương thức'],
            ['Đối tượng là gì?', 'Một thể hiện của lớp', 'Một kiểu dữ liệu nguyên thủy', 'Một tệp mã nguồn', 'Một vòng lặp'],
            ['Phương thức khởi tạo dùng để làm gì?', 'Khởi tạo trạng thái ban đầu của đối tượng', 'Hủy lớp cha', 'Sắp xếp đối tượng', 'Biên dịch chương trình'],
            ['Ghi đè phương thức xảy ra khi nào?', 'Lớp con định nghĩa lại phương thức của lớp cha', 'Hai biến có cùng tên', 'Hàm nhận nhiều tham số', 'Một lớp có nhiều thuộc tính'],
            ['Từ khóa private thường giới hạn truy cập ở đâu?', 'Bên trong chính lớp khai báo', 'Mọi lớp trong chương trình', 'Chỉ lớp con', 'Chỉ hàm main'],
            ['Lớp trừu tượng thường được dùng để làm gì?', 'Định nghĩa khuôn mẫu cho các lớp con', 'Tạo đối tượng trực tiếp', 'Lưu dữ liệu vào tệp', 'Thay thế cơ sở dữ liệu'],
            ['Giao diện trong OOP mô tả điều gì?', 'Hợp đồng các hành vi cần triển khai', 'Bộ nhớ của đối tượng', 'Thứ tự các câu lệnh', 'Cấu trúc bảng dữ liệu'],
            ['Quan hệ has-a biểu diễn điều gì?', 'Một đối tượng chứa hoặc sử dụng đối tượng khác', 'Một lớp kế thừa lớp khác', 'Hai lớp luôn giống nhau', 'Một phương thức gọi chính nó'],
        ];

        foreach ($items as $index => [$content, $correct, $wrongOne, $wrongTwo, $wrongThree]) {
            $question = Question::query()->firstOrCreate(
                ['subject_id' => $exam->subject_id, 'question_content' => $content],
                [
                    'chapter_id' => $chapterIds[$index < 5 ? 0 : min(1, $chapterIds->count() - 1)],
                    'difficulty_id' => $difficultyId,
                    'answer_explanation' => $correct . '.',
                    'default_score' => 1,
                    'creator_id' => $exam->creator_id,
                    'usage_count' => 0,
                    'status' => 'public',
                    'is_deleted' => false,
                ]
            );

            foreach ([$correct, $wrongOne, $wrongTwo, $wrongThree] as $optionIndex => $option) {
                AnswerOption::query()->firstOrCreate(
                    ['question_id' => $question->id, 'option_content' => $option],
                    ['is_correct_answer' => $optionIndex === 0]
                );
            }

            ExamQuestion::query()->firstOrCreate(
                ['exam_id' => $exam->id, 'question_id' => $question->id],
                ['question_order' => $index + 1, 'score' => 1]
            );
        }
    }
}
