import { expect, it } from "vitest";
import type { Exam } from "@/shared/types";
import { mapExamToCreatePayload } from "./exam";

it("preserves an empty warning message when saving an existing exam", () => {
  const exam = {
    id: 1,
    subjectId: 1,
    creatorId: 2,
    examName: "Sample exam",
    startTime: "2026-03-01T01:00:00.000000Z",
    endTime: "2026-03-01T01:30:00.000000Z",
    durationMinutes: 30,
    courseGroups: [{ id: 1 }],
    questions: [{ id: 1, pivot: { score: 10 } }],
    examConfiguration: { messageOnWarning: null },
  } as unknown as Partial<Exam>;

  expect(
    mapExamToCreatePayload(exam)?.configuration.messageOnWarning
  ).toBeNull();
});
