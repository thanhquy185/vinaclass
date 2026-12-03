import type {
  Difficulty,
  ExamAttempt,
  ExamReviewResponse,
  Question,
  User,
} from "@/shared/types";

export type ResultViewMode = "user" | "question" | "difficulty";
export type ResultSortOrder = "asc" | "desc" | null;
export type ResultSearchCriterion = "studentId" | "fullName";
export type AttemptStatusFilter =
  | "all"
  | "SUBMITTED"
  | "IN_PROGRESS"
  | "CANCELLED"
  | "NOT_JOINED";

type ResultAttempt = Pick<ExamAttempt, "totalScore"> & Partial<ExamAttempt>;
type AttemptResultRow = ResultAttempt & { hasPendingRetake?: boolean };
type AttemptResult = ExamReviewResponse["examAttempts"][number];

function getAttemptTime(attempt: ExamAttempt): number {
  const time = Date.parse(
    attempt.createdAt ?? attempt.startTime ?? attempt.submissionTime ?? ""
  );

  return Number.isNaN(time) ? Number.NEGATIVE_INFINITY : time;
}

function getLatestAttemptsByStudent(
  attempts: AttemptResult[]
): Map<number, AttemptResult> {
  const latestByStudent = new Map<number, AttemptResult>();

  attempts.forEach((attempt) => {
    const studentId = attempt.examAttempt.studentId;
    const current = latestByStudent.get(studentId);

    if (
      !current ||
      getAttemptTime(attempt.examAttempt) >
        getAttemptTime(current.examAttempt) ||
      (getAttemptTime(attempt.examAttempt) ===
        getAttemptTime(current.examAttempt) &&
        attempt.examAttempt.id > current.examAttempt.id)
    ) {
      latestByStudent.set(studentId, attempt);
    }
  });

  return latestByStudent;
}

function getQuestionOutcome(
  examQuestion: Question,
  submittedQuestion: Question | undefined
): { correct: boolean; earnedScore: number } {
  const correctAnswerId = examQuestion.answerOptions.find(
    (answer) => answer.isCorrectAnswer
  )?.id;
  const correct =
    submittedQuestion?.isSelectedCorrect ??
    (correctAnswerId != null &&
      submittedQuestion?.selectedAnswer === correctAnswerId);
  const earnedScore =
    submittedQuestion?.earnedScore != null
      ? Number(submittedQuestion.earnedScore)
      : correct
        ? Number(examQuestion.pivot?.score ?? examQuestion.defaultScore ?? 1)
        : 0;

  return { correct, earnedScore };
}

export interface StudentResultRow {
  id: number;
  rowType: "student";
  username: string;
  fullName: string;
  examAttempt?: AttemptResultRow;
  latestSubmittedAttempt?: ExamAttempt;
  attemptHistory?: AttemptResult[];
  isAverage: boolean;
}

export interface StatisticResultRow {
  id: number | string;
  rowType: "statistic";
  questionNumber: number;
  content: string;
  correctRate: number;
  averageScore: string;
}

export interface ResultTableRow {
  id: number | string;
  rowType: "student" | "statistic";
  username?: string;
  fullName?: string;
  examAttempt?: AttemptResultRow;
  latestSubmittedAttempt?: ExamAttempt;
  attemptHistory?: AttemptResult[];
  isAverage?: boolean;
  questionNumber?: number;
  content?: string;
  correctRate?: number;
  averageScore?: string;
}

interface BuildResultTableDataOptions {
  viewMode: ResultViewMode;
  sortOrder: ResultSortOrder;
  students: User[];
  examQuestions: Question[];
  examAttempts: AttemptResult[];
  difficulties: Difficulty[];
  averageLabel: string;
}

