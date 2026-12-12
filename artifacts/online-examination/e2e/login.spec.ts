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

test('staff login fallback opens the admin area', async ({ page }) => {
  const user = {
    id: 1,
    name: 'E2E Admin',
    email: 'admin@example.test',
    role_slug: 'admin',
  };
  let staffLoginRequest: { method: string; url: string } | undefined;

  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());

    if (url.pathname.endsWith('/health')) {
      await route.fulfill({ json: { status: 'ok' } });
    } else if (url.pathname.endsWith('/v1/login')) {
      await route.fulfill({
        status: 403,
        json: { success: false, message: 'Only student accounts can use this login.' },
      });
    } else if (url.pathname.endsWith('/v1/staff-login')) {
      staffLoginRequest = { method: request.method(), url: request.url() };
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

  await expect(page).toHaveURL(/\/admin$/, { timeout: 15_000 });
  expect(staffLoginRequest).toBeDefined();
  if (!staffLoginRequest) throw new Error('Staff login request was not sent.');
  expect(staffLoginRequest.method).toBe('POST');
  expect(new URL(staffLoginRequest.url).pathname.endsWith('/v1/staff-login')).toBe(true);
});

test('staff login explains when the backend has no staff sign-in route', async ({ page }) => {
  await page.route('**/api/**', async (route) => {
    const url = new URL(route.request().url());
    if (url.pathname.endsWith('/health')) {
      await route.fulfill({ json: { status: 'ok' } });
    } else if (url.pathname.endsWith('/v1/login')) {
      await route.fulfill({
        status: 403,
        json: { success: false, message: 'Only student accounts can use this login.' },
      });
    } else if (url.pathname.endsWith('/v1/staff-login')) {
      await route.fulfill({
        status: 405,
        json: { success: false, message: 'HTTP method not allowed for this endpoint' },
      });
    } else {
      await route.fulfill({ json: { success: true, data: [] } });
    }
  });

  await page.goto('/login', { waitUntil: 'domcontentloaded' });
  await page.getByTestId('input-student-id').fill('teacher@example.test');
  await page.getByTestId('input-password').fill('test-password');
  await page.getByTestId('button-login').click();

  await expect(page.getByTestId('login-error')).toHaveText(
    'Staff sign-in is not enabled on the examination server. Please contact your administrator.',
  );
});
