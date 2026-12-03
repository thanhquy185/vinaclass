// @vitest-environment jsdom
import { act, renderHook, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { ExamConfiguration } from "@/shared/types";
import type { UpdateViolation } from "@/features/assessments/types/examMonitoring";
import { useExamFocusMonitoring } from "./useExamFocusMonitoring";

const makeConfiguration = (hasMonitoring: boolean, isLimitSwitchTab: boolean) =>
  ({
    hasMonitoring,
    isLimitSwitchTab,
    tabSwitchLimit: 1,
  }) as ExamConfiguration;

afterEach(() => {
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

describe("useExamFocusMonitoring", () => {
  it("records leaving and returning when monitoring is enabled without a switch limit", async () => {
    vi.spyOn(document, "hasFocus").mockReturnValue(true);
    vi.stubGlobal("crypto", {
      randomUUID: vi
        .fn()
        .mockReturnValueOnce("blur-id")
        .mockReturnValueOnce("focus-id"),
    });

    const updateViolationMock = vi.fn<UpdateViolation>(async () => ({
      tabSwitchCount: 1,
      autoSubmitted: false,
    }));
    const updateViolation: UpdateViolation = updateViolationMock;
    const onViolation = vi.fn();
    const onWarning = vi.fn();
    const onKicked = vi.fn();
    const onViolationError = vi.fn();

    renderHook(() =>
      useExamFocusMonitoring({
        configuration: makeConfiguration(true, false),
        mode: "STUDENT",
        attemptId: 42,
        onViolation,
        onViolationError,
        updateViolation,
        onWarning,
        onKicked,
      })
    );

    act(() => window.dispatchEvent(new Event("blur")));
    await waitFor(() => expect(updateViolationMock).toHaveBeenCalledTimes(1));
    act(() => window.dispatchEvent(new Event("focus")));
    await waitFor(() => expect(updateViolationMock).toHaveBeenCalledTimes(2));

    expect(
      updateViolationMock.mock.calls.map(([input]) => input.eventType)
    ).toEqual(["TAB_BLUR", "FOCUS"]);
    expect(onViolation).toHaveBeenCalledOnce();
    expect(onWarning).toHaveBeenCalledWith(true);
    expect(onKicked).not.toHaveBeenCalled();
    expect(onViolationError).not.toHaveBeenCalled();
  });

  it("keeps automatic submission tied to the enabled switch limit", async () => {
    vi.spyOn(document, "hasFocus").mockReturnValue(true);
    vi.stubGlobal("crypto", { randomUUID: vi.fn().mockReturnValue("blur-id") });

    const updateViolation = vi.fn<UpdateViolation>(async () => ({
      tabSwitchCount: 1,
      autoSubmitted: true,
    }));
    const onKicked = vi.fn();

    renderHook(() =>
      useExamFocusMonitoring({
        configuration: makeConfiguration(false, true),
        mode: "STUDENT",
        attemptId: 43,
        onViolation: vi.fn(),
        onViolationError: vi.fn(),
        updateViolation,
        onWarning: vi.fn(),
        onKicked,
      })
    );

    act(() => window.dispatchEvent(new Event("blur")));
    await waitFor(() => expect(onKicked).toHaveBeenCalledWith(true));
    expect(updateViolation).toHaveBeenCalledWith(
      expect.objectContaining({ eventType: "TAB_BLUR", examAttemptId: 43 })
    );
  });
});
