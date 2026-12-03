// @vitest-environment jsdom
import { fireEvent, render, screen } from "@testing-library/react";
import { Form } from "antd";
import { beforeAll, expect, it, vi } from "vitest";
import ChangePasswordForm from "./ChangePasswordForm";

vi.mock("react-i18next", () => ({
  useTranslation: () => ({ t: (key: string) => key }),
}));

beforeAll(() => {
  Object.defineProperty(window, "matchMedia", {
    writable: true,
    value: vi.fn().mockImplementation((query: string) => ({
      matches: false,
      media: query,
      addListener: vi.fn(),
      removeListener: vi.fn(),
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
      dispatchEvent: vi.fn(),
    })),
  });
});

function ProfilePasswordHarness({ email }: { email: string }) {
  const [form] = Form.useForm();
  return (
    <ChangePasswordForm
      form={form}
      email={email}
      isChanging={false}
      onSubmit={vi.fn()}
      onCancel={vi.fn()}
    />
  );
}

it("opens email verification inside the profile card", () => {
  render(<ProfilePasswordHarness email="student@example.edu" />);

  fireEvent.click(
    screen.getByRole("button", { name: "profile.password.resetByEmail" })
  );

  expect(screen.getByText("profile.password.resetTitle")).toBeTruthy();
  expect(screen.getByText("student@example.edu")).toBeTruthy();
  expect(
    screen.getByRole("button", { name: "forgotPasswordPage.sendOtp" })
  ).toBeTruthy();
  expect(document.querySelector('a[href="/forgot-password"]')).toBeNull();
});
