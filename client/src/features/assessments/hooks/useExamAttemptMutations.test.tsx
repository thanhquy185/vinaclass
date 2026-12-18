// @vitest-environment jsdom
import { App } from "antd";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { act, renderHook } from "@testing-library/react";
import type { PropsWithChildren } from "react";
import { afterEach, expect, it, vi } from "vitest";
import { examAttemptService } from "@/features/assessments/api/exam-attempt.service";
import { assessmentQueryKeys } from "@/features/assessments/queryKeys";
import { useExamAttemptMutations } from "./useExamAttemptMutations";

afterEach(() => vi.restoreAllMocks());

it.each([true, false])(
  "invalidates exam progress after a tab event with autoSubmitted=%s",
  async (autoSubmitted) => {
    const queryClient = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    });
    const attemptKey = assessmentQueryKeys.attempts.list("student", 66);
    const examKey = assessmentQueryKeys.exams.byCourseGroupAndStudent(22, 66);
    queryClient.setQueryData(attemptKey, []);
    queryClient.setQueryData(examKey, { exams: [] });
    vi.spyOn(examAttemptService, "recordTabSwitch").mockResolvedValue({
      success: true,
      code: 200,
      message: "",
      data: { tabSwitchCount: 1, autoSubmitted },
    });

    const wrapper = ({ children }: PropsWithChildren) => (
      <QueryClientProvider client={queryClient}>
        <App>{children}</App>
      </QueryClientProvider>
    );
    const { result } = renderHook(() => useExamAttemptMutations(), { wrapper });

    await act(async () => {
      await result.current.updateViolation({
        examAttemptId: 814,
        eventId: "tab-blur-1",
        eventType: "TAB_BLUR",
      });
    });

    expect(queryClient.getQueryState(attemptKey)?.isInvalidated).toBe(
      autoSubmitted
    );
    expect(queryClient.getQueryState(examKey)?.isInvalidated).toBe(
      autoSubmitted
    );
  }
);
