import { Empty, Spin } from "antd";
import { Check, ClipboardList, Eye } from "lucide-react";
import { useTranslation } from "react-i18next";
import type { StudentExam } from "@/shared/types";
import { Button, QueryErrorAlert } from "@/shared/components/ui";
import { getTestsStatus } from "@/features/assessments/utils/exam";
import CourseGradebookLayout from "@/features/classrooms/components/CourseGradebookLayout";

interface CourseStudentGradebookTabProps {
  exams: StudentExam[];
  now: Date;
  isLoading: boolean;
  isFetching: boolean;
  isError: boolean;
  onRetry: () => void;
  onViewResult: (examAttemptId: number) => void;
}

export default function CourseStudentGradebookTab({
  exams,
  now,
  isLoading,
  isFetching,
  isError,
  onRetry,
  onViewResult,
}: CourseStudentGradebookTabProps) {
  const { t, i18n } = useTranslation();
  const locale = i18n.resolvedLanguage?.startsWith("vi") ? "vi-VN" : "en-US";
  const numberFormatter = new Intl.NumberFormat(locale, {
    maximumFractionDigits: 2,
  });

  return (
    <CourseGradebookLayout
      title={t("courseElement.grades.studentTitle")}
      description={t("courseElement.grades.studentDescription")}
      listTitle={t("courseElement.grades.studentTests")}
      listDescription={t("courseElement.grades.studentTestsHint")}
      listCount={t("courseElement.grades.testCount", { count: exams.length })}
    >
      {isLoading ? (
        <div className="flex min-h-40 items-center justify-center">
          <Spin />
        </div>
      ) : isError ? (
        <QueryErrorAlert
          className="m-4"
          message={t("courseElement.classwork.loadError")}
          retryLabel={t("courseElement.retry")}
          onRetry={onRetry}
          isRetrying={isFetching}
        />
      ) : exams.length === 0 ? (
        <Empty
          className="rounded-md border border-dashed border-other-outlined-border bg-background-body-background py-8"
          description={t("courseElement.grades.studentEmpty")}
        />
      ) : (
        <div>
          {exams.map((exam) => {
            const attempt = exam.examAttempt;
            const testStatus = getTestsStatus(
              exam.startTime,
              exam.endTime,
              now
            ).status;
            const hasScore =
              attempt?.totalScore !== null &&
              attempt?.totalScore !== undefined;
            const statusKey = hasScore
              ? "graded"
              : attempt?.status === "SUBMITTED"
                ? "submitted"
                : attempt?.status === "IN_PROGRESS" ||
                    attempt?.status === "SAVED"
                  ? "inProgress"
                  : attempt?.status === "CANCELLED"
                    ? "cancelled"
                    : testStatus === "UPCOMING"
                      ? "notOpen"
                      : testStatus === "CLOSED"
                        ? "closed"
                        : "notStarted";
            return (
              <article
                key={exam.id}
                className="flex min-h-[72px] flex-wrap items-center gap-3 border-b border-other-divider py-3 last:border-b-0 transition-colors hover:bg-background-body-background/40 sm:gap-5"
              >
                <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full border-2 border-other-outlined-border text-text-secondary">
                  {hasScore ? (
                    <Check size={21} aria-hidden="true" />
                  ) : (
                    <ClipboardList size={21} aria-hidden="true" />
                  )}
                </span>
                <div className="min-w-0 flex-1 py-1">
                  <h3 className="truncate text-base font-medium text-text-primary">
                    {exam.examName}
                  </h3>
                  <p className="mt-1 truncate text-sm text-text-secondary">
                    {t("courseElement.classwork.durationText", {
                      minutes: exam.durationMinutes,
                      unit: t("courseElement.common.minuteUnit"),
                    })}
                  </p>
                </div>
                <div className="min-w-24 text-right">
                  {hasScore ? (
                    <>
                      <p className="text-caption text-text-secondary">
                        {t("courseElement.classwork.scoreLabel")}
                      </p>
                      <p className="text-body-2 font-semibold text-text-primary">
                        {numberFormatter.format(Number(attempt?.totalScore))}
                        /10
                      </p>
                    </>
                  ) : (
                    <p className="min-w-[100px] text-right text-sm text-text-secondary">
                      {t(`courseElement.classwork.status.${statusKey}`)}
                    </p>
                  )}
                </div>
                {attempt?.status === "SUBMITTED" && attempt.id && (
                  <Button
                    type="button"
                    variant="outline"
                    color="primary"
                    size="medium"
                    className="!rounded-lg"
                    onClick={() => onViewResult(attempt.id)}
                  >
                    <Eye size={16} aria-hidden="true" />
                    {t("courseElement.classwork.viewResult")}
                  </Button>
                )}
              </article>
            );
          })}
        </div>
      )}
    </CourseGradebookLayout>
  );
}
