// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import type { Exam } from "@/shared/types";
import ExamResultOverview from "./ExamResultOverview";

vi.mock("react-i18next", () => ({
  useTranslation: () => ({
    t: (key: string) => key,
    i18n: { language: "vi" },
  }),
}));
vi.mock("react-router-dom", () => ({ useNavigate: () => vi.fn() }));
vi.mock("@/shared/stores/useAuthStore", () => ({
  useAuthStore: () => ({ user: { profile: { fullName: "Teacher" } }, role: null }),
}));
vi.mock("@/shared/utils/role", () => ({
  getAuthenticatedRoleKind: () => "TEACHER",
}));
vi.mock("@/features/assessments/stores/useExamDraftStore", () => ({
  useExamDraftStore: () => ({
    testData: {
      examName: "Previous exam",
      examConfiguration: { isLimitSwitchTab: true, tabSwitchLimit: 3 },
      questions: [],
    },
  }),
}));
vi.mock("@/features/assessments/stores/useExamSessionStore", () => ({
  useExamSessionStore: () => ({
    examResult: {
      examAttempt: {
        totalScore: 0,
        startTime: "2026-12-18T04:38:07.000Z",
        submissionTime: "2026-12-18T04:38:11.000Z",
        examAttemptLog: { tabSwitchCount: 1 },
      },
      questions: [],
    },
    mode: "STUDENT",
    answers: {},
  }),
}));
vi.mock("@/features/assessments/components/exam/ExamResultQuestionReview", () => ({
  default: () => null,
}));

it("shows the selected exam's tab limit in the teacher result view", () => {
  const exam = {
    examName: "Current exam",
    examConfiguration: {
      isLimitSwitchTab: true,
      tabSwitchLimit: 1,
      showScore: false,
      allowPrint: false,
    },
    questions: [],
  } as unknown as Exam;

  render(<ExamResultOverview exam={exam} studentName="Student" />);

  expect(screen.getByText("1 / 1")).toBeTruthy();
  expect(screen.getByText("Current exam")).toBeTruthy();
  expect(screen.getByText("Student")).toBeTruthy();
  expect(screen.queryByText("Teacher")).toBeNull();
});
