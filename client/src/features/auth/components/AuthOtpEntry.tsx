import { Form, Input } from "antd";
import { MailCheck } from "lucide-react";
import { useTranslation } from "react-i18next";
import type { AuthOtpChallenge } from "@/features/auth/api/auth.service";

type Props = {
  challenge: AuthOtpChallenge;
  resendSeconds: number;
  expiresSeconds: number;
  isResending: boolean;
  isBusy?: boolean;
  onResend: () => void;
  id: string;
};

export default function AuthOtpEntry({
  challenge,
  resendSeconds,
  expiresSeconds,
  isResending,
  isBusy = false,
  onResend,
  id,
}: Props) {
  const { t } = useTranslation();
  const expired = expiresSeconds === 0;

  return (
    <div className="auth-otp-entry">
      <div className="auth-otp-entry__heading">
        <span className="auth-otp-entry__icon" aria-hidden="true">
          <MailCheck size={21} />
        </span>
        <div>
          <strong>{t("authOtp.checkEmail")}</strong>
          <span>{challenge.email}</span>
        </div>
      </div>
      <p className="auth-otp-entry__hint">{t("authOtp.enterCode")}</p>
      <Form.Item
        name="code"
        className="auth-otp-entry__field"
        rules={[
          { required: true, message: t("authOtp.codeRequired") },
          { pattern: /^\d{6}$/, message: t("authOtp.codeInvalid") },
        ]}
      >
        <Input.OTP
          id={id}
          length={6}
          size="large"
          type="text"
          inputMode="numeric"
          autoComplete="one-time-code"
          formatter={(value) => value.replace(/\D/g, "")}
          disabled={expired}
        />
      </Form.Item>
      <div className="auth-otp-entry__footer">
        <span role="status" className={expired ? "auth-otp-entry__expired" : ""}>
          {expired
            ? t("authOtp.expired")
            : t("authOtp.expiresIn", { seconds: expiresSeconds })}
        </span>
        <button
          type="button"
          className="auth-otp-entry__resend"
          onClick={onResend}
          disabled={isResending || isBusy || resendSeconds > 0}
        >
          {isResending
            ? t("authOtp.resending")
            : resendSeconds > 0
              ? t("authOtp.resendIn", { seconds: resendSeconds })
              : t("authOtp.resend")}
        </button>
      </div>
    </div>
  );
}
