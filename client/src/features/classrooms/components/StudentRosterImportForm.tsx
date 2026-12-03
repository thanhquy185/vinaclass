import { Form, Input, Upload } from "antd";
import type { FormInstance, UploadFile, UploadProps } from "antd";
import { useTranslation } from "react-i18next";
import { Button } from "@/shared/components/ui";
import { AdminFormField } from "@/shared/components/admin";
import { requiredFieldRule } from "@/shared/utils/validation";
import type { StudentRosterImportValues } from "@/features/classrooms/types/courseRoster";
import type {
  CourseGroupStudentImportPreview,
  CourseGroupStudentImportResult,
} from "@/features/classrooms/types/classrooms";

interface StudentRosterImportFormProps {
  form: FormInstance<StudentRosterImportValues>;
  selectedFile: File | null;
  preview: CourseGroupStudentImportPreview | null;
  result: CourseGroupStudentImportResult | null;
  isBusy: boolean;
  sampleFileUrl: string;
  onBeforeUpload: UploadProps["beforeUpload"];
  onRemoveFile: () => void;
  onFinish: () => void;
}

export default function StudentRosterImportForm({
  form,
  selectedFile,
  preview,
  result,
  isBusy,
  sampleFileUrl,
  onBeforeUpload,
  onRemoveFile,
  onFinish,
}: StudentRosterImportFormProps) {
  const { t } = useTranslation("common");

  return (
    <Form
      id="student-roster-import-form"
      form={form}
      onFinish={onFinish}
      disabled={isBusy}
      className="flex flex-col gap-4 pt-3"
    >
      <Form.Item
        name="studentFile"
        hidden
        rules={[
          requiredFieldRule(t("courseGroupStudent.form.importFileRequired"), {
            whitespace: true,
          }),
        ]}
      >
        <Input />
      </Form.Item>
      <Form.Item noStyle shouldUpdate>
        {() => {
          const fileErrors = form.getFieldError("studentFile");

          return (
            <AdminFormField
              label={t("courseGroupStudent.form.content")}
              help={fileErrors[0]}
              validateStatus={fileErrors.length ? "error" : undefined}
              className="bg-transparent !p-0"
            >
              <Upload
                accept=".xlsx,.xls,.csv"
                maxCount={1}
                beforeUpload={onBeforeUpload}
                onRemove={() => {
                  onRemoveFile();
                  return true;
                }}
                fileList={
                  selectedFile
                    ? [
                        {
                          uid: "student-list",
                          name: selectedFile.name,
                          status: "done",
                        } satisfies UploadFile,
                      ]
                    : []
                }
                disabled={isBusy}
              >
                <Button disabled={isBusy}>
                  {t("courseGroupStudent.form.chooseFile")}
                </Button>
              </Upload>
            </AdminFormField>
          );
        }}
      </Form.Item>
      <p className="text-sm text-text-secondary">
        {t("courseGroupStudent.form.formatInstruction")}{" "}
        <a
          href={sampleFileUrl}
          download="danhsachSVmau.xlsx"
          className="font-medium text-primary-main hover:underline"
        >
          {t("courseGroupStudent.form.downloadSampleFile")}
        </a>
      </p>
      {preview && (
        <section
          className="space-y-3"
          aria-label={t(
            result
              ? "courseGroupStudent.form.resultTitle"
              : "courseGroupStudent.form.previewTitle"
          )}
        >
          <h3 className="font-semibold text-text-primary">
            {t(
              result
                ? "courseGroupStudent.form.resultTitle"
                : "courseGroupStudent.form.previewTitle"
            )}
          </h3>
          <p className="text-sm text-text-secondary">
            {result
              ? t("courseGroupStudent.form.resultSummary", {
                  added: result.count,
                  created: result.created.length,
                  skipped: result.skipped,
                  errors: result.errors,
                })
              : t("courseGroupStudent.form.previewSummary", {
                  create: preview.create_count,
                  enroll: preview.enroll_count,
                  skipped: preview.skipped,
                  errors: preview.errors,
                })}
          </p>
          {(result ? result.created.length : preview.create_count) > 0 && (
            <p className="text-sm text-text-secondary">
              {t("courseGroupStudent.form.temporaryAccountNotice")}
            </p>
          )}
          <div className="max-h-64 overflow-auto rounded border border-other-outlined-border">
            <table className="w-full text-left text-sm">
              <thead className="sticky top-0 bg-background-body-background">
                <tr>
                  <th className="p-2">#</th>
                  <th className="p-2">
                    {t("courseGroupStudent.form.studentCode")}
                  </th>
                  <th className="p-2">
                    {t("courseGroupStudent.form.fullName")}
                  </th>
                  <th className="p-2">Email</th>
                  <th className="p-2">
                    {t("courseGroupStudent.form.previewStatus")}
                  </th>
                </tr>
              </thead>
              <tbody>
                {(result?.rows ?? preview.rows).map((row) => (
                  <tr
                    key={row.row}
                    className="border-t border-other-outlined-border"
                  >
                    <td className="p-2">{row.row}</td>
                    <td className="p-2">{row.username || "—"}</td>
                    <td className="p-2">{row.full_name || "—"}</td>
                    <td className="p-2">{row.email || "—"}</td>
                    <td className="p-2">
                      {t(
                        `courseGroupStudent.form.previewStatuses.${row.status}`
                      )}
                      {row.reason ? `: ${row.reason}` : ""}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      )}
    </Form>
  );
}
