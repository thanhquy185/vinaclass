import { useEffect, useState } from "react";
import type { AuthOtpChallenge } from "@/features/auth/api/auth.service";

const secondsUntil = (timestamp?: string) =>
  timestamp
    ? Math.max(0, Math.ceil((Date.parse(timestamp) - Date.now()) / 1000))
    : 0;

export function useOtpCountdown(challenge: AuthOtpChallenge | null) {
  const [remaining, setRemaining] = useState(() => ({
    expires: secondsUntil(challenge?.expiresAt),
    resend: secondsUntil(challenge?.resendAvailableAt),
  }));

  useEffect(() => {
    const update = () =>
      setRemaining({
        expires: secondsUntil(challenge?.expiresAt),
        resend: secondsUntil(challenge?.resendAvailableAt),
      });

    update();
    if (!challenge) return;
    const timer = window.setInterval(update, 1000);
    return () => window.clearInterval(timer);
  }, [challenge]);

  return remaining;
}
