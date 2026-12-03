import { expect, it } from "vitest";
import { shuffleArrayForAttempt } from "./exam";

it("keeps shuffled order stable for the same attempt", () => {
  const questions = Array.from({ length: 12 }, (_, index) => index + 1);
  const first = shuffleArrayForAttempt(questions, 42);

  expect(shuffleArrayForAttempt(questions, 42)).toEqual(first);
  expect(shuffleArrayForAttempt(questions, 43)).not.toEqual(first);
  expect([...first].sort((a, b) => a - b)).toEqual(questions);
  expect(questions).toEqual(
    Array.from({ length: 12 }, (_, index) => index + 1)
  );
});
