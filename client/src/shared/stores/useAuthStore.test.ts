import { beforeEach, expect, it, vi } from "vitest";

beforeEach(() => {
  localStorage.clear();
  vi.resetModules();
});

it("preserves an unset gender when restoring a saved session", async () => {
  localStorage.setItem("auth-storage", JSON.stringify({
    state: {
      user: {
        id: 7,
        username: "student-7",
        profile: {
          fullName: "Student Seven",
          isFemale: null,
        },
      },
    },
    version: 1,
  }));

  const { useAuthStore } = await import("./useAuthStore");
  await useAuthStore.persist.rehydrate();

  expect(useAuthStore.getState().user?.profile.isFemale).toBeNull();
});
