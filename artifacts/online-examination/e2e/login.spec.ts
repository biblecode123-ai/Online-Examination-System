import { expect, test } from '@playwright/test';

const email = process.env.E2E_LOGIN_EMAIL ?? '';
const password = process.env.E2E_LOGIN_PASSWORD ?? '';

test('active admin can sign in through the local API', async ({ page }) => {
  test.skip(!email || !password, 'Set E2E_LOGIN_EMAIL and E2E_LOGIN_PASSWORD to run this test.');

  await page.goto('/login');
  await page.getByTestId('input-student-id').fill(email);
  await page.getByTestId('input-password').fill(password);
  await page.getByTestId('button-login').click();

  await expect(page).toHaveURL(/\/admin$/, { timeout: 15_000 });
});
