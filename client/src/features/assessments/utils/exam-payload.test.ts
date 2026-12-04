import { expect, it } from "vitest";
import type { Exam } from "@/shared/types";
import { mapExamToCreatePayload, mapExamToUpdatePayload } from "./exam";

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

it("only sends edited fields for a legacy exam with archived questions", () => {
  const original = {
    id: 7,
    subjectId: 1,
    examName: "Old exam",
    startTime: "2026-03-01T01:00:00.000000Z",
    endTime: "2026-03-01T01:30:00.000000Z",
    durationMinutes: 30,
    courseGroups: [{ id: 2 }],
    questions: [{ id: 9, status: "archive", pivot: { score: 5 } }],
    examConfiguration: { showScore: true },
  } as unknown as Exam;

  expect(
    mapExamToUpdatePayload({ ...original, examName: "Renamed exam" }, original)
  ).toEqual({ examName: "Renamed exam" });
});

it("preserves question scores when changing their order", () => {
  const original = {
    id: 8,
    subjectId: 1,
    examName: "Ordered exam",
    startTime: "2026-03-01T01:00:00.000000Z",
    endTime: "2026-03-01T01:30:00.000000Z",
    durationMinutes: 30,
    courseGroups: [{ id: 2 }],
    questions: [
      { id: 1, pivot: { score: 3 } },
      { id: 2, pivot: { score: 7 } },
    ],
  } as unknown as Exam;

  expect(
    mapExamToUpdatePayload(
      { ...original, questions: [...original.questions].reverse() },
      original
    )?.questions
  ).toEqual([
    { id: 2, order: 1, score: 7 },
    { id: 1, order: 2, score: 3 },
  ]);
});
