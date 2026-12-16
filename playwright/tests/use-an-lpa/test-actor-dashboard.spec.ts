import { test, expect } from "@playwright/test";
import ActorLoginPage from "./pages/ActorLoginPage";

// Seeded by service-api/seeding/dynamodb.py
const testUserEmail = "opg-use-an-lpa+test-user@digital.justice.gov.uk";

test("actor can sign in and see the dashboard", async ({ page }) => {
  const login = new ActorLoginPage(page);

  await login.goto();
  await login.login(testUserEmail);

  await page.goto("/lpa/dashboard");

  await expect(page).toHaveURL(/\/lpa\/dashboard$/);
  await expect(
    page.getByRole("heading", {
      level: 1,
      name: "Your lasting powers of attorney",
    }),
  ).toBeVisible();
});
