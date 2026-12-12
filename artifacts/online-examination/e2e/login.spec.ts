import { expect, test } from '@playwright/test';

const email = process.env.E2E_LOGIN_EMAIL ?? '';
const password = process.env.E2E_LOGIN_PASSWORD ?? '';

test('active admin can sign in through the local API', async ({ page }) => {
  test.skip(!email || !password, 'Set E2E_LOGIN_EMAIL and E2E_LOGIN_PASSWORD to run this test.');

  await page.goto('/login', { waitUntil: 'domcontentloaded' });
  await page.getByTestId('input-student-id').fill(email);
  await page.getByTestId('input-password').fill(password);
  await page.getByTestId('button-login').click();

  await expect(page).toHaveURL(/\/admin$/, { timeout: 15_000 });
});

for (const { role, home } of [
  { role: 'admin', home: '/admin' },
  { role: 'teacher', home: '/teacher' },
  { role: 'student', home: '/dashboard' },
  { role: 'encoder', home: '/access' },
  { role: 'promoter', home: '/access' },
]) {
  test(`${role} signs in through the role-based endpoint`, async ({ page }) => {
    const user = {
      id: 1,
      name: `E2E ${role}`,
      email: `${role}@example.test`,
      role_slug: role,
    };
    let loginRequest: { method: string; url: string } | undefined;

    await page.route('**/api/**', async (route) => {
      const request = route.request();
      const url = new URL(request.url());

      if (url.pathname.endsWith('/health')) {
        await route.fulfill({ json: { status: 'ok' } });
      } else if (url.pathname.endsWith('/v1/login')) {
        loginRequest = { method: request.method(), url: request.url() };
        await route.fulfill({
          json: {
            success: true,
            data: { token: 'e2e-token', token_type: 'Bearer', user },
          },
        });
      } else if (url.pathname.endsWith('/v1/profile')) {
        await route.fulfill({ json: { success: true, data: { user } } });
      } else {
        await route.fulfill({ json: { success: true, data: [] } });
      }
    });

    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.getByTestId('input-student-id').fill(user.email);
    await page.getByTestId('input-password').fill('test-password');
    await page.getByTestId('button-login').click();

    await expect(page).toHaveURL(new RegExp(`${home}$`), { timeout: 15_000 });
    expect(loginRequest).toBeDefined();
    if (!loginRequest) throw new Error('Role-based login request was not sent.');
    expect(loginRequest.method).toBe('POST');
    expect(new URL(loginRequest.url).pathname.endsWith('/v1/login')).toBe(true);

    if (home === '/access') {
      await expect(page.getByRole('heading', { name: 'Signed in' })).toBeVisible();
    }
  });
}
