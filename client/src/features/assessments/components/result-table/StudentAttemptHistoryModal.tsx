import { useTranslation } from "react-i18next";
import { Clock3, History, ShieldAlert } from "lucide-react";
import { AppDialog } from "@/shared/components/ui";
import type { StudentResultRow } from "@/features/assessments/utils/buildResultTableData";

interface StudentAttemptHistoryModalProps {
  student: StudentResultRow | null;
  onClose: () => void;
}

function formatDateTime(value: string | undefined, locale: string): string {
  if (!value) return "—";

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return "—";

  return new Intl.DateTimeFormat(locale, {
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
  }).format(date);
}

function formatDuration(seconds: number, isEnglish: boolean): string {
  const minutes = Math.floor(seconds / 60);
  const remainingSeconds = seconds % 60;
  const secondLabel = isEnglish ? "sec" : "giây";
  const minuteLabel = isEnglish ? "min" : "phút";

  if (minutes === 0) return `${remainingSeconds} ${secondLabel}`;
  if (remainingSeconds === 0) return `${minutes} ${minuteLabel}`;
  return `${minutes} ${minuteLabel} ${remainingSeconds} ${secondLabel}`;
}

export default function StudentAttemptHistoryModal({
  student,
  onClose,
}: StudentAttemptHistoryModalProps) {
  const { t, i18n } = useTranslation();
  const attempts = student?.attemptHistory ?? [];
  const locale = i18n.language.startsWith("en") ? "en-US" : "vi-VN";

  return (
    <AppDialog
      open={Boolean(student)}
      title={t("resultPage.history.title")}
      description={student?.fullName}
      icon={<History size={21} />}
      tone="primary"
      width="min(720px, calc(100vw - 32px))"
      onClose={onClose}
    >
      <div className="space-y-4 p-5 sm:p-6">
        {attempts.map(({ examAttempt }, index) => {
          const events = examAttempt.tabSwitchEvents ?? [];
          const statusKey = examAttempt.status.toLowerCase();
          const count =
            examAttempt.examAttemptLog?.tabSwitchCount ??
            events.filter(
              ({ eventType }) =>
                eventType === "TAB_BLUR" || eventType === "TAB_SWITCH"
            ).length;

          return (
            <article
              key={examAttempt.id}
              className="overflow-hidden rounded-xl border border-other-outlined-border bg-background-paper"
            >
              <div className="flex flex-wrap items-center justify-between gap-2 border-b border-other-divider bg-background-body-background px-4 py-3">
                <div className="flex items-center gap-2">
                  <span className="text-body-2 font-semibold text-text-primary">
                    {t("resultPage.history.attempt", {
                      number: attempts.length - index,
                    })}
                  </span>
                  {index === 0 && (
                    <span className="bg-primary-main/10 text-caption rounded-full px-2 py-0.5 font-medium text-primary-main">
                      {t("resultPage.history.latest")}
                    </span>
                  )}
                </div>
                <span className="text-caption rounded-full bg-background-paper px-2.5 py-1 font-medium text-text-secondary">
                  {t(`resultPage.history.status.${statusKey}`)}
                </span>
              </div>

              <div className="space-y-4 p-4">
                <div className="text-body-2 flex flex-wrap items-center gap-x-5 gap-y-2 text-text-secondary">
                  <span className="inline-flex items-center gap-2">
                    <Clock3 size={15} aria-hidden="true" />
                    {formatDateTime(
                      examAttempt.startTime ?? examAttempt.createdAt,
                      locale
                    )}
                  </span>
                  {examAttempt.status === "SUBMITTED" &&
                    examAttempt.totalScore != null && (
                      <span className="font-semibold text-text-primary">
                        {t("resultPage.history.score", {
                          score: Number(examAttempt.totalScore).toFixed(2),
                        })}
                      </span>
                    )}
                </div>

                <section className="border-alert-error-main/20 bg-alert-error-main/5 rounded-lg border p-3">
                  <div className="text-body-2 text-alert-error-main mb-2 flex items-center gap-2 font-semibold">
                    <ShieldAlert size={16} aria-hidden="true" />
                    <span>{t("resultPage.history.violations")}</span>
                    <span className="text-caption ml-auto rounded-full bg-background-paper px-2 py-0.5">
                      {t("resultPage.history.violationCount", { count })}
                    </span>
                  </div>

                  {events.length > 0 ? (
                    <ol className="border-alert-error-main/25 space-y-2 border-l pl-3">
                      {events.map((event) => (
                        <li
                          key={event.id}
                          className="text-caption before:bg-alert-error-main relative flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-text-secondary before:absolute before:-left-[17px] before:h-2 before:w-2 before:rounded-full"
                        >
                          <span className="flex flex-col gap-0.5">
                            <span className="font-medium text-text-primary">
                              {t(
                                `resultPage.history.event.${event.eventType.toLowerCase()}`
                              )}
                            </span>
                            {event.eventType === "FOCUS" &&
                              event.durationSeconds != null && (
                                <span className="text-text-secondary">
                                  {t("resultPage.history.outsideDuration", {
                                    duration: formatDuration(
                                      event.durationSeconds,
                                      i18n.language.startsWith("en")
                                    ),
                                  })}
                                </span>
                              )}
                          </span>
                          <time dateTime={event.createdAt}>
                            {formatDateTime(event.createdAt, locale)}
                          </time>
                        </li>
                      ))}
                    </ol>
                  ) : (
                    <p className="text-caption text-text-secondary">
                      {t("resultPage.history.noEvents")}
                    </p>
                  )}
                </section>
              </div>
            </article>
          );
        })}
      </div>
    </AppDialog>
  );
}
