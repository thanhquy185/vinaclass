import { useState } from "react";
import { useCourseRosterImportController } from "@/features/classrooms/hooks/useCourseRosterImportController";
import { useManualStudentEnrollmentController } from "@/features/classrooms/hooks/useManualStudentEnrollmentController";

interface UseCourseRosterFormControllerOptions {
  groupId: number;
  onClose: () => void;
}

export function useCourseRosterFormController({
  groupId,
  onClose,
}: UseCourseRosterFormControllerOptions) {
  const [selectedTab, setSelectedTab] = useState("manual");
  const manualEnrollment = useManualStudentEnrollmentController({
    groupId,
    onClose,
  });
  const rosterImport = useCourseRosterImportController({ groupId });
  const isBusy =
    manualEnrollment.isAdding ||
    rosterImport.isImporting ||
    rosterImport.isPreviewing;

  const handleClose = () => {
    if (isBusy) return;

    manualEnrollment.reset();
    rosterImport.reset();
    onClose();
  };

  return {
    studentForm: manualEnrollment.studentForm,
    importForm: rosterImport.importForm,
    selectedTab,
    setSelectedTab,
    selectedFile: rosterImport.selectedFile,
    preview: rosterImport.preview,
    result: rosterImport.result,
    isBusy,
    isAdding: manualEnrollment.isAdding,
    isImporting: rosterImport.isImporting,
    isPreviewing: rosterImport.isPreviewing,
    handleBeforeUpload: rosterImport.handleBeforeUpload,
    handleRemoveFile: rosterImport.handleRemoveFile,
    handleImportStudents: rosterImport.handleImportStudents,
    handleAddStudent: manualEnrollment.handleAddStudent,
    handleClose,
  };
}
