// @vitest-environment jsdom
import { act, renderHook, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { ExamConfiguration } from "@/shared/types";
import type { UpdateViolation } from "@/features/assessments/types/examMonitoring";

vi.mock("react-i18next", () => ({
  useTranslation: () => ({ t: (key: string) => key }),
}));

import { useExamFullscreenMonitoring } from "./useExamFullscreenMonitoring";

const configuration = { hasMonitoring: true } as ExamConfiguration;

afterEach(() => {
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
  Reflect.deleteProperty(document, "fullscreenElement");
  Reflect.deleteProperty(document.documentElement, "requestFullscreen");
});

describe("useExamFullscreenMonitoring", () => {
  it("records fullscreen exits for an active monitored attempt", async () => {
    Object.defineProperty(document, "fullscreenElement", {
      configurable: true,
      value: null,
    });
    const requestFullscreen = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(document.documentElement, "requestFullscreen", {
      configurable: true,
      value: requestFullscreen,
    });
    vi.stubGlobal("crypto", { randomUUID: vi.fn().mockReturnValue("exit-id") });

    const updateViolation = vi.fn<UpdateViolation>(async () => ({
      tabSwitchCount: 0,
      autoSubmitted: false,
    }));
    const onWarning = vi.fn();

    renderHook(() =>
      useExamFullscreenMonitoring({
        configuration,
        attemptId: 72,
        attemptStatus: "IN_PROGRESS",
        onWarning,
        onViolationError: vi.fn(),
        updateViolation,
      })
    );

    act(() => document.dispatchEvent(new Event("fullscreenchange")));

    await waitFor(() => expect(updateViolation).toHaveBeenCalledOnce());
    expect(updateViolation).toHaveBeenCalledWith({
      examAttemptId: 72,
      eventId: "exit-id",
      eventType: "FULLSCREEN_EXIT",
    });
    expect(onWarning).toHaveBeenCalledWith(true);
  });

  it("ignores fullscreen exits after the attempt has been submitted", async () => {
    Object.defineProperty(document, "fullscreenElement", {
      configurable: true,
      value: null,
    });
    Object.defineProperty(document.documentElement, "requestFullscreen", {
      configurable: true,
      value: vi.fn().mockResolvedValue(undefined),
    });

    const updateViolation = vi.fn<UpdateViolation>(async () => ({
      tabSwitchCount: 0,
      autoSubmitted: false,
    }));
    const onWarning = vi.fn();

    renderHook(() =>
      useExamFullscreenMonitoring({
        configuration,
        attemptId: 73,
        attemptStatus: "SUBMITTED",
        onWarning,
        onViolationError: vi.fn(),
        updateViolation,
      })
    );

    act(() => document.dispatchEvent(new Event("fullscreenchange")));

    await waitFor(() => expect(updateViolation).not.toHaveBeenCalled());
    expect(onWarning).not.toHaveBeenCalled();
  });
});
