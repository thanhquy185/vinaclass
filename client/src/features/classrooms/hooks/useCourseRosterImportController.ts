import { Form } from "antd";
import type { UploadProps } from "antd";
import { useState } from "react";
import { useTranslation } from "react-i18next";
import { useImportCourseGroupStudents } from "@/features/classrooms/hooks/useCourseGroupMutations";
import { courseGroupService } from "@/features/classrooms/api/course-group.service";
import type {
  CourseGroupStudentImportPreview,
  CourseGroupStudentImportResult,
} from "@/features/classrooms/types/classrooms";
import type { StudentRosterImportValues } from "@/features/classrooms/types/courseRoster";
import { useToastStore } from "@/shared/stores/useToastStore";
import { getApiErrorMessage } from "@/shared/utils/apiError";

interface UseCourseRosterImportControllerOptions {
  groupId: number;
}

export function useCourseRosterImportController({
  groupId,
}: UseCourseRosterImportControllerOptions) {
  const { t } = useTranslation("common");
  const showToast = useToastStore((state) => state.showToast);
  const importMutation = useImportCourseGroupStudents();
  const [importForm] = Form.useForm<StudentRosterImportValues>();
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [preview, setPreview] =
    useState<CourseGroupStudentImportPreview | null>(null);
  const [result, setResult] = useState<CourseGroupStudentImportResult | null>(
    null
  );
  const [isPreviewing, setIsPreviewing] = useState(false);

  const resetImportForm = () => {
    setSelectedFile(null);
    setPreview(null);
    setResult(null);
    importForm.resetFields();
  };

  const handleBeforeUpload: UploadProps["beforeUpload"] = (file) => {
    setSelectedFile(file);
    setPreview(null);
    setResult(null);
    importForm.setFieldsValue({ studentFile: file.name });
    importForm.setFields([{ name: "studentFile", errors: [] }]);
    return false;
  };

  const handleRemoveFile = () => {
    setSelectedFile(null);
    setPreview(null);
    setResult(null);
    importForm.resetFields(["studentFile"]);
  };

  async function handleImportStudents() {
    const file = selectedFile;
    if (!file || result) return;

    try {
      if (!preview) {
        setIsPreviewing(true);
        const response = await courseGroupService.previewStudentImport(
          groupId,
          file
        );
        setPreview(response.data);
        return;
      }

      const response = await importMutation.mutateAsync({ groupId, file });
      setResult(response.data);
      const { count, created, errors } = response.data;

      if (errors > 0) {
        showToast(
          t("courseGroupStudent.form.importPartialSuccess", {
            added: count,
            missing: errors,
          }),
          "warning"
        );
      } else if (count > 0) {
        showToast(
          t("courseGroupStudent.form.importSuccess", {
            count,
            created: created.length,
          }),
          "success"
        );
      } else {
        showToast(t("courseGroupStudent.form.importNoChanges"), "info");
      }
    } catch (error: unknown) {
      showToast(
        getApiErrorMessage(error) ?? t("courseGroupStudent.form.importError"),
        "error"
      );
    } finally {
      setIsPreviewing(false);
    }
  }

  return {
    importForm,
    selectedFile,
    preview,
    result,
    isImporting: importMutation.isPending,
    isPreviewing,
    handleBeforeUpload,
    handleRemoveFile,
    handleImportStudents,
    reset: resetImportForm,
  };
}
