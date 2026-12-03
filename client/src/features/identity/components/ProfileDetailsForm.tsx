import { Form, Input, Radio, Upload } from "antd";
import type { FormInstance, UploadProps } from "antd";
import { ImagePlus, Pencil } from "lucide-react";
import { useState } from "react";
import { useTranslation } from "react-i18next";
import { Button, IdentityAvatar } from "@/shared/components/ui";
import type { User } from "@/features/identity/types/identity";
import type { ProfileFormValues } from "@/features/identity/types/profileForm";
import { UserValidate } from "@/features/identity/utils/user.validate";
import { FormField } from "@/shared/components/ui";
import {
  maxLengthRule,
  requiredFieldRule,
  translatedValidationRule,
} from "@/shared/utils/validation";

interface ProfileDetailsFormProps {
  user: User | null;
  form: FormInstance<ProfileFormValues>;
  isEditing: boolean;
  isSaving: boolean;
  selectedAvatarFile: File | null;
  avatarPreviewUrl: string | null;
  onEdit: () => void;
  onCancel: () => void;
  onAvatarChange: (file: File | null) => void;
  onSubmit: (values: ProfileFormValues) => void | Promise<void>;
}

const getTodayDate = () => {
  const today = new Date();
  const month = String(today.getMonth() + 1).padStart(2, "0");
  const day = String(today.getDate()).padStart(2, "0");

  return `${today.getFullYear()}-${month}-${day}`;
};

const formatBirthDate = (date?: string | null) => {
  if (!date) return null;
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
  return match ? `${match[3]}/${match[2]}/${match[1]}` : date;
};

function ProfileValue({
  label,
  value,
}: {
  label: string;
  value?: string | null;
}) {
  return (
    <div className="min-w-0 border-b border-other-divider py-3">
      <p className="text-xs font-medium text-text-secondary">{label}</p>
      <p className="mt-1 break-words text-base font-medium text-text-primary">
        {value || "—"}
      </p>
    </div>
  );
}

