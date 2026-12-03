<?php

namespace Database\Seeders;

use App\Models\AnswerOption;
use App\Models\CourseGroup;
use App\Models\CourseGroupStudent;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptAnswer;
use App\Models\ExamAssignment;
use App\Models\ExamConfiguration;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ClassExamDemoDataSeeder extends Seeder
{
    private const DEMO_STUDENT_COUNT = 20;

    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            return;
        }

        DB::transaction(function (): void {
            $this->seedClassExams();
        });
    }

    private function seedClassExams(): void
    {
        $extraQuestionCatalog = $this->extraQuestionCatalog();
        $subjectNames = array_merge([
            'Lập trình C',
            'Cấu trúc dữ liệu và giải thuật',
            'Lập trình hướng đối tượng',
            'Cơ sở dữ liệu',
        ], array_keys($extraQuestionCatalog));

        $subjects = Subject::query()
            ->whereIn('subject_name', $subjectNames)
            ->orderBy('id')
            ->get()
            ->keyBy('id');
        $courseGroups = CourseGroup::query()
            ->with('subject')
            ->whereIn('subject_id', $subjects->keys())
            ->orderBy('id')
            ->get();
        if ($courseGroups->isEmpty()) {
            throw new RuntimeException('Không tìm thấy lớp mẫu để gắn bài thi.');
        }

        $students = $this->demoStudents();
        $groupsBySubject = $courseGroups->groupBy('subject_id');
        $examsBySubject = [];
        $questionsByExam = [];

        foreach ($groupsBySubject as $subjectId => $groups) {
            $subject = $subjects->get($subjectId);
            if (!$subject) {
                continue;
            }

            $midterm = Exam::query()
                ->where('subject_id', $subject->id)
                ->where('exam_name', 'Đề thi giữa kỳ ' . $subject->subject_name)
                ->first();
            $final = Exam::query()
                ->where('subject_id', $subject->id)
                ->where('exam_name', 'Đề thi cuối kỳ ' . $subject->subject_name)
                ->first();
            if (!$midterm || !$final) {
                throw new RuntimeException("Thiếu đề giữa kỳ hoặc cuối kỳ cho môn {$subject->subject_name}.");
            }

            $questions = $this->ensureQuestionPool($subject, $midterm, $extraQuestionCatalog[$subject->subject_name] ?? []);
            if ($questions->count() < 10) {
                throw new RuntimeException("Môn {$subject->subject_name} cần tối thiểu 10 câu hỏi mẫu.");
            }

            $regularOne = $this->createRegularExam($subject, $midterm, 1);
            $regularTwo = $this->createRegularExam($subject, $midterm, 2);
            $subjectExams = collect([$midterm, $final, $regularOne, $regularTwo]);

            foreach ($subjectExams as $exam) {
                $this->ensureConfiguration($exam);
                $this->attachQuestions($exam, $questions);
                $exam->load('questions.answerOptions');
                $questionsByExam[$exam->id] = $exam->questions;
            }

            $examsBySubject[$subject->id] = $subjectExams;
        }

        foreach ($groupsBySubject as $subjectId => $groups) {
            $subjectExams = $examsBySubject[$subjectId] ?? collect();
            if ($subjectExams->isEmpty()) {
                continue;
            }

            $groups = $groups->sortBy('group_name')->values();
            $managedExamIds = collect($examsBySubject)
                ->reduce(fn (Collection $ids, $exams): Collection => $ids->merge($exams->pluck('id')), collect())
                ->unique()
                ->values();
            foreach ($groups as $groupIndex => $group) {
                $cohortOffset = ($groupIndex % 2) * 10;
                $cohort = $students->slice($cohortOffset, 10)->values();
                $this->normalizeDemoEnrollment($group, $cohort, $students);

                foreach ($cohort as $student) {
                    CourseGroupStudent::query()->firstOrCreate([
                        'student_id' => $student->id,
                        'course_group_id' => $group->id,
                    ]);
                }

                // Remove only these seeded exams when an old fixture attached them to the wrong subject.
                ExamAssignment::query()
                    ->where('course_group_id', $group->id)
                    ->whereIn('exam_id', $managedExamIds)
                    ->whereNotIn('exam_id', $subjectExams->pluck('id'))
                    ->delete();

                foreach ($subjectExams as $exam) {
                    ExamAssignment::query()->updateOrCreate(
                        [
                            'exam_id' => $exam->id,
                            'course_group_id' => $group->id,
                        ],
                        [
                            'start_time' => $exam->start_time,
                            'end_time' => $exam->end_time,
                        ]
                    );

                    foreach ($cohort as $student) {
                        $this->createAttemptWithAnswers(
                            $student->id,
                            $exam,
                            $questionsByExam[$exam->id] ?? collect()
                        );
                    }
                }
            }
        }
    }

    private function demoStudents()
    {
        $usernames = collect(range(1, self::DEMO_STUDENT_COUNT))
            ->map(fn (int $number): string => sprintf('31235601%02d', $number));
        $students = User::query()
            ->with('role')
            ->whereIn('username', $usernames)
            ->orderBy('username')
            ->get()
            ->filter(fn (User $user): bool => $user->hasRoleCode('STUDENT'))
            ->values();

        if ($students->count() < self::DEMO_STUDENT_COUNT) {
            throw new RuntimeException('Cần đủ 20 tài khoản sinh viên mẫu để tạo dữ liệu lớp học.');
        }

        return $students->take(self::DEMO_STUDENT_COUNT);
    }

    private function normalizeDemoEnrollment(CourseGroup $group, Collection $cohort, Collection $students): void
    {
        $cohortIds = $cohort->pluck('id')->all();
        $rosterIds = $students->pluck('id')->all();

        // Earlier fixtures used numeric user IDs, which could put teachers or the wrong roster in a class.
        CourseGroupStudent::query()
            ->where('course_group_id', $group->id)
            ->whereIn('student_id', $rosterIds)
            ->whereNotIn('student_id', $cohortIds)
            ->delete();

        $existingMemberIds = CourseGroupStudent::query()
            ->where('course_group_id', $group->id)
            ->pluck('student_id');
        $nonStudentIds = User::query()
            ->with('role')
            ->whereIn('id', $existingMemberIds)
            ->get()
            ->filter(fn (User $user): bool => !$user->hasRoleCode('STUDENT'))
            ->pluck('id');

        if ($nonStudentIds->isNotEmpty()) {
            CourseGroupStudent::query()
                ->where('course_group_id', $group->id)
                ->whereIn('student_id', $nonStudentIds)
                ->delete();
        }
    }

    private function createRegularExam(Subject $subject, Exam $midterm, int $sequence): Exam
    {
        $duration = $sequence === 1 ? 15 : 20;
        $startTime = $midterm->start_time->copy()->subDays($sequence === 1 ? 14 : 7);
        $name = "Kiểm tra thường xuyên {$sequence} - {$subject->subject_name}";

        return Exam::query()->firstOrCreate(
            [
                'subject_id' => $subject->id,
                'exam_name' => $name,
            ],
            [
                'creator_id' => $midterm->creator_id,
                'start_time' => $startTime,
                'end_time' => $startTime->copy()->addMinutes($duration),
                'duration_minutes' => $duration,
                'is_deleted' => false,
            ]
        );
    }

    private function ensureConfiguration(Exam $exam): void
    {
        ExamConfiguration::query()->firstOrCreate(
            ['exam_id' => $exam->id],
            [
                'has_monitoring' => false,
                'allow_copy' => false,
                'allow_print' => false,
                'is_enable_resume' => true,
                'shuffle_questions' => true,
                'shuffle_answers' => true,
                'show_score' => true,
                'show_detail_results' => true,
                'is_limit_switch_tab' => false,
                'tab_switch_limit' => 999,
                'message_on_warning' => null,
            ]
        );
    }

    private function ensureQuestionPool(Subject $subject, Exam $midterm, array $catalog)
    {
        if ($catalog !== []) {
            $this->createQuestionsFromCatalog($subject, $midterm, $catalog);
        }

        return Question::query()
            ->where('subject_id', $subject->id)
            ->where('status', 'public')
            ->where('is_deleted', false)
            ->whereHas('answerOptions')
            ->with('answerOptions')
            ->orderBy('id')
            ->limit(20)
            ->get();
    }

    private function createQuestionsFromCatalog(Subject $subject, Exam $exam, array $catalog): void
    {
        $chapterIds = DB::table('chapters')
            ->where('subject_id', $subject->id)
            ->orderBy('id')
            ->pluck('id');
        $difficultyId = DB::table('difficulties')->orderBy('id')->value('id');
        if ($chapterIds->isEmpty() || !$difficultyId) {
            throw new RuntimeException("Thiếu chương hoặc mức độ khó cho môn {$subject->subject_name}.");
        }

        foreach ($catalog as $index => [$content, $correct, $wrongOne, $wrongTwo, $wrongThree]) {
            $question = Question::query()->firstOrCreate(
                [
                    'subject_id' => $subject->id,
                    'question_content' => $content,
                    'is_deleted' => false,
                ],
                [
                    'chapter_id' => $chapterIds[$index < 5 ? 0 : min(1, $chapterIds->count() - 1)],
                    'difficulty_id' => $difficultyId,
                    'image_url' => null,
                    'answer_explanation' => $correct,
                    'default_score' => 1,
                    'creator_id' => $exam->creator_id,
                    'usage_count' => 0,
                    'status' => 'public',
                ]
            );

            foreach ([$correct, $wrongOne, $wrongTwo, $wrongThree] as $optionIndex => $option) {
                AnswerOption::query()->firstOrCreate(
                    [
                        'question_id' => $question->id,
                        'option_content' => $option,
                    ],
                    ['is_correct_answer' => $optionIndex === 0]
                );
            }
        }
    }

    private function attachQuestions(Exam $exam, $questions): void
    {
        $regularSequence = match (true) {
            str_starts_with($exam->exam_name, 'Kiểm tra thường xuyên 1') => 1,
            str_starts_with($exam->exam_name, 'Kiểm tra thường xuyên 2') => 2,
            default => null,
        };
        $selectedQuestions = $regularSequence === 1
            ? $questions->take(5)
            : ($regularSequence === 2 ? $questions->slice(5, 5) : $questions->take(10));
        $scorePerQuestion = $regularSequence === null ? 1 : 2;

        foreach ($selectedQuestions->values() as $index => $question) {
            ExamQuestion::query()->firstOrCreate(
                [
                    'exam_id' => $exam->id,
                    'question_id' => $question->id,
                ],
                [
                    'question_order' => $index + 1,
                    'score' => $scorePerQuestion,
                ]
            );
        }
    }

    private function createAttemptWithAnswers(int $studentId, Exam $exam, $questions): void
    {
        if (ExamAttempt::query()->where('student_id', $studentId)->where('exam_id', $exam->id)->exists()) {
            return;
        }
        if ($questions->isEmpty()) {
            throw new RuntimeException("Đề thi {$exam->exam_name} chưa có câu hỏi.");
        }

        $duration = max(1, (int) $exam->duration_minutes);
        $startTime = $exam->start_time->copy()->addMinutes($studentId % 4);
        $elapsedMinutes = min($duration - 1, max(1, (int) floor($duration * 0.65) + ($studentId % 3)));
        $submissionTime = $startTime->copy()->addMinutes($elapsedMinutes);
        $correctTarget = max(1, min(
            $questions->count(),
            (int) round($questions->count() * (0.5 + (($studentId + $exam->id) % 5) * 0.1))
        ));
        $correctCount = 0;
        $totalScore = 0.0;
        $answerRows = [];

        foreach ($questions->values() as $index => $question) {
            $correctOption = $question->answerOptions->firstWhere('is_correct_answer', true);
            $wrongOptions = $question->answerOptions->where('is_correct_answer', false)->values();
            if (!$correctOption || $wrongOptions->isEmpty()) {
                throw new RuntimeException("Câu hỏi {$question->id} thiếu lựa chọn đúng hoặc sai.");
            }

            $isCorrect = (($index + $studentId) % $questions->count()) < $correctTarget;
            $selectedOption = $isCorrect
                ? $correctOption
                : $wrongOptions[($studentId + $exam->id + $index) % $wrongOptions->count()];
            $score = $isCorrect ? (float) ($question->pivot->score ?? $question->default_score) : 0.0;
            $correctCount += (int) $isCorrect;
            $totalScore += $score;

            $answerRows[] = [
                'exam_attempt_id' => null,
                'question_id' => $question->id,
                'answer_option_id' => $selectedOption->id,
                'is_selected_correct' => $isCorrect,
                'score' => $score,
                'created_at' => $submissionTime,
                'updated_at' => $submissionTime,
            ];
        }

        $attempt = ExamAttempt::query()->create([
            'student_id' => $studentId,
            'exam_id' => $exam->id,
            'start_time' => $startTime,
            'submission_time' => $submissionTime,
            'total_score' => round($totalScore, 2),
            'correct_answer_count' => $correctCount,
            'status' => 'SUBMITTED',
        ]);

        foreach ($answerRows as &$answerRow) {
            $answerRow['exam_attempt_id'] = $attempt->id;
        }
        unset($answerRow);

        ExamAttemptAnswer::query()->insert($answerRows);
    }

    private function extraQuestionCatalog(): array
    {
        return [
            'Hệ điều hành' => [
                ['Một chương trình đang được thực thi được gọi là gì?', 'Tiến trình', 'Tập tin nguồn', 'Thư viện tĩnh', 'Gói cài đặt'],
                ['Luồng (thread) trong cùng tiến trình thường chia sẻ tài nguyên nào?', 'Không gian địa chỉ của tiến trình', 'Bộ đếm chương trình riêng của mọi tiến trình', 'Tập tin thực thi độc lập', 'Mã định danh người dùng'],
                ['Bộ lập lịch Round Robin phân chia CPU theo cách nào?', 'Mỗi tiến trình lần lượt nhận một lát thời gian', 'Chỉ chạy tiến trình có độ ưu tiên thấp nhất', 'Chạy tiến trình đến khi tự kết thúc', 'Chọn tiến trình có bộ nhớ lớn nhất'],
                ['Semaphore thường được dùng để giải quyết vấn đề nào?', 'Đồng bộ hóa và truy cập tài nguyên dùng chung', 'Nén tập tin hệ thống', 'Tăng độ phân giải màn hình', 'Biên dịch chương trình'],
                ['Bế tắc (deadlock) xảy ra khi nào?', 'Các tiến trình chờ tài nguyên do nhau giữ', 'CPU không có tiến trình nào để chạy', 'Tập tin được mở ở chế độ chỉ đọc', 'Một tiến trình kết thúc bình thường'],
                ['Phân trang bộ nhớ chia bộ nhớ thành các đơn vị nào?', 'Trang và khung trang có kích thước cố định', 'Đoạn văn bản và ký tự', 'Tập tin và thư mục', 'Tiến trình và luồng'],
                ['Bộ nhớ ảo cho phép hệ thống làm gì?', 'Dùng vùng lưu trữ phụ để mở rộng không gian địa chỉ khả dụng', 'Loại bỏ hoàn toàn bộ nhớ RAM', 'Chạy mọi chương trình trong nhân hệ điều hành', 'Tăng tốc độ mạng'],
                ['Thuật toán LRU chọn trang nào để thay thế?', 'Trang lâu nhất chưa được sử dụng', 'Trang mới được nạp gần nhất', 'Trang có địa chỉ nhỏ nhất', 'Trang đang được ghi ra đĩa'],
                ['Chế độ người dùng và chế độ nhân giúp bảo vệ điều gì?', 'Quyền truy cập vào các thao tác đặc quyền của hệ thống', 'Thứ tự hiển thị cửa sổ', 'Định dạng tên tập tin', 'Kích thước màn hình'],
                ['Hệ thống tập tin có vai trò chính nào?', 'Tổ chức và quản lý dữ liệu trên thiết bị lưu trữ', 'Điều phối gói tin giữa các mạng', 'Biên dịch mã nguồn', 'Cấp phát địa chỉ IP'],
            ],
            'Mạng máy tính' => [
                ['Mô hình OSI có bao nhiêu tầng?', 'Bảy tầng', 'Bốn tầng', 'Năm tầng', 'Tám tầng'],
                ['Địa chỉ IPv4 có độ dài bao nhiêu bit?', '32 bit', '16 bit', '64 bit', '128 bit'],
                ['TCP cung cấp đặc tính nào?', 'Truyền tin tin cậy và có thứ tự', 'Truyền tin không cần thiết lập kết nối', 'Mã hóa mọi dữ liệu mặc định', 'Cấp phát địa chỉ cho máy khách'],
                ['UDP phù hợp với tình huống nào cần ưu tiên điều gì?', 'Độ trễ thấp và chấp nhận mất một số gói tin', 'Bảo đảm mọi gói đến đúng thứ tự', 'Truyền tệp cần kiểm tra tuyệt đối', 'Thiết lập phiên đăng nhập web'],
                ['DNS chuyển đổi thông tin nào?', 'Tên miền thành địa chỉ IP', 'Địa chỉ MAC thành mật khẩu', 'Cổng mạng thành tên người dùng', 'Tệp HTML thành mã máy'],
                ['DHCP thường tự động cung cấp thông tin nào cho thiết bị?', 'Địa chỉ IP và cấu hình mạng', 'Khóa riêng TLS', 'Tên tệp trên máy chủ', 'Mã nguồn trang web'],
                ['Router thực hiện nhiệm vụ chính nào?', 'Chuyển tiếp gói tin giữa các mạng', 'Lưu trữ trang web trong trình duyệt', 'Biên dịch giao thức ứng dụng', 'Cấp nguồn cho máy tính'],
                ['TLS giúp bảo vệ kết nối bằng cách nào?', 'Mã hóa và xác thực dữ liệu truyền tải', 'Nén mọi hình ảnh trên mạng', 'Thay thế hoàn toàn địa chỉ IP', 'Tăng số lượng cổng vật lý'],
                ['HTTPS khác HTTP chủ yếu ở điểm nào?', 'HTTPS bảo vệ kết nối HTTP bằng TLS', 'HTTPS chỉ dùng trong mạng nội bộ', 'HTTP luôn cần chứng thư số', 'HTTPS không truyền nội dung web'],
                ['Địa chỉ MAC thường được dùng ở tầng nào của mô hình OSI?', 'Tầng liên kết dữ liệu', 'Tầng ứng dụng', 'Tầng phiên', 'Tầng trình bày'],
            ],
            'Phân tích thiết kế hệ thống' => [
                ['Use case mô tả điều gì?', 'Tương tác giữa tác nhân và hệ thống để đạt mục tiêu', 'Cấu trúc vật lý của máy chủ', 'Danh sách câu lệnh SQL', 'Thứ tự byte trong bộ nhớ'],
                ['Tác nhân (actor) trong biểu đồ use case là gì?', 'Vai trò bên ngoài tương tác với hệ thống', 'Một bảng dữ liệu bắt buộc', 'Một thành phần của bộ nhớ', 'Một loại giao thức mạng'],
                ['Biểu đồ lớp UML thể hiện thông tin nào?', 'Lớp, thuộc tính, phương thức và quan hệ', 'Trình tự gói tin trên mạng', 'Lịch chạy của CPU', 'Các bước cài đặt hệ điều hành'],
                ['Biểu đồ tuần tự tập trung mô tả điều gì?', 'Thông điệp giữa các đối tượng theo thời gian', 'Cấu trúc thư mục trên máy chủ', 'Phân bố dữ liệu trong ổ đĩa', 'Màu sắc giao diện người dùng'],
                ['Yêu cầu chức năng mô tả nội dung nào?', 'Hành vi hoặc dịch vụ hệ thống phải cung cấp', 'Mức độ sẵn sàng của máy chủ', 'Ngân sách bảo trì hằng năm', 'Chuẩn mã hóa dữ liệu'],
                ['Yêu cầu phi chức năng thường quy định điều gì?', 'Chất lượng như hiệu năng, bảo mật hoặc khả dụng', 'Tên mọi nút trên giao diện', 'Danh sách dữ liệu đầu vào duy nhất', 'Công thức tính một trường dữ liệu'],
                ['Biểu đồ thực thể - liên kết (ERD) hỗ trợ việc gì?', 'Mô hình hóa dữ liệu và quan hệ giữa các thực thể', 'Mô tả vòng đời tiến trình', 'Thiết kế bố cục trang web', 'Kiểm tra tốc độ CPU'],
                ['Biểu đồ triển khai mô tả nội dung nào?', 'Cách phần mềm được phân bố lên các nút phần cứng', 'Cách người dùng nhập biểu mẫu', 'Mối quan hệ giữa các câu hỏi thi', 'Các bước kiểm thử giao diện'],
                ['Độ kết dính cao trong một mô-đun có ý nghĩa gì?', 'Các phần tử trong mô-đun cùng phục vụ một trách nhiệm', 'Mô-đun phụ thuộc càng nhiều hệ thống khác', 'Mô-đun chứa càng nhiều chức năng không liên quan', 'Mã nguồn không cần tài liệu'],
                ['Đặc tả API giúp nhóm phát triển thống nhất điều gì?', 'Giao diện, dữ liệu vào và dữ liệu trả về của dịch vụ', 'Tên tài khoản máy chủ', 'Dung lượng bộ nhớ của người dùng', 'Màu chủ đạo của cơ sở dữ liệu'],
            ],
            'Lập trình Java' => [
                ['JVM có vai trò chính nào?', 'Thực thi bytecode Java trên môi trường tương ứng', 'Lưu dữ liệu quan hệ', 'Thiết kế trang HTML', 'Cấp phát địa chỉ mạng'],
                ['JDK bao gồm thành phần nào ngoài môi trường chạy?', 'Công cụ phát triển như trình biên dịch', 'Bộ định tuyến mạng', 'Hệ quản trị cơ sở dữ liệu', 'Trình duyệt web'],
                ['Kiểu dữ liệu nào trong Java lưu số nguyên 32 bit?', 'int', 'boolean', 'char', 'double'],
                ['ArrayList phù hợp với đặc điểm nào?', 'Danh sách có kích thước thay đổi', 'Mảng có kích thước cố định và không có chỉ số', 'Tập hợp chỉ lưu cặp khóa-giá trị', 'Hàng đợi mạng'],
                ['Interface trong Java thường dùng để làm gì?', 'Khai báo hợp đồng hành vi cho các lớp triển khai', 'Lưu trực tiếp trạng thái hệ điều hành', 'Thay thế mọi đối tượng', 'Biên dịch tệp HTML'],
                ['Khối try-catch được dùng để làm gì?', 'Bắt và xử lý ngoại lệ', 'Lặp qua từng phần tử của mảng', 'Khai báo lớp trừu tượng', 'Tạo khóa chính cơ sở dữ liệu'],
                ['Nạp chồng phương thức được phân biệt chủ yếu bằng yếu tố nào?', 'Danh sách tham số', 'Tên lớp cha', 'Giá trị trả về duy nhất', 'Tên gói cài đặt'],
                ['Ghi đè phương thức cho phép lớp con làm gì?', 'Cung cấp cách triển khai mới cho phương thức kế thừa', 'Xóa mọi thuộc tính của lớp cha', 'Đổi kiểu dữ liệu của biến cục bộ', 'Tạo thêm một máy ảo'],
                ['String trong Java có đặc điểm nào?', 'Đối tượng bất biến sau khi được tạo', 'Luôn thay đổi tại chỗ', 'Chỉ lưu được chữ số', 'Không thể so sánh nội dung'],
                ['Phương thức main chuẩn thường có khai báo nào?', 'public static void main(String[] args)', 'private int main()', 'protected String run(void)', 'static boolean start()'],
            ],
            'Lập trình Web' => [
                ['HTML semantic giúp tài liệu đạt mục tiêu nào?', 'Thể hiện ý nghĩa của từng vùng nội dung', 'Mã hóa dữ liệu truyền qua mạng', 'Tạo bảng quan hệ', 'Cấp phát địa chỉ IP'],
                ['Trong CSS box model, phần nào nằm giữa nội dung và border?', 'Padding', 'Margin', 'Outline', 'Viewport'],
                ['Từ khóa const trong JavaScript có ý nghĩa gì?', 'Không thể gán lại biến sau khi khai báo', 'Giá trị luôn được gửi lên máy chủ', 'Biến chỉ dùng trong CSS', 'Hàm tự chạy lặp lại'],
                ['DOM cho phép JavaScript thực hiện thao tác nào?', 'Đọc và thay đổi cấu trúc tài liệu HTML', 'Cấp phát bộ nhớ trên máy chủ', 'Đổi địa chỉ MAC', 'Tạo khóa ngoại'],
                ['Event bubbling mô tả điều gì?', 'Sự kiện lan từ phần tử con lên các phần tử cha', 'Trang tự tải lại theo chu kỳ', 'Dữ liệu được mã hóa hai lần', 'CSS kế thừa theo chiều ngang'],
                ['HTTP GET thường được dùng để làm gì?', 'Lấy dữ liệu từ máy chủ', 'Xóa cơ sở dữ liệu', 'Tạo mật khẩu người dùng', 'Đổi cấu hình DNS'],
                ['CORS kiểm soát vấn đề nào?', 'Quyền truy cập tài nguyên giữa các nguồn khác nhau', 'Định dạng ảnh trên trang', 'Thứ tự các dòng CSS', 'Kích thước phông chữ'],
                ['JSON thường được dùng để trao đổi dữ liệu theo dạng nào?', 'Cặp khóa-giá trị và danh sách có cấu trúc', 'Tệp nhị phân thực thi', 'Chuỗi ảnh không nén', 'Bản ghi âm thanh'],
                ['Thiết kế responsive giúp giao diện làm gì?', 'Thích ứng với kích thước màn hình khác nhau', 'Tự thay đổi cơ sở dữ liệu', 'Chặn toàn bộ truy cập từ điện thoại', 'Biên dịch JavaScript thành SQL'],
                ['localStorage thường giữ dữ liệu trong phạm vi nào?', 'Trình duyệt của người dùng cho đến khi bị xóa', 'Bộ nhớ RAM của máy chủ', 'Mọi trình duyệt trên Internet', 'Cơ sở dữ liệu của tất cả người dùng'],
            ],
            'Phát triển ứng dụng Web' => [
                ['Mô hình MVC tách ứng dụng thành thành phần nào?', 'Model, View và Controller', 'Module, Variable và Cache', 'Method, Version và Client', 'Memory, Virtualization và Core'],
                ['REST thường biểu diễn tài nguyên bằng yếu tố nào?', 'URI', 'Địa chỉ MAC', 'Tên biến cục bộ', 'Mã màu CSS'],
                ['Tính chất idempotent của PUT có nghĩa là gì?', 'Gửi lặp cùng yêu cầu vẫn cho cùng trạng thái tài nguyên', 'Mỗi yêu cầu luôn tạo bản ghi mới', 'Yêu cầu không thể gửi lại', 'Máy chủ không trả phản hồi'],
                ['Tham số route thường dùng để truyền thông tin nào?', 'Định danh tài nguyên trong đường dẫn', 'Mật khẩu cơ sở dữ liệu', 'Nội dung tệp log', 'Mã nguồn của trình duyệt'],
                ['Middleware thường chạy ở vị trí nào?', 'Trong chuỗi xử lý giữa yêu cầu và phản hồi', 'Bên trong card đồ họa', 'Trước khi máy tính khởi động', 'Giữa hai hàng của bảng dữ liệu'],
                ['Migration cơ sở dữ liệu giúp quản lý việc gì?', 'Thay đổi cấu trúc dữ liệu theo phiên bản', 'Chấm điểm bài thi tự động', 'Nén ảnh giao diện', 'Cấp phát chứng thư TLS'],
                ['ORM giúp lập trình viên làm gì?', 'Tương tác với dữ liệu qua đối tượng và mô hình', 'Thiết kế sơ đồ mạng vật lý', 'Thay thế giao thức HTTP', 'Tạo mã màu động'],
                ['Session thường lưu thông tin nào?', 'Trạng thái đăng nhập hoặc dữ liệu phiên của người dùng', 'Mã nguồn của mọi máy khách', 'Bản sao toàn bộ Internet', 'Thông tin BIOS của máy chủ'],
                ['Phân trang API giúp ích điều gì?', 'Chia tập kết quả lớn thành các phần nhỏ', 'Mã hóa mật khẩu bằng khóa công khai', 'Xóa bản ghi trùng tự động', 'Tăng độ phân giải ảnh'],
                ['Kiểm tra dữ liệu đầu vào phía máy chủ giúp bảo vệ điều gì?', 'Tính hợp lệ và an toàn của dữ liệu nhận được', 'Thời lượng pin của thiết bị', 'Thứ tự hiển thị tab trình duyệt', 'Kích thước bộ nhớ đệm CSS'],
            ],
        ];
    }
}
