import { Form, Input } from "antd";
import type { FormInstance } from "antd";
import { useState } from "react";
import { useTranslation } from "react-i18next";
import { Button } from "@/shared/components/ui";
import ProfilePasswordResetForm from "@/features/identity/components/ProfilePasswordResetForm";
import type { ChangePassForm } from "@/shared/types";
import { UserValidate } from "@/features/identity/utils/user.validate";
import { FormField } from "@/shared/components/ui";
import {
  requiredFieldRule,
  translatedValidationRule,
} from "@/shared/utils/validation";

interface ChangePasswordFormProps {
  form: FormInstance<ChangePassForm>;
  isChanging: boolean;
  onSubmit: (values: ChangePassForm) => void | Promise<void>;
  onCancel: () => void;
  email: string;
}

export default function ChangePasswordForm({
  form,
  isChanging,
  onSubmit,
  onCancel,
  email,
}: ChangePasswordFormProps) {
  const { t } = useTranslation();
  const [resetByEmail, setResetByEmail] = useState(false);

  if (resetByEmail) {
    return (
      <ProfilePasswordResetForm
        email={email}
        onBack={() => setResetByEmail(false)}
      />
    );
  }

  return (
    <div className="w-full min-w-0 space-y-6 duration-500 animate-in slide-in-from-right-4">
      <div className="border-b border-other-divider pb-5">
        <h2 className="text-h6 font-bold text-text-primary">
          {t("profile.password.title")}
        </h2>
        <p className="text-helper-text mt-1 text-text-secondary">
          {t("profile.password.subtitle")}
        </p>
      </div>
      <Form
        form={form}
        layout="vertical"
        initialValues={{
          currentPassword: "",
          newPassword: "",
          newPasswordConfirmation: "",
        }}
        onFinish={onSubmit}
        className="grid gap-4"
      >
        <FormField
          className="!mb-0"
          name="currentPassword"
          label={t("profile.password.current")}
          rules={[
            requiredFieldRule(t("profile.validation.currentPasswordRequired"), {
              whitespace: true,
            }),
          ]}
        >
          <Input.Password
            placeholder="••••••••"
            autoComplete="current-password"
            disabled={isChanging}
            size="large"
          />
        </FormField>
        <FormField
          className="!mb-0"
          name="newPassword"
          label={t("profile.password.new")}
          dependencies={["currentPassword"]}
          rules={[
            translatedValidationRule(
              (value: string | undefined) =>
                UserValidate.getNewPasswordError(
                  value,
                  form.getFieldValue("currentPassword")
                ),
              t
            ),
          ]}
        >
          <Input.Password
            placeholder={t("profile.password.newPlaceholder")}
            autoComplete="new-password"
            disabled={isChanging}
            size="large"
          />
        </FormField>
        <FormField
          className="!mb-0"
          name="newPasswordConfirmation"
          label={t("profile.password.confirm")}
          dependencies={["newPassword"]}
          rules={[
            translatedValidationRule(
              (value: string | undefined) =>
                UserValidate.getPasswordConfirmationError(
                  value,
                  form.getFieldValue("newPassword")
                ),
              t
            ),
          ]}
        >
          <Input.Password
            placeholder={t("profile.password.confirmPlaceholder")}
            autoComplete="new-password"
            disabled={isChanging}
            size="large"
          />
        </FormField>
        <div className="flex flex-wrap justify-end gap-3 pt-2">
          <Button
            variant="outline"
            color="standard"
            size="medium"
            type="button"
            disabled={isChanging}
            onClick={onCancel}
          >
            {t("profile.password.cancel")}
          </Button>
          <Button
            variant="contained"
            color="primary"
            size="medium"
            type="submit"
            disabled={isChanging}
          >
            {isChanging
              ? t("profile.password.updating")
              : t("profile.password.update")}
          </Button>
        </div>
      </Form>
      <div className="border-t border-other-divider pt-5 text-sm">
        <p className="text-text-secondary">
          {t("profile.password.forgotHint")}
        </p>
        <button
          type="button"
          onClick={() => setResetByEmail(true)}
          className="mt-2 font-medium text-primary-main hover:underline"
        >
          {t("profile.password.resetByEmail")}
        </button>
      </div>
    </div>
  );
}