export default function ProfileDetailsForm({
  user,
  form,
  isEditing,
  isSaving,
  selectedAvatarFile,
  avatarPreviewUrl,
  onEdit,
  onCancel,
  onAvatarChange,
  onSubmit,
}: ProfileDetailsFormProps) {
  const { t } = useTranslation();
  const [avatarSelectionError, setAvatarSelectionError] = useState<
    string | null
  >(null);

  const beforeAvatarUpload: UploadProps["beforeUpload"] = (file) => {
    const supportedTypes = ["image/jpeg", "image/png", "image/webp"];
    if (!supportedTypes.includes(file.type)) {
      setAvatarSelectionError(t("profile.avatar.invalidType"));
      onAvatarChange(null);
      return Upload.LIST_IGNORE;
    }

    if (file.size > 5 * 1024 * 1024) {
      setAvatarSelectionError(t("profile.avatar.tooLarge"));
      onAvatarChange(null);
      return Upload.LIST_IGNORE;
    }

    setAvatarSelectionError(null);
    onAvatarChange(file);
    return false;
  };

  return (
    <div className="w-full min-w-0 space-y-6 duration-500 animate-in fade-in">
      <div className="flex flex-col gap-3 border-b border-other-divider pb-5 sm:flex-row sm:items-center sm:justify-between">
        <h2 className="text-h6 font-bold text-text-primary">
          {t("profile.details.title")}
        </h2>
        <div className="flex flex-wrap justify-end gap-2">
          {isEditing ? (
            <>
              <Button
                variant="outline"
                color="standard"
                size="medium"
                type="button"
                disabled={isSaving}
                onClick={() => {
                  setAvatarSelectionError(null);
                  onCancel();
                }}
              >
                {t("common.cancel")}
              </Button>
              <Button
                variant="contained"
                color="primary"
                size="medium"
                type="submit"
                form="own-profile-form"
                disabled={isSaving}
              >
                {isSaving ? t("profile.saving") : t("profile.save")}
              </Button>
            </>
          ) : (
            <Button
              variant="outline"
              color="primary"
              size="medium"
              type="button"
              onClick={() => {
                setAvatarSelectionError(null);
                onEdit();
              }}
            >
              <Pencil size={16} />
              {t("profile.edit")}
            </Button>
          )}
        </div>
      </div>

      <Form
        id="own-profile-form"
        form={form}
        layout="vertical"
        onFinish={onSubmit}
        className="grid grid-cols-1 gap-x-5 gap-y-5 md:grid-cols-2"
      >
        {isEditing ? (
          <FormField
            className="!mb-0"
            name="fullName"
            label={t("profile.details.fullName")}
            rules={[
              requiredFieldRule(t("profile.validation.fullNameRequired"), {
                whitespace: true,
              }),
              maxLengthRule(255, t("profile.validation.fullNameMaxLength")),
            ]}
          >
            <Input autoComplete="name" disabled={isSaving} />
          </FormField>
        ) : (
          <ProfileValue
            label={t("profile.details.fullName")}
            value={user?.profile.fullName}
          />
        )}
        <ProfileValue
          label={t("profile.details.identityCode")}
          value={user?.code ?? ""}
        />
        <ProfileValue
          label={t("profile.details.contactEmail")}
          value={user?.email}
        />
        {isEditing ? (
          <FormField
            className="!mb-0"
            name="phone"
            label={t("profile.details.phone")}
            rules={[maxLengthRule(20, t("profile.validation.phoneMaxLength"))]}
          >
            <Input autoComplete="tel" disabled={isSaving} />
          </FormField>
        ) : (
          <ProfileValue
            label={t("profile.details.phone")}
            value={user?.profile.phone ?? ""}
          />
        )}
        {isEditing ? (
          <FormField
            className="!mb-0"
            name="dateOfBirth"
            label={t("profile.details.birthDate")}
            rules={[
              translatedValidationRule(
                (value: string | undefined) =>
                  UserValidate.getBirthDateError(value, getTodayDate()),
                t
              ),
            ]}
          >
            <Input type="date" max={getTodayDate()} disabled={isSaving} />
          </FormField>
        ) : (
          <ProfileValue
            label={t("profile.details.birthDate")}
            value={formatBirthDate(user?.profile.dateOfBirth)}
          />
        )}

        {isEditing ? (
          <FormField
            className="!mb-0"
            name="isFemale"
            label={t("profile.details.gender")}
            rules={[requiredFieldRule(t("profile.validation.genderRequired"))]}
          >
            <Radio.Group disabled={isSaving}>
              <Radio value={false}>{t("profile.details.genderMale")}</Radio>
              <Radio value={true}>{t("profile.details.genderFemale")}</Radio>
            </Radio.Group>
          </FormField>
        ) : (
          <ProfileValue
            label={t("profile.details.gender")}
            value={
              user?.profile.isFemale == null
                ? null
                : user.profile.isFemale
                  ? t("profile.details.genderFemale")
                  : t("profile.details.genderMale")
            }
          />
        )}

        {isEditing && (
          <div className="border-t border-other-divider pt-5 md:col-span-2">
            <label className="mb-2 block text-sm font-medium text-text-secondary">
              {t("profile.avatar.label")}
            </label>
            <div className="flex flex-wrap items-center gap-4 rounded-lg border border-other-outlined-border bg-background-paper p-3">
              <IdentityAvatar
                name={user?.profile.fullName || user?.username || "User"}
                avatarUrl={avatarPreviewUrl ?? user?.profile.avatarUrl}
                size="large"
                className="border border-other-outlined-border"
              />
              <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-2">
                  <Upload
                    accept=".jpg,.jpeg,.png,.webp"
                    beforeUpload={beforeAvatarUpload}
                    maxCount={1}
                    showUploadList={false}
                    disabled={isSaving}
                  >
                    <Button
                      variant="outline"
                      color="primary"
                      size="medium"
                      type="button"
                      disabled={isSaving}
                    >
                      <ImagePlus size={16} />
                      {t("profile.avatar.choose")}
                    </Button>
                  </Upload>
                  {selectedAvatarFile && (
                    <Button
                      variant="text"
                      color="standard"
                      size="medium"
                      type="button"
                      disabled={isSaving}
                      onClick={() => onAvatarChange(null)}
                    >
                      {t("profile.avatar.removeSelection")}
                    </Button>
                  )}
                </div>
                <p className="mb-0 mt-2 text-xs text-text-secondary">
                  {selectedAvatarFile?.name ?? t("profile.avatar.help")}
                </p>
                {avatarSelectionError && (
                  <p
                    className="mb-0 mt-1 text-xs text-alert-error-content"
                    role="alert"
                  >
                    {avatarSelectionError}
                  </p>
                )}
              </div>
            </div>
          </div>
        )}
      </Form>
    </div>
  );
}
