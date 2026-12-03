import { describe, expect, it } from "vitest";
import type {
  Difficulty,
  ExamReviewResponse,
  Question,
  User,
} from "@/shared/types";
import {
  buildResultTableData,
  type StudentResultRow,
} from "./buildResultTableData";
import { filterResultTableData } from "./filterResultTableData";

const students = [1, 2, 3].map((id) => ({
  id,
  username: `student-${id}`,
  profile: { fullName: `Student ${id}` },
})) as User[];

function attempt(
  id: number,
  studentId: number,
  status: "SUBMITTED" | "IN_PROGRESS" | "SAVED" | "CANCELLED",
  startTime: string,
  totalScore: number | null,
  selectedAnswer?: number
): ExamReviewResponse["examAttempts"][number] {
  return {
    examAttempt: {
      id,
      studentId,
      status,
      startTime,
      createdAt: startTime,
      totalScore,
      correctAnswerCount: null,
      examId: 1,
    },
    questions:
      selectedAnswer == null
        ? []
        : [
            {
              id: 10,
              selectedAnswer,
              answerOptions: [{ id: 1, isCorrectAnswer: true }],
            } as Question,
          ],
  };
}

describe("buildResultTableData retake handling", () => {
  it("keeps the last submitted score while showing the active retake status", () => {
    const previousSubmission = attempt(
      1,
      1,
      "SUBMITTED",
      "2026-12-01T09:00:00.000Z",
      8
    );
    const activeRetake = attempt(
      2,
      1,
      "IN_PROGRESS",
      "2026-12-01T10:00:00.000Z",
      6
    );
    const otherSubmission = attempt(
      3,
      2,
      "SUBMITTED",
      "2026-12-01T09:30:00.000Z",
      4
    );

    const rows = buildResultTableData({
      viewMode: "user",
      sortOrder: null,
      students,
      examQuestions: [],
      examAttempts: [previousSubmission, otherSubmission, activeRetake],
      difficulties: [],
      averageLabel: "Average",
    });

    expect(rows[0].examAttempt?.totalScore).toBe(6);
    expect(rows[1].examAttempt?.status).toBe("IN_PROGRESS");
    expect(rows[1].examAttempt?.totalScore).toBeNull();
    expect(rows[1].latestSubmittedAttempt?.id).toBe(1);
    expect(rows[1].latestSubmittedAttempt?.totalScore).toBe(8);
    expect(
      rows[1].attemptHistory?.map(({ examAttempt: item }) => item.id)
    ).toEqual([2, 1]);
  });

  it("uses the last submission during an active retake in question statistics", () => {
    const question = {
      id: 10,
      questionContent: "Question",
      answerOptions: [{ id: 1, isCorrectAnswer: true }],
      defaultScore: 10,
    } as unknown as Question;

    const rows = buildResultTableData({
      viewMode: "question",
      sortOrder: null,
      students,
      examQuestions: [question],
      examAttempts: [
        attempt(1, 1, "SUBMITTED", "2026-12-01T09:00:00.000Z", 8, 1),
        attempt(2, 1, "IN_PROGRESS", "2026-12-01T10:00:00.000Z", null),
        attempt(3, 2, "SUBMITTED", "2026-12-01T09:30:00.000Z", 4, 2),
      ],
      difficulties: [] as Difficulty[],
      averageLabel: "Average",
    });

    expect(rows[0].correctRate).toBe(50);
    expect(rows[0].averageScore).toBe("5.00");
  });

  it("uses a newer submitted retake instead of the older submission", () => {
    const rows = buildResultTableData({
      viewMode: "user",
      sortOrder: null,
      students,
      examQuestions: [],
      examAttempts: [
        attempt(1, 1, "SUBMITTED", "2026-12-01T09:00:00.000Z", 8),
        attempt(2, 1, "SUBMITTED", "2026-12-01T10:00:00.000Z", 6),
      ],
      difficulties: [],
      averageLabel: "Average",
    });

    expect(rows[0].examAttempt?.totalScore).toBe(6);
    expect(rows[1].latestSubmittedAttempt?.id).toBe(2);
    expect(rows[1].attemptHistory).toHaveLength(2);
  });

  it("leaves the class average empty when nobody has submitted", () => {
    const rows = buildResultTableData({
      viewMode: "user",
      sortOrder: null,
      students,
      examQuestions: [],
      examAttempts: [
        attempt(1, 1, "IN_PROGRESS", "2026-12-01T10:00:00.000Z", null),
      ],
      difficulties: [],
      averageLabel: "Average",
    });

    expect(rows[0].examAttempt?.totalScore).toBeNull();
    expect(rows[1].latestSubmittedAttempt).toBeUndefined();
  });

  it("keeps a prior result visible when a saved retake is filtered as in progress", () => {
    const rows = buildResultTableData({
      viewMode: "user",
      sortOrder: null,
      students,
      examQuestions: [],
      examAttempts: [
        attempt(1, 1, "SUBMITTED", "2026-12-01T09:00:00.000Z", 8),
        attempt(2, 1, "SAVED", "2026-12-01T10:00:00.000Z", null),
      ],
      difficulties: [],
      averageLabel: "Average",
    });
    const filtered = filterResultTableData({
      tableData: rows,
      studentRows: rows.slice(1) as StudentResultRow[],
      viewMode: "user",
      searchBy: "studentId",
      searchTerm: "",
      attemptStatusFilter: "IN_PROGRESS",
    });

    expect(filtered.map((row) => row.id)).toEqual([-1, 1]);
    expect(filtered[1].latestSubmittedAttempt?.totalScore).toBe(8);
  });

  it("keeps a prior result after a cancelled retake without treating the student as not joined", () => {
    const rows = buildResultTableData({
      viewMode: "user",
      sortOrder: null,
      students,
      examQuestions: [],
      examAttempts: [
        attempt(1, 1, "SUBMITTED", "2026-12-01T09:00:00.000Z", 8),
        attempt(2, 1, "CANCELLED", "2026-12-01T10:00:00.000Z", null),
      ],
      difficulties: [],
      averageLabel: "Average",
    });
    const baseFilter = {
      tableData: rows,
      studentRows: rows.slice(1) as StudentResultRow[],
      viewMode: "user" as const,
      searchBy: "studentId" as const,
      searchTerm: "",
    };

    expect(rows[0].examAttempt?.totalScore).toBe(8);
    expect(rows[1].latestSubmittedAttempt?.id).toBe(1);
    expect(
      filterResultTableData({
        ...baseFilter,
        attemptStatusFilter: "CANCELLED",
      }).map((row) => row.id)
    ).toEqual([-1, 1]);
    expect(
      filterResultTableData({
        ...baseFilter,
        attemptStatusFilter: "NOT_JOINED",
      }).map((row) => row.id)
    ).toEqual([-1, 2, 3]);
  });
});

