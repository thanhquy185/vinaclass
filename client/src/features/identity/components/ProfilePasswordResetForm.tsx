import { useState } from "react";
import { Form, Input } from "antd";
import { AlertCircle, CheckCircle2, MailCheck } from "lucide-react";
import { useTranslation } from "react-i18next";
import {
  authService,
  type AuthOtpChallenge,
} from "@/features/auth/api/auth.service";
import { useOtpCountdown } from "@/features/auth/hooks/useOtpCountdown";
import { userService } from "@/features/identity/api/user.service";
import { Button } from "@/shared/components/ui";
import { getApiErrorMessage } from "@/shared/utils/apiError";

type ResetValues = {
  code: string;
  newPassword: string;
  newPasswordConfirmation: string;
};

type Step = "email" | "otp" | "password" | "done";

interface ProfilePasswordResetFormProps {
  email: string;
  onBack: () => void;
}

export default function ProfilePasswordResetForm({
  email,
  onBack,
}: ProfilePasswordResetFormProps) {
  const { t } = useTranslation();
  const [form] = Form.useForm<ResetValues>();
  const [step, setStep] = useState<Step>("email");
  const [challenge, setChallenge] = useState<AuthOtpChallenge | null>(null);
  const [verificationToken, setVerificationToken] = useState<string | null>(
    null
  );
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [isResending, setIsResending] = useState(false);
  const { expires: expiresSeconds, resend: resendSeconds } =
    useOtpCountdown(challenge);
  const validEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);

  const handleSubmit = async (values: ResetValues) => {
    setError(null);
    setIsSubmitting(true);
    try {
      if (step === "email") {
        if (!validEmail) return;
        setChallenge(await authService.requestPasswordResetOtp(email));
        setStep("otp");
      } else if (step === "otp") {
        if (!challenge || expiresSeconds === 0) {
          setError(t("authOtp.expired"));
          return;
        }
        setVerificationToken(
          await authService.verifyOtp(challenge.publicId, values.code)
        );
        setStep("password");
      } else if (step === "password") {
        if (!challenge || !verificationToken) return;
        if (expiresSeconds === 0) {
          setVerificationToken(null);
          form.setFieldValue("code", "");
          setStep("otp");
          setError(t("authOtp.expired"));
          return;
        }
        await userService.resetOwnPasswordWithOtp(
          challenge.publicId,
          verificationToken,
          values.newPassword,
          values.newPasswordConfirmation
        );
        form.resetFields();
        setStep("done");
      }
    } catch (caught: unknown) {
      setError(getApiErrorMessage(caught) ?? t("forgotPasswordPage.error"));
    } finally {
      setIsSubmitting(false);
    }
  };

  const resendCode = async () => {
    if (!challenge || resendSeconds > 0) return;
    setError(null);
    setIsResending(true);
    try {
      setChallenge(await authService.resendOtp(challenge.publicId));
      setVerificationToken(null);
      form.setFieldValue("code", "");
    } catch (caught: unknown) {
      setError(
        getApiErrorMessage(caught) ?? t("forgotPasswordPage.resendError")
      );
    } finally {
      setIsResending(false);
    }
  };

  return (
    <section className="w-full space-y-6">
      <div className="space-y-2 border-b border-other-divider pb-5">
        <button
          type="button"
          onClick={onBack}
          className="text-sm font-medium text-primary-main hover:underline"
        >
          {t("profile.password.backToChange")}
        </button>
        <h2 className="text-h6 font-bold text-text-primary">
          {t("profile.password.resetTitle")}
        </h2>
        <p className="text-sm text-text-secondary">
          {t("profile.password.resetDescription")}
        </p>
      </div>

      {step === "email" && !validEmail ? (
        <div className="flex gap-3 rounded-lg border border-other-outlined-border bg-background-body p-4">
          <AlertCircle
            size={20}
            className="mt-0.5 shrink-0 text-primary-main"
          />
          <div className="min-w-0 text-sm">
            <p className="font-medium text-text-primary">
              {t("profile.password.accountEmail")}: {email || "—"}
            </p>
            <p role="alert" className="mt-1 text-text-secondary">
              {t("profile.password.invalidAccountEmail")}
            </p>
          </div>
        </div>
      ) : step === "done" ? (
        <div
          role="status"
          className="flex items-start gap-3 rounded-xl border border-success-background bg-success-background p-5 text-alert-success-content"
        >
          <CheckCircle2 size={22} className="mt-0.5 shrink-0" />
          <div>
            <p className="font-semibold">
              {t("profile.password.resetSuccess")}
            </p>
            <p className="mt-1 text-sm">{t("profile.password.sessionKept")}</p>
          </div>
        </div>
      ) : (
        <>
          <ol
            aria-label={t("authOtp.progressLabel")}
            className="flex flex-wrap gap-2 text-xs font-medium"
          >
            {(["email", "otp", "password"] as const).map((item, index) => (
              <li
                key={item}
                className={`rounded-full px-3 py-1.5 ${step === item ? "bg-primary-main text-white" : "bg-action-hover text-text-secondary"}`}
              >
                {index + 1}. {t(`forgotPasswordPage.step${index + 1}`)}
              </li>
            ))}
          </ol>

          <Form<ResetValues>
            form={form}
            layout="vertical"
            onFinish={handleSubmit}
            className="grid gap-4"
          >
            {step === "email" && (
              <div className="rounded-lg border border-other-outlined-border bg-background-body p-4">
                <p className="text-sm text-text-secondary">
                  {t("profile.password.accountEmail")}
                </p>
                <p className="mt-1 break-all font-semibold text-text-primary">
                  {email || "—"}
                </p>
              </div>
            )}

            {step === "otp" && challenge && (
              <div className="space-y-4 rounded-xl border border-other-outlined-border p-5">
                <div className="flex items-center gap-3 text-text-primary">
                  <MailCheck size={20} className="text-primary-main" />
                  <span className="font-medium">
                    {t("authOtp.checkEmail")} · {challenge.email}
                  </span>
                </div>
                <p className="text-sm text-text-secondary">
                  {t("authOtp.enterCode")}
                </p>
                <Form.Item
                  className="!mb-0"
                  name="code"
                  rules={[
                    { required: true, message: t("authOtp.codeRequired") },
                    { pattern: /^\d{6}$/, message: t("authOtp.codeInvalid") },
                  ]}
                >
                  <Input.OTP
                    length={6}
                    size="large"
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    disabled={expiresSeconds === 0}
                  />
                </Form.Item>
                <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                  <span
                    role="status"
                    className={
                      expiresSeconds === 0
                        ? "text-alert-error-content"
                        : "text-text-secondary"
                    }
                  >
                    {expiresSeconds === 0
                      ? t("authOtp.expired")
                      : t("authOtp.expiresIn", { seconds: expiresSeconds })}
                  </span>
                  <button
                    type="button"
                    onClick={() => void resendCode()}
                    disabled={isResending || resendSeconds > 0}
                    className="font-medium text-primary-main disabled:text-text-disabled"
                  >
                    {isResending
                      ? t("authOtp.resending")
                      : resendSeconds > 0
                        ? t("authOtp.resendIn", { seconds: resendSeconds })
                        : t("authOtp.resend")}
                  </button>
                </div>
              </div>
            )}

            {step === "password" && (
              <div className="grid gap-4">
                <Form.Item
                  className="!mb-0"
                  name="newPassword"
                  label={t("forgotPasswordPage.newPassword")}
                  rules={[
                    {
                      required: true,
                      message: t("forgotPasswordPage.passwordRequired"),
                    },
                    { min: 8, message: t("forgotPasswordPage.passwordLength") },
                    {
                      pattern: /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).+$/,
                      message: t("forgotPasswordPage.passwordComplexity"),
                    },
                  ]}
                >
                  <Input.Password size="large" autoComplete="new-password" />
                </Form.Item>
                <Form.Item
                  className="!mb-0"
                  name="newPasswordConfirmation"
                  label={t("forgotPasswordPage.confirmPassword")}
                  dependencies={["newPassword"]}
                  rules={[
                    {
                      required: true,
                      message: t("forgotPasswordPage.confirmRequired"),
                    },
                    ({ getFieldValue }) => ({
                      validator(_, value: string | undefined) {
                        return !value || getFieldValue("newPassword") === value
                          ? Promise.resolve()
                          : Promise.reject(
                              new Error(
                                t("forgotPasswordPage.passwordMismatch")
                              )
                            );
                      },
                    }),
                  ]}
                >
                  <Input.Password size="large" autoComplete="new-password" />
                </Form.Item>
              </div>
            )}

            {error && (
              <p
                role="alert"
                className="bg-custom-background-error-background rounded-lg p-3 text-sm text-alert-error-content"
              >
                {error}
              </p>
            )}
            <div className="flex justify-end pt-2">
              <Button
                variant="contained"
                color="primary"
                type="submit"
                disabled={
                  isSubmitting ||
                  isResending ||
                  (step === "email" && !validEmail) ||
                  (step === "otp" && expiresSeconds === 0)
                }
              >
                {isSubmitting
                  ? t("forgotPasswordPage.submitting")
                  : step === "email"
                    ? t("forgotPasswordPage.sendOtp")
                    : step === "otp"
                      ? t("forgotPasswordPage.verifyOtp")
                      : t("forgotPasswordPage.resetPassword")}
              </Button>
            </div>
          </Form>
        </>
      )}
    </section>
  );
}
