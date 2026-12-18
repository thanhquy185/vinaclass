import { Overlay } from "@/shared/components/ui/Overlay/Overlay";
import ExamResultOverview from "@/features/assessments/components/exam/ExamResultOverview";
import type { Exam } from "@/shared/types";

interface ExamResultModalProps {
  onClose: () => void;
  exam?: Exam;
  studentName?: string;
}

export default function ExamResultModal({
  onClose,
  exam,
  studentName,
}: ExamResultModalProps) {
  return (
    <Overlay onClose={onClose}>
      <main className="mb-20 flex max-h-[90vh] w-fit flex-col items-center overflow-y-auto rounded-lg bg-background-body-background px-8 py-8">
        <ExamResultOverview
          onCancel={onClose}
          exam={exam}
          studentName={studentName}
        />
      </main>
    </Overlay>
  );
}
