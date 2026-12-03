import { expect, it } from "vitest";
import { mapUser, mapUserUpdatePayload } from "./user.mapper";

it("keeps an unknown gender unset instead of treating it as male", () => {
  const user = mapUser({
    id: 7,
    username: "student-7",
    profile: { full_name: "Student Seven", is_female: null },
  });

  expect(user.profile.isFemale).toBeNull();
  expect(mapUserUpdatePayload({ isFemale: user.profile.isFemale })).toEqual({});
  expect(mapUser({ id: 8, profile: { is_female: false } }).profile.isFemale)
    .toBe(false);
});
