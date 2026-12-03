import { useState } from "react";
import type { ExamConfiguration, ExamStatus } from "@/shared/types";
import type {
  ExamMode,
  UpdateViolation,
} from "@/features/assessments/types/examMonitoring";
import { useExamFullscreenMonitoring } from "@/features/assessments/hooks/useExamFullscreenMonitoring";
import { useExamFocusMonitoring } from "@/features/assessments/hooks/useExamFocusMonitoring";
import { useExamContentRestrictions } from "@/features/assessments/hooks/useExamContentRestrictions";

interface UseExamMonitoringOptions {
  configuration?: ExamConfiguration;
  mode: ExamMode;
  attemptId?: number;
  attemptStatus?: ExamStatus;
  onViolation: (count: number, replaceLegacyCount?: boolean) => void;
  onViolationError: () => void;
  updateViolation: UpdateViolation;
}

export function useExamMonitoring({
  configuration,
  mode,
  attemptId,
  attemptStatus,
  onViolation,
  onViolationError,
  updateViolation,
}: UseExamMonitoringOptions) {
  const [showWarning, setShowWarning] = useState(false);
  const [showKicked, setShowKicked] = useState(false);
  const activeConfiguration = mode === "STUDENT" ? configuration : undefined;

  useExamFullscreenMonitoring({
    configuration: activeConfiguration,
    attemptId,
    attemptStatus,
    onWarning: setShowWarning,
    onViolationError,
    updateViolation,
  });
  useExamFocusMonitoring({
    configuration: activeConfiguration,
    mode,
    attemptId,
    onViolation,
    onViolationError,
    updateViolation,
    onWarning: setShowWarning,
    onKicked: setShowKicked,
  });
  useExamContentRestrictions(activeConfiguration);

  return { showWarning, showKicked, setShowWarning };
}
