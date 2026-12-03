import axiosClient from "@/shared/api/axios";
import type {
  ApiResponse,
  ExamAttempt,
  ExamResponseData,
  ExamReviewResponse,
} from "@/shared/types";
import type { ExamViolationEventType } from "@/features/assessments/types/examMonitoring";

export const examAttemptService = {
  grantRetake: (payload: {
    courseGroupId: number;
    examId: number;
    studentId: number;
  }): Promise<ApiResponse<{ id: number }>> =>
    axiosClient.post("/exam-attempts/retake-grants", {
      course_group_id: payload.courseGroupId,
      exam_id: payload.examId,
      student_id: payload.studentId,
    }),

  startExam: ({
    studentId,
    examId,
  }: {
    studentId: number;
    examId: number;
  }): Promise<ApiResponse<ExamAttempt>> => {
    return axiosClient.post("/exam-attempts/start-test", {
      student_id: studentId,
      exam_id: examId,
    });
  },

  updateAnswers: (
    examAttemptId: number,
    answers: { questionId: number; answerId: number }[]
  ): Promise<ApiResponse<null>> => {
    return axiosClient.put(
      `/exam-attempts/update-student-test/${examAttemptId}`,
      {
        answers: answers.map(({ questionId, answerId }) => ({
          question_id: questionId,
          answer_id: answerId,
        })),
      }
    );
  },

  submitExam: (
    examAttemptId: number,
    answers: { questionId: number; answerId: number | null }[]
  ): Promise<ApiResponse<ExamResponseData>> => {
    return axiosClient.put(`/exam-attempts/submit-test/${examAttemptId}`, {
      answers: answers.map(({ questionId, answerId }) => ({
        question_id: questionId,
        answer_id: answerId,
      })),
    });
  },

  recordTabSwitch: (
    examAttemptId: number,
    payload: { eventId: string; eventType: ExamViolationEventType }
  ): Promise<
    ApiResponse<{ tabSwitchCount: number; autoSubmitted: boolean }>
  > => {
    return axiosClient.post(`/exam-attempt-logs/${examAttemptId}/tab-switch`, {
      event_id: payload.eventId,
      event_type: payload.eventType,
    });
  },

  getReviewResult: (
    examAttemptId: number
  ): Promise<ApiResponse<ExamResponseData>> => {
    return axiosClient.get(`/exam-attempts/review-result/${examAttemptId}`);
  },

  getAllAttempts: (): Promise<ApiResponse<ExamAttempt[]>> =>
    axiosClient.get("/exam-attempts"),

  getAttemptsByStudent: (
    studentId: number
  ): Promise<ApiResponse<{ examAttempts: ExamAttempt[] }>> =>
    axiosClient.get(`/exam-attempts/get-by-student/${studentId}`),

  getAttemptsByCourseGroupAndExam: (
    courseGroupId: number,
    examId: number
  ): Promise<ApiResponse<ExamReviewResponse>> => {
    return axiosClient.get(
      `/exam-attempts/get-by-course-group-exam/${courseGroupId}/${examId}`
    );
  },
};
