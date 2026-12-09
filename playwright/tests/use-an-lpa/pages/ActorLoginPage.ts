import { Page, expect } from "@playwright/test";

/**
 * <ACTOR_URL>/home, signing in via the local mock One Login service.
 */
export default class ActorLoginPage {
  constructor(private page: Page) {}

  async goto() {
    await this.page.goto("/home");
  }

  async login(email: string) {
    await this.page.click('button[name="sign-in-one-login"]');

    await expect(this.page).toHaveURL(/\/authorize/);
    await this.page.fill('input[name="email"]', email);
    await this.page.getByRole("button", { name: "Continue" }).click();

    await expect(this.page.locator("nav#one-login-header__nav")).toBeVisible();
  }
}
