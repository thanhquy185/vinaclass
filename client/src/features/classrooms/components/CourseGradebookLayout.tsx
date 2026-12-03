import type { ReactNode } from "react";

interface CourseGradebookLayoutProps {
  title: string;
  description: string;
  listTitle: string;
  listDescription: string;
  listCount: string;
  headerAction?: ReactNode;
  afterHeader?: ReactNode;
  children: ReactNode;
}

export default function CourseGradebookLayout({
  title,
  description,
  listTitle,
  listDescription,
  listCount,
  headerAction,
  afterHeader,
  children,
}: CourseGradebookLayoutProps) {
  return (
    <section className="mt-8 w-full space-y-5 duration-300 animate-in fade-in">
      <header className="flex flex-col justify-between gap-3 border-b border-other-outlined-border pb-4 sm:flex-row sm:items-center">
        <div>
          <h2 className="text-h5 font-semibold text-text-primary">{title}</h2>
          <p className="text-caption mt-1 text-text-secondary">{description}</p>
        </div>
        {headerAction}
      </header>

      {afterHeader}

      <section className="w-full border-y border-other-divider">
        <div className="flex min-h-[60px] items-center justify-between gap-4 py-3">
          <div>
            <h3 className="text-xl font-normal text-text-primary">
              {listTitle}
            </h3>
            <p className="text-caption mt-0.5 text-text-secondary">
              {listDescription}
            </p>
          </div>
          <span className="shrink-0 text-body-2 text-text-secondary">
            {listCount}
          </span>
        </div>
        <div className="border-t border-other-divider">{children}</div>
      </section>
    </section>
  );
}
