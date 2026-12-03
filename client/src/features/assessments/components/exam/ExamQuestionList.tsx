import type { Question } from "@/shared/types";
import QuestionCard from "@/features/assessments/components/QuestionCard";

interface ExamQuestionListProps {
  questions: Question[];
  answers: Record<number, number | null>;
  questionIndex: number;
  totalQuestions: number;
  onAnswerChange: (questionId: number, answerId: number) => void;
}

export function ExamQuestionList({
  questions,
  answers,
  questionIndex,
  totalQuestions,
  onAnswerChange,
}: ExamQuestionListProps) {
  return (
    <div id="active-exam-question" className="min-w-0">
      {questions.map((question, index) => (
        <div
          key={question.id}
          id={`exam-question-${question.id}`}
          className="scroll-mt-4"
        >
          <QuestionCard
            question={question}
            index={questionIndex + index}
            totalQuestions={totalQuestions}
            userAnswer={answers[question.id]}
            onAnswerChange={onAnswerChange}
          />
        </div>
      ))}
    </div>
  );
}
