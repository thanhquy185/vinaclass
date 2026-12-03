import type { Dispatch, SetStateAction } from "react";
import { useEffect } from "react";
import { useTranslation } from "react-i18next";
import type { ExamConfiguration, ExamStatus } from "@/shared/types";
import { useToastStore } from "@/shared/stores/useToastStore";
import type { UpdateViolation } from "@/features/assessments/types/examMonitoring";

interface UseExamFullscreenMonitoringOptions {
  configuration?: ExamConfiguration;
  attemptId?: number;
  attemptStatus?: ExamStatus;
  onWarning: Dispatch<SetStateAction<boolean>>;
  onViolationError: () => void;
  updateViolation: UpdateViolation;
}

export function useExamFullscreenMonitoring({
  configuration,
  attemptId,
  attemptStatus,
  onWarning,
  onViolationError,
  updateViolation,
}: UseExamFullscreenMonitoringOptions) {
  const { t } = useTranslation("common");
  const showToast = useToastStore((state) => state.showToast);

  useEffect(() => {
    if (!configuration?.hasMonitoring) return;

    const enterFullscreen = async () => {
      try {
        if (!document.fullscreenElement) {
          await document.documentElement.requestFullscreen();
        }
      } catch {
        showToast(t("examTaking.fullscreenError"), "error");
      }
    };

    enterFullscreen();

    const handleFullscreenChange = () => {
      if (!document.fullscreenElement) {
        const isAttemptActive =
          attemptStatus === "IN_PROGRESS" || attemptStatus === "SAVED";
        if (!isAttemptActive) return;

        onWarning(true);
        if (!attemptId) return;

        void updateViolation({
          examAttemptId: attemptId,
          eventId: crypto.randomUUID(),
          eventType: "FULLSCREEN_EXIT",
        }).catch(onViolationError);
      }
    };

    document.addEventListener("fullscreenchange", handleFullscreenChange);

    return () => {
      document.removeEventListener("fullscreenchange", handleFullscreenChange);
    };
  }, [
    configuration,
    attemptId,
    attemptStatus,
    onWarning,
    onViolationError,
    showToast,
    t,
    updateViolation,
  ]);
}
