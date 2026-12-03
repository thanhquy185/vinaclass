import { useState } from "react";
import { Form, Input } from "antd";
import { AtSign, IdCard, LockKeyhole, UserRound } from "lucide-react";
import { Link, useNavigate } from "react-router-dom";
import { useTranslation } from "react-i18next";
import Icon from "@/shared/components/ui/Icon/Icon";
import AuthOtpEntry from "@/features/auth/components/AuthOtpEntry";
import { useOtpCountdown } from "@/features/auth/hooks/useOtpCountdown";
import {
  authService,
  type AuthOtpChallenge,
  type RegisterStudentInput,
} from "@/features/auth/api/auth.service";
import { useGoogleAuth } from "@/features/auth/hooks/useGoogleAuth";
import { useRegister } from "@/features/auth/hooks/useRegister";
import { getApiErrorMessage } from "@/shared/utils/apiError";
import { getAuthenticatedUserRoleCode } from "@/shared/utils/role";

export default function RegisterForm() {
  const navigate = useNavigate();
  const { t } = useTranslation();
  const { registerStudent, isRegistering } = useRegister();
  const {
    registerWithGoogle,
    isLoading: isGoogleLoading,
    error: googleError,
  } = useGoogleAuth();
  const [form] = Form.useForm<RegisterStudentInput & { code?: string }>();
  const [step, setStep] = useState<"details" | "otp" | "password">("details");
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [challenge, setChallenge] = useState<AuthOtpChallenge | null>(null);
  const [challengeEmail, setChallengeEmail] = useState<string | null>(null);
  const [otpVerificationToken, setOtpVerificationToken] = useState<string | null>(null);
  const [isRequestingOtp, setIsRequestingOtp] = useState(false);
  const [isVerifyingOtp, setIsVerifyingOtp] = useState(false);
  const [isResendingOtp, setIsResendingOtp] = useState(false);
  const { resend: resendSeconds, expires: expiresSeconds } = useOtpCountdown(challenge);

  const handleSubmit = async (values: RegisterStudentInput & { code?: string }) => {
    setErrorMessage(null);

    try {
      if (step === "details") {
        setIsRequestingOtp(true);
        const requested = await authService.requestRegistrationOtp(
          values.email.trim().toLowerCase()
        );
        setChallenge(requested);
        setChallengeEmail(values.email.trim().toLowerCase());
        setOtpVerificationToken(null);
        form.setFieldValue("code", "");
        setStep("otp");
        return;
      }

      if (step === "otp") {
        if (!challenge || expiresSeconds === 0) {
          setErrorMessage(t("authOtp.expired"));
          return;
        }
        setIsVerifyingOtp(true);
        const token = await authService.verifyOtp(challenge.publicId, values.code ?? "");
        setOtpVerificationToken(token);
        setStep("password");
        return;
      }

      if (!challenge || !otpVerificationToken) {
        setErrorMessage(t("register.otp.verifyBeforeRegister"));
        return;
      }
      if (expiresSeconds === 0) {
        setOtpVerificationToken(null);
        setStep("otp");
        form.setFieldValue("code", "");
        setErrorMessage(t("authOtp.expired"));
        return;
      }
      const response = await registerStudent({
        ...form.getFieldsValue(true),
        otpPublicId: challenge.publicId,
        otpVerificationToken,
      });
      const roleCode = getAuthenticatedUserRoleCode(response.me, response.role);

      navigate(roleCode === "STUDENT" ? "/courses" : "/dashboard");
    } catch (error: unknown) {
      setErrorMessage(getApiErrorMessage(error) ?? t("register.error"));
    } finally {
      setIsRequestingOtp(false);
      setIsVerifyingOtp(false);
    }
  };

  const resendEmailOtp = async () => {
    if (!challenge || resendSeconds > 0) return;
    try {
      setErrorMessage(null);
      setIsResendingOtp(true);
      setChallenge(await authService.resendOtp(challenge.publicId));
      setOtpVerificationToken(null);
      form.setFieldValue("code", "");
    } catch (error: unknown) {
      setErrorMessage(getApiErrorMessage(error) ?? t("register.otp.resendError"));
    } finally {
      setIsResendingOtp(false);
    }
  };

  const handleValuesChange = (changedValues: Partial<RegisterStudentInput>) => {
    setErrorMessage(null);
    if (
      typeof changedValues.email === "string" &&
      challengeEmail &&
      changedValues.email.trim().toLowerCase() !== challengeEmail
    ) {
      setChallenge(null);
      setChallengeEmail(null);
      setOtpVerificationToken(null);
      form.setFieldValue("code", "");
    }
  };

  return (
    <div className="auth-form auth-form--register auth-form--stable-errors">
      <div className="auth-form__heading">
        <p className="auth-form__eyebrow">VINACLASS</p>
        <h2>{t("register.title")}</h2>
        <p>
          {step === "details"
            ? t("register.subtitle")
            : step === "otp"
              ? t("register.otp.stepDescription")
              : t("register.otp.passwordDescription")}
        </p>
      </div>

      <div className="auth-step-indicator" aria-label={t("authOtp.progressLabel")}>
        {["details", "otp", "password"].map((item, index) => (
          <span key={item} className={step === item ? "is-active" : ""}>
            {index + 1}. {t(`register.otp.step${index + 1}`)}
          </span>
        ))}
      </div>

      {step === "details" && <div className="auth-register-note">
        <UserRound size={17} aria-hidden="true" />
        <span>{t("register.studentAccountNote")}</span>
      </div>}

      <Form<RegisterStudentInput & { code?: string }>
        form={form}
        layout="vertical"
        requiredMark={false}
        onFinish={handleSubmit}
        onValuesChange={handleValuesChange}
        autoComplete="on"
      >
        {step === "details" && <div className="auth-register-fields">
          <Form.Item
            label={t("register.fullName")}
            name="fullName"
            className="auth-field"
            extra={<span aria-hidden="true" />}
            rules={[
              {
                required: true,
                whitespace: true,
                message: t("register.validation.fullNameRequired"),
              },
              {
                max: 254,
                message: t("register.validation.fullNameMax"),
              },
            ]}
          >
            <Input
              id="auth-register-full-name"
              size="large"
              prefix={<UserRound size={17} aria-hidden="true" />}
              placeholder={t("register.fullNamePlaceholder")}
              autoComplete="name"
              maxLength={254}
            />
          </Form.Item>

          <Form.Item
            label={t("register.studentCode")}
            name="studentCode"
            className="auth-field"
            extra={<span aria-hidden="true" />}
            rules={[
              {
                required: true,
                whitespace: true,
                message: t("register.validation.studentCodeRequired"),
              },
              {
                min: 4,
                max: 50,
                message: t("register.validation.studentCodeLength"),
              },
              {
                pattern: /^[A-Za-z0-9._-]+$/,
                message: t("register.validation.studentCodeFormat"),
              },
            ]}
          >
            <Input
              id="auth-register-student-code"
              size="large"
              prefix={<IdCard size={17} aria-hidden="true" />}
              placeholder={t("register.studentCodePlaceholder")}
              autoComplete="username"
              autoCapitalize="none"
              spellCheck={false}
              maxLength={50}
            />
          </Form.Item>

          <Form.Item
            label={t("register.email")}
            name="email"
            className="auth-field auth-field--full"
            extra={<span aria-hidden="true" />}
            rules={[
              {
                required: true,
                whitespace: true,
                message: t("register.validation.emailRequired"),
              },
              {
                type: "email",
                message: t("register.validation.emailInvalid"),
              },
              {
                max: 254,
                message: t("register.validation.emailMax"),
              },
            ]}
          >
            <Input
              id="auth-register-email"
              size="large"
              prefix={<AtSign size={17} aria-hidden="true" />}
              placeholder={t("register.emailPlaceholder")}
              autoComplete="email"
              autoCapitalize="none"
              spellCheck={false}
              maxLength={254}
            />
          </Form.Item>

        </div>}

        {step === "otp" && challenge && (
          <AuthOtpEntry
            challenge={challenge}
            resendSeconds={resendSeconds}
            expiresSeconds={expiresSeconds}
            isResending={isResendingOtp}
            isBusy={isVerifyingOtp || isRequestingOtp || isRegistering}
            onResend={() => void resendEmailOtp()}
            id="auth-register-otp"
          />
        )}

        {step === "password" && <>
          <div className="auth-verified-email" role="status">
            {t("register.otp.verified")} <strong>{challenge?.email}</strong>
          </div>
          <div className="auth-register-fields">
          <Form.Item
            label={t("register.password")}
            name="password"
            className="auth-field"
            extra={<span aria-hidden="true" />}
            rules={[
              {
                required: true,
                message: t("register.validation.passwordRequired"),
              },
              {
                min: 8,
                message: t("register.validation.passwordLength"),
              },
              {
                pattern: /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).+$/,
                message: t("register.validation.passwordComplexity"),
              },
            ]}
          >
            <Input.Password
              id="auth-register-password"
              size="large"
              prefix={<LockKeyhole size={16} aria-hidden="true" />}
              placeholder={t("register.passwordPlaceholder")}
              autoComplete="new-password"
            />
          </Form.Item>

          <Form.Item
            label={t("register.passwordConfirmation")}
            name="passwordConfirmation"
            className="auth-field"
            dependencies={["password"]}
            extra={<span aria-hidden="true" />}
            rules={[
              {
                required: true,
                message: t("register.validation.passwordConfirmationRequired"),
              },
              {
                validator: (_, value: string | undefined) =>
                  !value || form.getFieldValue("password") === value
                    ? Promise.resolve()
                    : Promise.reject(
                        new Error(t("register.validation.passwordsDoNotMatch"))
                      ),
              },
            ]}
          >
            <Input.Password
              id="auth-register-password-confirmation"
              size="large"
              prefix={<LockKeyhole size={16} aria-hidden="true" />}
              placeholder={t("register.passwordConfirmationPlaceholder")}
              autoComplete="new-password"
            />
          </Form.Item>
          </div>
        </>}

        {(errorMessage || googleError) && (
          <div className="auth-form__error" role="alert">
            {errorMessage ?? googleError}
          </div>
        )}

        <button
          type="submit"
          className="auth-submit"
          disabled={
            isRegistering ||
            isGoogleLoading ||
            isRequestingOtp || isVerifyingOtp || isResendingOtp ||
            (step === "otp" && expiresSeconds === 0)
          }
        >
          {isRequestingOtp
            ? t("register.otp.sending")
            : isVerifyingOtp
              ? t("register.otp.verifying")
            : isRegistering
              ? t("register.submitting")
              : step === "details"
                ? t("register.otp.send")
                : step === "otp"
                  ? t("register.otp.verify")
                  : t("register.submit")}
        </button>
        {step !== "details" && (
          <button
            type="button"
            className="auth-step-back"
            disabled={isRequestingOtp || isVerifyingOtp || isResendingOtp || isRegistering}
            onClick={() => {
              setStep("details");
              setChallenge(null);
              setChallengeEmail(null);
              setOtpVerificationToken(null);
              setErrorMessage(null);
              form.setFieldsValue({ code: "", password: "", passwordConfirmation: "" });
            }}
          >
            {t("register.otp.backToDetails")}
          </button>
        )}
      </Form>

      {step === "details" && <><div className="auth-divider auth-divider--compact">
        {t("register.or")}
      </div>

      <button
        type="button"
        className="auth-google"
        onClick={registerWithGoogle}
        disabled={isRegistering || isGoogleLoading}
      >
        <Icon name="googleIcon" />
        {t("register.googleSignup")}
      </button></>}

      <p className="auth-form__switch">
        {t("register.hasAccount")}{" "}
        <Link to="/login">{t("register.loginNow")}</Link>
      </p>
    </div>
  );
}
