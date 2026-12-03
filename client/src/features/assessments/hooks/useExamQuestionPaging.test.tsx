// @vitest-environment jsdom
import { act, renderHook } from "@testing-library/react";
import { beforeEach, expect, it, vi } from "vitest";
import type { Question } from "@/shared/types";
import { useExamQuestionPaging } from "./useExamQuestionPaging";

const confirm = vi.hoisted(() => vi.fn());

vi.mock("react-i18next", () => ({
  useTranslation: () => ({ t: (key: string) => key }),
}));
vi.mock("@/hooks/shared/useConfirmation", () => ({
  useConfirmation: () => confirm,
}));

const questions = [1, 2, 3, 4, 5].map((id) => ({ id })) as Question[];

beforeEach(() => confirm.mockClear());

it("shows every question when the page limit is disabled", () => {
  const { result } = renderHook(() =>
    useExamQuestionPaging({
      questions,
      answers: {},
      configuration: { limitQuestionsPerPage: -1 },
      hasUnansweredQuestions: true,
      onSubmit: vi.fn(),
    })
  );

  expect(
    result.current.currentQuestions.map((question) => question.id)
  ).toEqual([1, 2, 3, 4, 5]);
  expect(result.current.currentPage).toBe(0);
});

it("moves by configured pages and prevents returning when disabled", () => {
  const { result } = renderHook(() =>
    useExamQuestionPaging({
      questions,
      answers: {},
      configuration: {
        limitQuestionsPerPage: 2,
        allowBackLastQuestion: false,
      },
      hasUnansweredQuestions: true,
      onSubmit: vi.fn(),
    })
  );

  expect(
    result.current.currentQuestions.map((question) => question.id)
  ).toEqual([1, 2]);
  act(() => result.current.handleNextQuestion());
  expect(confirm).toHaveBeenCalledOnce();
  expect(result.current.currentPage).toBe(0);

  act(() => confirm.mock.lastCall?.[0].onConfirm());
  expect(
    result.current.currentQuestions.map((question) => question.id)
  ).toEqual([3, 4]);
  expect(result.current.currentQuestionIndex).toBe(2);

  act(() => result.current.handlePreviousQuestion());
  expect(result.current.currentPage).toBe(1);
});
