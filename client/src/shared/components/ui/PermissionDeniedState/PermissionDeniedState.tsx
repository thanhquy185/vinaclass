import { Button, Result } from "antd";
import type { ReactNode } from "react";
import { useTranslation } from "react-i18next";
import { useNavigate } from "react-router-dom";

export interface PermissionDeniedStateProps {
  message: ReactNode;
  className?: string;
}

export function PermissionDeniedState({
  message,
  className,
}: PermissionDeniedStateProps) {
  const { t } = useTranslation("common");
  const navigate = useNavigate();

  return (
    <div className="flex min-h-[calc(100dvh-8rem)] w-full items-center justify-center px-4">
      <Result
        className={className}
        status="403"
        title={t("authorization.accessDeniedTitle")}
        subTitle={message}
        extra={
          <Button type="primary" onClick={() => navigate("/")}>
            {t("errorScreen.goHome")}
          </Button>
        }
      />
    </div>
  );
}
