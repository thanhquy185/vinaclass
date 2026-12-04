import { renderHook } from "@testing-library/react";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { expect, it, vi } from "vitest";
import type { ReactNode } from "react";
import type { Exam } from "@/shared/types";
import { useAddQuestionTestPageController } from "./useAddQuestionTestPageController";

const mockState = vi.hoisted(() => ({
  exam: null as Exam | null,
  draft: null as Partial<Exam> | null,
}));

vi.mock("@/features/assessments/hooks/useExamQueries", () => ({
  useExamDetail: () => ({
    exam: mockState.exam,
    isLoading: false,
    isFetching: false,
    isError: false,
    refetch: vi.fn(),
  }),
}));
vi.mock("@/features/catalogs/hooks/useDifficultyQueries", () => ({
  useDifficultyQueries: () => ({
    difficulties: [],
    isLoading: false,
    isFetching: false,
    isError: false,
    refetch: vi.fn(),
  }),
}));
vi.mock("@/features/question-bank/hooks/useQuestionQueries", () => ({
  useQuestionsOfUser: () => ({ personalQuestions: [] }),
  useQuestionsPublic: () => ({
    publicQuestions: [],
    isLoading: false,
    isFetching: false,
    isError: false,
    refetch: vi.fn(),
  }),
}));
vi.mock("@/features/assessments/hooks/useExamDraftActions", () => ({
  useExamDraftActions: () => ({
    formError: null,
    isSaving: false,
    clearFormError: vi.fn(),
    handleSave: vi.fn(),
  }),
}));
vi.mock("@/features/assessments/stores/useExamDraftStore", () => ({
  useExamDraftStore: (selector: (state: unknown) => unknown) =>
    selector({
      testData: mockState.draft,
      setTestData: vi.fn(),
      addQuestion: vi.fn(),
      removeQuestion: vi.fn(),
      moveQuestion: vi.fn(),
    }),
}));
vi.mock("@/features/assessments/stores/useExamSessionStore", () => ({
  useExamSessionStore: { getState: vi.fn() },
}));
vi.mock("@/shared/stores/useAuthStore", () => ({
  useAuthStore: () => ({ user: { id: 1 }, role: { code: "ADMIN" } }),
}));

function wrapper({ children }: { children: ReactNode }) {
  return (
    <MemoryRouter initialEntries={["/tests/41/edit/questions"]}>
      <Routes>
        <Route path="/tests/:id/edit/questions" element={children} />
      </Routes>
    </MemoryRouter>
  );
}

it("keeps the question editor open after the exam detail loads", () => {
  mockState.exam = { id: 41, questions: [] } as unknown as Exam;
  mockState.draft = { id: 41, examName: "Edited name", questions: [] };

  const { result } = renderHook(() => useAddQuestionTestPageController(), {
    wrapper,
  });

  expect(result.current.isEditMode).toBe(true);
  expect(result.current.examData?.examName).toBe("Edited name");
  expect(result.current.isExamNotFound).toBe(false);
});
