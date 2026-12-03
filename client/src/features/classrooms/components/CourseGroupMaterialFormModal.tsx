import { useEffect, useState } from "react";
import { Button, Form, Input, Modal, Upload } from "antd";
import type { UploadFile, UploadProps } from "antd";
import { FileText, X } from "lucide-react";
import { useTranslation } from "react-i18next";
import type { CourseGroupMaterial } from "@/features/classrooms/types/classrooms";
import type { CourseGroupMaterialFormValues } from "@/features/classrooms/types/courseGroupMaterialForm";
import {
  getCourseGroupMaterialFileError,
  getCourseGroupMaterialRequiredFileError,
} from "@/features/classrooms/utils/course-group-material.validate";
import { FormField } from "@/shared/components/ui";
import {
  maxLengthRule,
  requiredFieldRule,
  translatedValidationRule,
} from "@/shared/utils/validation";

interface MaterialModalFormValues extends CourseGroupMaterialFormValues {
  uploadFileName?: string;
}

interface CourseGroupMaterialFormModalProps {
  initialMaterial: CourseGroupMaterial | null;
  isBusy: boolean;
  onCancel: () => void;
  onSave: (
    values: CourseGroupMaterialFormValues,
    file: File | null
  ) => Promise<void>;
}

export default function CourseGroupMaterialFormModal({
  initialMaterial,
  isBusy,
  onCancel,
  onSave,
}: CourseGroupMaterialFormModalProps) {
  const { t } = useTranslation("common");
  const [form] = Form.useForm<MaterialModalFormValues>();
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [fileList, setFileList] = useState<UploadFile[]>([]);
  const isEditing = Boolean(initialMaterial);

  useEffect(() => {
    form.setFieldsValue({
      title: initialMaterial?.title ?? "",
      description: initialMaterial?.description ?? "",
    });
  }, [form, initialMaterial]);

  const clearSelectedFile = () => {
    setSelectedFile(null);
    setFileList([]);
    form.resetFields(["uploadFileName"]);
  };

  const beforeUpload: UploadProps["beforeUpload"] = (file) => {
    const validationError = getCourseGroupMaterialFileError(file);
    if (validationError) {
      clearSelectedFile();
      form.setFields([
        { name: "uploadFileName", errors: [t(validationError)] },
      ]);
      return Upload.LIST_IGNORE;
    }

    setSelectedFile(file);
    setFileList([file]);
    form.setFieldValue("uploadFileName", file.name);
    form.setFields([{ name: "uploadFileName", errors: [] }]);
    return false;
  };

  const handleFinish = async (values: MaterialModalFormValues) => {
    if (isBusy) return;

    await onSave(
      {
        title: values.title.trim(),
        description: values.description?.trim(),
      },
      selectedFile
    );
  };

  return (
    <Modal
      open
      width="min(640px, calc(100vw - 24px))"
      title={
        isEditing ? t("courseMaterials.edit") : t("courseMaterials.add")
      }
      onCancel={onCancel}
      destroyOnHidden
      maskClosable={!isBusy}
      closable={!isBusy}
      footer={null}
    >
      <Form
        form={form}
        layout="vertical"
        onFinish={handleFinish}
        className="flex flex-col"
      >
        <div className="flex flex-col gap-1 px-1 pb-2 pt-1 text-sm text-text-secondary">
          <p className="m-0">
            {isEditing
              ? t("courseMaterials.form.editDescription")
              : t("courseMaterials.form.createDescription")}
          </p>
        </div>

        <div className="flex flex-col gap-1 px-1 pt-2">
          <FormField
            name="title"
            label={t("courseMaterials.form.title")}
            rules={[
              requiredFieldRule(t("courseMaterials.titleRequired"), {
                whitespace: true,
              }),
              maxLengthRule(180, t("courseMaterials.titleTooLong")),
            ]}
            className="mb-3"
          >
            <Input
              maxLength={180}
              placeholder={t("courseMaterials.form.titlePlaceholder")}
            />
          </FormField>
          <FormField
            name="description"
            label={t("courseMaterials.form.description")}
            rules={[maxLengthRule(5000, t("courseMaterials.descriptionTooLong"))]}
            className="mb-3"
          >
            <Input.TextArea
              rows={3}
              maxLength={5000}
              showCount
              placeholder={t("courseMaterials.form.descriptionPlaceholder")}
            />
          </FormField>
          <FormField
            name="uploadFileName"
            hidden
            rules={[
              translatedValidationRule(
                () =>
                  getCourseGroupMaterialRequiredFileError(
                    isEditing,
                    Boolean(selectedFile)
                  ),
                t
              ),
            ]}
          >
            <Input />
          </FormField>

          {initialMaterial && !selectedFile && (
            <div className="mb-3 flex min-w-0 items-center gap-2 rounded-lg border border-other-outlined-border bg-background-body-background px-3 py-2 text-sm text-text-secondary">
              <FileText size={16} className="shrink-0 text-primary-main" />
              <span className="shrink-0 font-medium text-text-primary">
                {t("courseMaterials.form.currentFileLabel")}
              </span>
              <span className="min-w-0 truncate" title={initialMaterial.fileName}>
                {initialMaterial.fileName}
              </span>
            </div>
          )}

          <FormField noStyle shouldUpdate>
            {() => {
              const fileErrors = form.getFieldError("uploadFileName");

              return (
                <FormField
                  label={t("courseMaterials.form.file")}
                  required={!isEditing}
                  help={fileErrors[0] || t("courseMaterials.fileHelp")}
                  validateStatus={fileErrors.length ? "error" : undefined}
                  className="mb-4"
                >
                  <Upload.Dragger
                    accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.csv,.txt,.zip,.png,.jpg,.jpeg"
                    beforeUpload={beforeUpload}
                    fileList={fileList}
                    maxCount={1}
                    showUploadList={false}
                    disabled={isBusy}
                    className="!rounded-lg !border-dashed !border-other-outlined-border !bg-background-body-background hover:!border-primary-main"
                  >
                    <div className="flex min-h-20 flex-col items-center justify-center gap-1 px-3 py-3 text-center sm:flex-row sm:gap-3 sm:text-left">
                      <FileText size={20} className="shrink-0 text-primary-main" />
                      <div className="min-w-0 flex-1">
                        <p className="m-0 text-sm font-medium text-text-primary">
                          {t("courseMaterials.form.dropPrompt")}
                        </p>
                        <p className="m-0 mt-0.5 text-xs text-text-secondary">
                          {t("courseMaterials.form.dropHint")}
                        </p>
                      </div>
                      <Button className="sm:shrink-0">
                        {t("courseMaterials.form.chooseFile")}
                      </Button>
                    </div>
                  </Upload.Dragger>
                  {selectedFile && (
                    <div className="mt-2 flex min-w-0 items-center gap-2 rounded-lg border border-other-outlined-border px-3 py-2">
                      <FileText size={16} className="shrink-0 text-primary-main" />
                      <div className="min-w-0 flex-1">
                        <p
                          className="m-0 truncate text-sm font-medium text-text-primary"
                          title={selectedFile.name}
                        >
                          {selectedFile.name}
                        </p>
                        <p className="m-0 text-xs text-text-secondary">
                          {formatFileSize(selectedFile.size)} · {t("courseMaterials.form.readyToUpload")}
                        </p>
                      </div>
                      <Button
                        type="text"
                        danger
                        icon={<X size={16} />}
                        aria-label={t("courseMaterials.form.removeFile")}
                        onClick={clearSelectedFile}
                        disabled={isBusy}
                      />
                    </div>
                  )}
                </FormField>
              );
            }}
          </FormField>
        </div>

        <div className="mt-1 flex justify-end gap-2 border-t border-other-outlined-border px-1 pt-4">
          <Button htmlType="button" onClick={onCancel} disabled={isBusy}>
            {t("common.cancel")}
          </Button>
          <Button type="primary" htmlType="submit" loading={isBusy}>
            {isEditing
              ? t("courseMaterials.form.saveChanges")
              : t("courseMaterials.form.createAction")}
          </Button>
        </div>
      </Form>
    </Modal>
  );
}

function formatFileSize(size: number): string {
  if (size < 1024) return `${size} B`;
  if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`;
  return `${(size / (1024 * 1024)).toFixed(1)} MB`;
}
