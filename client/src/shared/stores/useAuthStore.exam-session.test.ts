import { afterEach, expect, it } from "vitest";
import type { ExamAttempt, User } from "@/shared/types";
import { useAuthStore } from "./useAuthStore";
import { useExamDraftStore } from "@/features/assessments/stores/useExamDraftStore";
import { useExamSessionStore } from "@/features/assessments/stores/useExamSessionStore";

afterEach(() => useAuthStore.getState().logout());

it("clears a previous user's exam draft and attempt on account switch", () => {
  useAuthStore.getState().setAuth({ id: 1 } as User, null, "first-token");
  useExamDraftStore
    .getState()
    .setTestData({ id: 12, examName: "Private exam" });
  useExamSessionStore
    .getState()
    .initExam({ id: 31, examId: 12 } as ExamAttempt);

  useAuthStore.getState().setAuth({ id: 2 } as User, null, "second-token");

  expect(useExamDraftStore.getState().testData).toBeNull();
  expect(useExamSessionStore.getState().currentExam).toBeNull();
});
