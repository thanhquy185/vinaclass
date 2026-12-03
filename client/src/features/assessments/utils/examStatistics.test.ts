import { describe, expect, it } from "vitest";
import type { ExamAttempt, User } from "@/shared/types";
import { buildExamStatisticsMetrics } from "./examStatistics";

describe("buildExamStatisticsMetrics retakes", () => {
  it("keeps the last submitted score during an active retake, then uses the new result", () => {
    const students = [{ id: 1 }, { id: 2 }] as User[];
    const firstSubmission = {
      id: 1,
      studentId: 1,
      status: "SUBMITTED",
      startTime: "2026-12-01T09:00:00.000Z",
      totalScore: 8,
    } as ExamAttempt;
    const activeRetake = {
      id: 2,
      studentId: 1,
      status: "IN_PROGRESS",
      startTime: "2026-12-01T10:00:00.000Z",
      totalScore: null,
    } as ExamAttempt;
    const duringRetake = buildExamStatisticsMetrics(students, [
      firstSubmission,
      activeRetake,
    ]);

    expect(duringRetake.submittedCount).toBe(1);
    expect(duringRetake.averageScore).toBe(8);
    expect(duringRetake.unsubmittedCount).toBe(1);

    const newSubmission = {
      ...activeRetake,
      status: "SUBMITTED",
      totalScore: 6,
    } as ExamAttempt;
    const afterRetake = buildExamStatisticsMetrics(students, [
      firstSubmission,
      newSubmission,
    ]);

    expect(afterRetake.submittedCount).toBe(1);
    expect(afterRetake.averageScore).toBe(6);
  });
});
