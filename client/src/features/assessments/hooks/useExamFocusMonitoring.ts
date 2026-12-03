import type { Dispatch, SetStateAction } from "react";
import { useEffect, useRef } from "react";
import type { ExamConfiguration } from "@/shared/types";
import type {
  ExamFocusEventType,
  ExamMode,
  UpdateViolation,
} from "@/features/assessments/types/examMonitoring";

interface UseExamFocusMonitoringOptions {
  configuration?: ExamConfiguration;
  mode: ExamMode;
  attemptId?: number;
  onViolation: (count: number, replaceLegacyCount?: boolean) => void;
  onViolationError: () => void;
  updateViolation: UpdateViolation;
  onWarning: Dispatch<SetStateAction<boolean>>;
  onKicked: Dispatch<SetStateAction<boolean>>;
}

export function useExamFocusMonitoring({
  configuration,
  mode,
  attemptId,
  onViolation,
  onViolationError,
  updateViolation,
  onWarning,
  onKicked,
}: UseExamFocusMonitoringOptions) {
  const isTabOut = useRef(false);
  const hasSyncedServerCount = useRef(false);
  const trackedAttemptId = useRef(attemptId);
  const transitionQueue = useRef<Promise<void>>(Promise.resolve());

  useEffect(() => {
    if (trackedAttemptId.current !== attemptId) {
      trackedAttemptId.current = attemptId;
      hasSyncedServerCount.current = false;
      isTabOut.current = false;
      transitionQueue.current = Promise.resolve();
    }

    const monitoringEnabled = Boolean(
      configuration?.hasMonitoring || configuration?.isLimitSwitchTab
    );
    if (!monitoringEnabled || !attemptId || mode !== "STUDENT") return;

    const recordTransition = (eventType: ExamFocusEventType) => {
      const transitionAttemptId = attemptId;
      const send = async () => {
        try {
          const result = await updateViolation({
            examAttemptId: transitionAttemptId,
            eventId: crypto.randomUUID(),
            eventType,
          });

          if (trackedAttemptId.current !== transitionAttemptId) return;
          if (eventType !== "TAB_BLUR") return;

          onViolation(result.tabSwitchCount, !hasSyncedServerCount.current);
          hasSyncedServerCount.current = true;

          if (result.autoSubmitted) onKicked(true);
        } catch {
          if (trackedAttemptId.current === transitionAttemptId) {
            onViolationError();
          }
        }
      };

      // Keep departure and return requests ordered so the server can pair them.
      transitionQueue.current = transitionQueue.current.then(send, send);
    };

    const markLeft = () => {
      if (isTabOut.current) return;

      isTabOut.current = true;
      onWarning(true);
      recordTransition("TAB_BLUR");
    };

    const markReturned = () => {
      if (!isTabOut.current) return;

      isTabOut.current = false;
      recordTransition("FOCUS");
    };

    const handleVisibilityChange = () => {
      if (document.hidden || !document.hasFocus()) {
        markLeft();
      } else {
        markReturned();
      }
    };

    const handleWindowFocus = () => {
      if (!document.hidden) markReturned();
    };

    document.addEventListener("visibilitychange", handleVisibilityChange);
    window.addEventListener("blur", markLeft);
    window.addEventListener("focus", handleWindowFocus);
    handleVisibilityChange();

    return () => {
      document.removeEventListener("visibilitychange", handleVisibilityChange);
      window.removeEventListener("blur", markLeft);
      window.removeEventListener("focus", handleWindowFocus);
    };
  }, [
    onViolation,
    onViolationError,
    configuration,
    attemptId,
    mode,
    updateViolation,
    onWarning,
    onKicked,
  ]);
}