describe("buildResultTableData difficulty statistics", () => {
  it("averages earned question points for each difficulty", () => {
    const questions = [
      { id: 10, difficultyId: 1, pivot: { score: 2 } },
      { id: 11, difficultyId: 1, pivot: { score: 6 } },
      { id: 12, difficultyId: 2, defaultScore: "2" },
    ].map((question) => ({
      ...question,
      answerOptions: [{ id: question.id * 10, isCorrectAnswer: true }],
    })) as Question[];
    const firstAttempt = attempt(
      1,
      1,
      "SUBMITTED",
      "2026-12-01T09:00:00.000Z",
      4
    );
    firstAttempt.questions = questions.map((question) => ({
      ...question,
      selectedAnswer: question.id === 11 ? -1 : question.id * 10,
    }));
    const secondAttempt = attempt(
      2,
      2,
      "SUBMITTED",
      "2026-12-01T09:30:00.000Z",
      6
    );
    secondAttempt.questions = questions.map((question) => ({
      ...question,
      selectedAnswer: question.id === 11 ? question.id * 10 : -1,
    }));

    const rows = buildResultTableData({
      viewMode: "difficulty",
      sortOrder: null,
      students,
      examQuestions: questions,
      examAttempts: [
        firstAttempt,
        secondAttempt,
        attempt(3, 1, "IN_PROGRESS", "2026-12-01T10:00:00.000Z", null),
      ],
      difficulties: [
        { id: 1, difficultyName: "Easy" },
        { id: 2, difficultyName: "Hard" },
      ] as Difficulty[],
      averageLabel: "Average",
    });

    expect(rows[0].correctRate).toBe(50);
    expect(rows[0].averageScore).toBe("4.00");
    expect(rows[1].correctRate).toBe(50);
    expect(rows[1].averageScore).toBe("1.00");
  });

  it("uses stored grading when the current answer or weight has changed", () => {
    const question = {
      id: 10,
      difficultyId: 1,
      questionContent: "Question",
      pivot: { score: 2 },
      answerOptions: [{ id: 99, isCorrectAnswer: true }],
    } as Question;
    const firstAttempt = attempt(
      1,
      1,
      "SUBMITTED",
      "2026-12-01T09:00:00.000Z",
      6
    );
    firstAttempt.questions = [
      {
        ...question,
        selectedAnswer: 1,
        isSelectedCorrect: true,
        earnedScore: "6.00",
      },
    ];
    const secondAttempt = attempt(
      2,
      2,
      "SUBMITTED",
      "2026-12-01T09:30:00.000Z",
      0
    );
    secondAttempt.questions = [
      {
        ...question,
        selectedAnswer: 99,
        isSelectedCorrect: false,
        earnedScore: "0.00",
      },
    ];
    const options = {
      sortOrder: null,
      students,
      examQuestions: [question],
      examAttempts: [firstAttempt, secondAttempt],
      difficulties: [{ id: 1, difficultyName: "Weighted" }] as Difficulty[],
      averageLabel: "Average",
    };

    const questionRow = buildResultTableData({
      ...options,
      viewMode: "question",
    })[0];
    const difficultyRow = buildResultTableData({
      ...options,
      viewMode: "difficulty",
    })[0];

    expect(questionRow.correctRate).toBe(50);
    expect(questionRow.averageScore).toBe("3.00");
    expect(difficultyRow.correctRate).toBe(50);
    expect(difficultyRow.averageScore).toBe("3.00");
  });
});
