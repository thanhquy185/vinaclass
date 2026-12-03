import { fireEvent, render } from "@testing-library/react";
import { expect, it } from "vitest";
import { IdentityAvatar } from "./IdentityAvatar";

it("shows the initial for a broken image and accepts a replacement image", () => {
  const { container, rerender } = render(
    <IdentityAvatar name="Admin" avatarUrl="example.icon" />
  );
  const brokenImage = container.querySelector("img");
  expect(container.textContent).toContain("A");
  fireEvent.error(brokenImage!);
  expect(brokenImage?.style.display).toBe("none");

  rerender(<IdentityAvatar name="Admin" avatarUrl="https://example.com/avatar.png" />);
  const replacementImage = container.querySelector("img");
  expect(replacementImage).not.toBe(brokenImage);
  expect(replacementImage?.style.display).not.toBe("none");
});
