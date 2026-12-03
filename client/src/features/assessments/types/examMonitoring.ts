export type ExamMode = "STUDENT" | "PREVIEW";
export type ExamFocusEventType = "TAB_BLUR" | "FOCUS";
export type ExamViolationEventType = ExamFocusEventType | "FULLSCREEN_EXIT";

export interface ViolationUpdate {
  examAttemptId: number;
  eventId: string;
  eventType: ExamViolationEventType;
}

export interface ViolationRecordResponse {
  tabSwitchCount: number;
  autoSubmitted: boolean;
}

export type UpdateViolation = (
  input: ViolationUpdate
) => Promise<ViolationRecordResponse>;
