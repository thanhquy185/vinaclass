import { Empty, Tag } from "antd";
import {
  ArrowRight,
  CalendarClock,
  ClipboardList,
  Copy,
  UsersRound,
} from "lucide-react";
import { Link } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { Button } from "@/shared/components/ui";
import type { StudentExam } from "@/shared/types";
import { getTestsStatus } from "@/features/assessments/utils/exam";
import CourseGradebookLayout from "@/features/classrooms/components/CourseGradebookLayout";

interface CourseGroupGradebookTabProps {
  courseGroupId: number;
  joinCode?: string;
  studentCount: number;
  exams: StudentExam[];
  now: Date;
  onCopyJoinCode: () => void;
}

export default function CourseGroupGradebookTab({
  courseGroupId,
  joinCode,
  studentCount,
  exams,
  now,
  onCopyJoinCode,
}: CourseGroupGradebookTabProps) {
  const { t, i18n } = useTranslation();
  const locale = i18n.resolvedLanguage?.startsWith("vi") ? "vi-VN" : "en-US";

  const studentInvitation = studentCount === 0 && (
    <div className="flex flex-col gap-4 rounded-md border border-dashed border-other-outlined-border bg-background-body-background p-4 sm:flex-row sm:items-center sm:justify-between">
      <div className="flex items-start gap-3">
        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-background-paper text-primary-main shadow-sm">
          <UsersRound size={19} aria-hidden="true" />
        </span>
        <div>
          <h3 className="text-body-2 font-medium text-text-primary">
            {t("courseElement.grades.noStudentsTitle")}
          </h3>
          <p className="text-caption mt-1 text-text-secondary">
            {t("courseElement.grades.noStudentsDescription")}
          </p>
        </div>
      </div>
      <Button
        variant="outline"
        color="primary"
        onClick={onCopyJoinCode}
        disabled={!joinCode}
        className="shrink-0 rounded-full"
      >
        <Copy size={16} aria-hidden="true" />
        {t("courseElement.news.copyClassCode")}
      </Button>
    </div>
  );

  return (
    <CourseGradebookLayout
      title={t("courseElement.tabs.grades")}
      description={t("courseElement.grades.description")}
      listTitle={t("courseElement.grades.assignedTests")}
      listDescription={t("courseElement.grades.assignedTestsHint")}
      listCount={t("courseElement.grades.testCount", { count: exams.length })}
      afterHeader={studentInvitation}
    >
      {exams.length === 0 ? (
        <Empty
          className="rounded-md border border-dashed border-other-outlined-border bg-background-body-background py-8"
          description={t("courseElement.grades.empty")}
        />
      ) : (
        <div>
          {exams.map((exam) => {
            const status = getTestsStatus(
              exam.startTime,
              exam.endTime,
              now
            ).status;
            const statusKey =
              status === "UPCOMING"
                ? "notOpen"
                : status === "OPENING"
                  ? "open"
                  : "closed";
            const statusColor =
              status === "UPCOMING"
                ? "gold"
                : status === "OPENING"
                  ? "blue"
                  : "default";

            return (
              <article
                key={exam.id}
                className="flex min-h-[88px] flex-wrap items-center gap-4 border-b border-other-divider py-4 last:border-b-0 transition-colors hover:bg-background-body-background/40 sm:gap-5"
              >
                <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-background-body-background text-text-secondary">
                  <ClipboardList size={20} aria-hidden="true" />
                </span>
                <div className="min-w-0 flex-1">
                  <h4 className="truncate text-base font-medium text-text-primary">
                    {exam.examName}
                  </h4>
                  <div className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-text-secondary">
                    {t("courseElement.classwork.durationText", {
                      minutes: exam.durationMinutes,
                      unit: t("courseElement.common.minuteUnit"),
                    })}
                    <span className="inline-flex items-center gap-1">
                      <CalendarClock size={14} aria-hidden="true" />
                      {new Date(exam.startTime).toLocaleString(locale, {
                        dateStyle: "medium",
                        timeStyle: "short",
                      })}
                      {" – "}
                      {new Date(exam.endTime).toLocaleString(locale, {
                        dateStyle: "medium",
                        timeStyle: "short",
                      })}
                    </span>
                  </div>
                </div>
                <Tag color={statusColor} className="m-0">
                  {t(`courseElement.classwork.status.${statusKey}`)}
                </Tag>
                <Link
                  to={`/tests/${exam.id}/result/${courseGroupId}`}
                  className="inline-flex min-h-10 items-center gap-2 rounded-lg border border-other-outlined-border bg-background-paper px-4 text-sm font-medium text-primary-main transition-colors hover:bg-primary-background"
                >
                  {t("courseElement.grades.viewResults")}
                  <ArrowRight size={16} aria-hidden="true" />
                </Link>
              </article>
            );
          })}
        </div>
      )}
    </CourseGradebookLayout>
  );
}