export const buildResultTableData = ({
  viewMode,
  sortOrder,
  students,
  examQuestions,
  examAttempts,
  difficulties,
  averageLabel,
}: BuildResultTableDataOptions): ResultTableRow[] => {
  const latestAttemptsByStudent = getLatestAttemptsByStudent(examAttempts);
  // A retake replaces the reported score only after it has been submitted.
  const latestSubmittedAttemptsByStudent = getLatestAttemptsByStudent(
    examAttempts.filter(({ examAttempt }) => examAttempt.status === "SUBMITTED")
  );
  const submittedAttempts = Array.from(
    latestSubmittedAttemptsByStudent.values()
  );

  if (viewMode === "user") {
    const submittedScoreTotal = submittedAttempts.reduce(
      (total, { examAttempt }) => total + (Number(examAttempt.totalScore) || 0),
      0
    );
    const studentRows: StudentResultRow[] = students.map((student) => {
      const attemptResult = latestAttemptsByStudent.get(student.id);
      const attempt = attemptResult?.examAttempt;
      const latestSubmittedAttempt = latestSubmittedAttemptsByStudent.get(
        student.id
      )?.examAttempt;
      const attemptHistory = examAttempts
        .filter(({ examAttempt }) => examAttempt.studentId === student.id)
        .sort((first, second) => {
          const timeDifference =
            getAttemptTime(second.examAttempt) -
            getAttemptTime(first.examAttempt);

          return timeDifference || second.examAttempt.id - first.examAttempt.id;
        });

      return {
        id: student.id,
        rowType: "student",
        username: student.username,
        fullName: student.profile.fullName,
        isAverage: false,
        attemptHistory,
        latestSubmittedAttempt,
        examAttempt: attempt
          ? {
              ...attempt,
              ...(attempt.status !== "SUBMITTED"
                ? { totalScore: null, correctAnswerCount: null }
                : {}),
              hasPendingRetake: Boolean(attempt.hasRetakeGrant),
            }
          : undefined,
      };
    });

    if (sortOrder) {
      studentRows.sort((first, second) => {
        const firstScore =
          Number(first.latestSubmittedAttempt?.totalScore) || 0;
        const secondScore =
          Number(second.latestSubmittedAttempt?.totalScore) || 0;

        return sortOrder === "asc"
          ? firstScore - secondScore
          : secondScore - firstScore;
      });
    }

    const averageRow: StudentResultRow = {
      id: -1,
      rowType: "student",
      username: "",
      fullName: averageLabel,
      isAverage: true,
      examAttempt: {
        totalScore: submittedAttempts.length
          ? submittedScoreTotal / submittedAttempts.length
          : null,
      },
    };

    return [averageRow, ...studentRows];
  }

  if (viewMode === "question") {
    const questionRows: StatisticResultRow[] = examQuestions.map(
      (question, index) => {
        const totals = submittedAttempts.reduce(
          (current, { questions }) => {
            const submittedQuestion = questions.find(
              (candidate) => candidate.id === question.id
            );
            const outcome = getQuestionOutcome(question, submittedQuestion);
            return {
              correctCount: current.correctCount + Number(outcome.correct),
              earnedScore: current.earnedScore + outcome.earnedScore,
            };
          },
          { correctCount: 0, earnedScore: 0 }
        );
        const correctRate =
          (totals.correctCount / (submittedAttempts.length || 1)) * 100;

        return {
          id: question.id,
          rowType: "statistic",
          questionNumber: index + 1,
          content: question.questionContent,
          correctRate,
          averageScore: (
            totals.earnedScore / (submittedAttempts.length || 1)
          ).toFixed(2),
        };
      }
    );

    if (sortOrder) {
      questionRows.sort((first, second) =>
        sortOrder === "asc"
          ? first.correctRate - second.correctRate
          : second.correctRate - first.correctRate
      );
    }

    return questionRows;
  }

  const difficultyRows: StatisticResultRow[] = difficulties.map(
    (difficulty, index) => {
      const difficultyQuestions = examQuestions.filter(
        (question) => question.difficultyId === difficulty.id
      );
      const questionCount =
        difficultyQuestions.length * submittedAttempts.length;
      let correctAnswerCount = 0;
      let earnedScore = 0;
      submittedAttempts.forEach(({ questions }) => {
        difficultyQuestions.forEach((question) => {
          const submittedQuestion = questions.find(
            (candidate) => candidate.id === question.id
          );
          const outcome = getQuestionOutcome(question, submittedQuestion);
          correctAnswerCount += Number(outcome.correct);
          earnedScore += outcome.earnedScore;
        });
      });
      const correctRate = (correctAnswerCount / (questionCount || 1)) * 100;

      return {
        id: `dk-${difficulty.id}`,
        rowType: "statistic",
        questionNumber: index + 1,
        content: difficulty.difficultyName,
        correctRate,
        averageScore: (earnedScore / (submittedAttempts.length || 1)).toFixed(
          2
        ),
      };
    }
  );

  if (sortOrder) {
    difficultyRows.sort((first, second) =>
      sortOrder === "asc"
        ? first.correctRate - second.correctRate
        : second.correctRate - first.correctRate
    );
  }

  return difficultyRows;
};
