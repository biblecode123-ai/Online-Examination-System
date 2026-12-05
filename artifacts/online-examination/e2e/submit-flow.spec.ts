import { expect, test } from '@playwright/test';

const STUDENT_EMAIL = process.env.E2E_STUDENT_EMAIL || 'student.e2e@ofijan.test';
const STUDENT_PASSWORD = process.env.E2E_STUDENT_PASSWORD || 'Ofijan@Test2026';

test.describe('exam answer sync and submission', () => {
  test('student can answer a question and submit the attempt', async ({ page }) => {
    // 1. Sign in as a student.
    await page.goto('/login');
    await page.getByTestId('input-student-id').fill(STUDENT_EMAIL);
    await page.getByTestId('input-password').fill(STUDENT_PASSWORD);
    await page.getByTestId('button-login').click();

    // Land on the app shell.
    await page.waitForURL((url) => !url.pathname.includes('/login'), { timeout: 15_000 });

    // 2. Open the known E2E exam (id 5).
    await page.goto('/exams/5');

    // 3. Acknowledge and start the attempt.
    const ack = page.getByTestId('checkbox-acknowledge');
    await ack.waitFor({ state: 'visible', timeout: 15_000 }).catch(() => {});
    if (await ack.isVisible().catch(() => false)) {
      await ack.check();
    }
    await expect(page.getByTestId('button-start-exam')).toBeEnabled({ timeout: 15_000 });
    await page.getByTestId('button-start-exam').click();
    const confirmStart = page.getByTestId('button-confirm-start');
    const modalPwd = page.getByTestId('input-exam-password');
    if (await modalPwd.isVisible({ timeout: 5_000 }).catch(() => false)) {
      await modalPwd.fill(process.env.E2E_EXAM_PASSWORD || 'Ofijan@Test2026');
    }
    await expect(confirmStart).toBeEnabled({ timeout: 15_000 });
    if (await confirmStart.isVisible({ timeout: 5_000 }).catch(() => false)) {
      await confirmStart.click();
    }

    await page.waitForURL(/\/exams\/.+\/attempt\/.+/, { timeout: 30_000 });

    // 4. Answer the first question (works for MCQ, multi-correct and text).
    const firstOption = page.locator('[data-testid^="option-"]').first();
    const textInput = page.locator('[data-testid^="input-answer-"]').first();
    await Promise.race([
      firstOption.waitFor({ state: 'visible', timeout: 15_000 }),
      textInput.waitFor({ state: 'visible', timeout: 15_000 }),
    ]).catch(() => {});
    if (await firstOption.isVisible().catch(() => false)) {
      await firstOption.click();
    } else if (await textInput.isVisible().catch(() => false)) {
      await textInput.fill('Playwright E2E answer');
    }

    // Give the answer-sync layer a moment to flush to the server.
    await expect(page.getByTestId('status-save')).toContainText(
      /synchronized|saved/i,
      { timeout: 10_000 },
    );

    // 5. Reach the review-and-submit control (advance if needed).
    for (let i = 0; i < 50; i++) {
      const reviewSubmit = page.getByTestId('button-review-submit');
      if (await reviewSubmit.isVisible().catch(() => false)) break;
      const next = page.getByTestId('button-next');
      if (await next.isVisible().catch(() => false)) {
        await next.click();
        await page.waitForTimeout(200);
      } else {
        break;
      }
    }

    await page.getByTestId('button-review-submit').click();
    await page.getByTestId('button-confirm-submit').click();

    // 6. Submission must complete and leave the attempt page.
    await page.waitForURL(/\/exams\/.+\/submission\/.+/, { timeout: 20_000 });
    await expect(page).not.toHaveURL(/\/attempt\//);
  });
});