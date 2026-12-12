# Instructions

- Following Playwright test failed.
- Explain why, be concise, respect Playwright best practices.
- Provide a snippet of code with the fix, if possible.

# Test info

- Name: login.spec.ts >> promoter signs in through the role-based endpoint
- Location: e2e\login.spec.ts:24:3

# Error details

```
Test timeout of 30000ms exceeded.
```

```
Error: locator.click: Test timeout of 30000ms exceeded.
Call log:
  - waiting for getByTestId('button-login')
    - locator resolved to <button type="submit" data-testid="button-login" class="button button-primary button-block">Sign in</button>
  - attempting click action
    - waiting for element to be visible, enabled and stable
    - element is visible, enabled and stable
    - scrolling into view if needed
    - done scrolling

```

# Page snapshot

```yaml
- generic [ref=e3]:
  - generic [ref=e4]:
    - generic [ref=e10]:
      - strong [ref=e11]: OFIJAN
      - generic [ref=e12]: Online examination system
    - generic [ref=e13]:
      - heading "Your exam starts here." [level=1] [ref=e14]: Your examstarts here.
      - paragraph [ref=e15]: Sign in to open your assigned exams, work under the official timer, and view results when they are released.
      - generic [ref=e16]: Every sign-in is verified by the OFIJAN examination server.
    - img [aria-hidden]:
      - generic: "01"
  - generic [ref=e22]:
    - heading "Sign in to continue" [level=2] [ref=e23]
    - paragraph [ref=e24]: Use the email address registered with your institution.
    - generic [ref=e25]: Email address
    - textbox "Email address" [ref=e26]: promoter@example.test
    - generic [ref=e27]: Password
    - generic [ref=e28]:
      - textbox "Password" [active] [ref=e29]: test-password
      - button "Show password" [ref=e30] [cursor=pointer]
    - button "Sign in" [ref=e34] [cursor=pointer]
    - generic [ref=e35]: Sign-ins are rate-limited to protect your account.
  - contentinfo [ref=e36]:
    - generic [ref=e37]: OFIJAN · Online Examination System
    - generic [ref=e38]: © 2026 OFIJAN. All rights reserved.
    - generic [ref=e39]: Powered by OFIJAN Examination Server · Secure exam portal
```

# Test source

```ts
  1  | import { expect, test } from '@playwright/test';
  2  | 
  3  | const email = process.env.E2E_LOGIN_EMAIL ?? '';
  4  | const password = process.env.E2E_LOGIN_PASSWORD ?? '';
  5  | 
  6  | test('active admin can sign in through the local API', async ({ page }) => {
  7  |   test.skip(!email || !password, 'Set E2E_LOGIN_EMAIL and E2E_LOGIN_PASSWORD to run this test.');
  8  | 
  9  |   await page.goto('/login', { waitUntil: 'domcontentloaded' });
  10 |   await page.getByTestId('input-student-id').fill(email);
  11 |   await page.getByTestId('input-password').fill(password);
  12 |   await page.getByTestId('button-login').click();
  13 | 
  14 |   await expect(page).toHaveURL(/\/admin$/, { timeout: 15_000 });
  15 | });
  16 | 
  17 | for (const { role, home } of [
  18 |   { role: 'admin', home: '/admin' },
  19 |   { role: 'teacher', home: '/teacher' },
  20 |   { role: 'student', home: '/dashboard' },
  21 |   { role: 'encoder', home: '/access' },
  22 |   { role: 'promoter', home: '/access' },
  23 | ]) {
  24 |   test(`${role} signs in through the role-based endpoint`, async ({ page }) => {
  25 |     const user = {
  26 |       id: 1,
  27 |       name: `E2E ${role}`,
  28 |       email: `${role}@example.test`,
  29 |       role_slug: role,
  30 |     };
  31 |     let loginRequest: { method: string; url: string } | undefined;
  32 | 
  33 |     await page.route('**/api/**', async (route) => {
  34 |       const request = route.request();
  35 |       const url = new URL(request.url());
  36 | 
  37 |       if (url.pathname.endsWith('/health')) {
  38 |         await route.fulfill({ json: { status: 'ok' } });
  39 |       } else if (url.pathname.endsWith('/v1/login')) {
  40 |         loginRequest = { method: request.method(), url: request.url() };
  41 |         await route.fulfill({
  42 |           json: {
  43 |             success: true,
  44 |             data: { token: 'e2e-token', token_type: 'Bearer', user },
  45 |           },
  46 |         });
  47 |       } else if (url.pathname.endsWith('/v1/profile')) {
  48 |         await route.fulfill({ json: { success: true, data: { user } } });
  49 |       } else {
  50 |         await route.fulfill({ json: { success: true, data: [] } });
  51 |       }
  52 |     });
  53 | 
  54 |     await page.goto('/login', { waitUntil: 'domcontentloaded' });
  55 |     await page.getByTestId('input-student-id').fill(user.email);
  56 |     await page.getByTestId('input-password').fill('test-password');
> 57 |     await page.getByTestId('button-login').click();
     |                                            ^ Error: locator.click: Test timeout of 30000ms exceeded.
  58 | 
  59 |     await expect(page).toHaveURL(new RegExp(`${home}$`), { timeout: 15_000 });
  60 |     expect(loginRequest).toBeDefined();
  61 |     if (!loginRequest) throw new Error('Role-based login request was not sent.');
  62 |     expect(loginRequest.method).toBe('POST');
  63 |     expect(new URL(loginRequest.url).pathname.endsWith('/v1/login')).toBe(true);
  64 | 
  65 |     if (home === '/access') {
  66 |       await expect(page.getByRole('heading', { name: 'Signed in' })).toBeVisible();
  67 |     }
  68 |   });
  69 | }
  70 | 
```