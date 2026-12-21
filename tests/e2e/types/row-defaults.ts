import { test, expect } from '@playwright/test';
import { login, getEditorCanvas, openSidebar } from '../utils/playwright-utils';

const name = 'blockstudio/issue-223';

test('row defaults: conditional selects and partly stored rows show the values the page renders', async ({
  page,
}) => {
  await login(page);
  await page.goto('/wp-admin/tools.php?page=blockstudio-admin');
  await page.waitForFunction(() => (window as any).blockstudioAdminPage?.nonce);
  const nonce = await page.evaluate(
    () => (window as any).blockstudioAdminPage.nonce as string,
  );
  const headers = { 'X-WP-Nonce': nonce };
  const content = `<!-- wp:${name} {"blockstudio":{"attributes":{"heading":"Hello","rows":[{"name":"Stored"},{"name":"Hidden","visible":false}]}}} /-->`;
  const created = await page.request.post('/wp-json/wp/v2/pages', {
    headers,
    data: { title: 'Issue 223', status: 'publish', content },
  });
  expect(created.ok()).toBe(true);
  const post = await created.json();

  try {
    await page.goto(post.link);
    const values = JSON.parse(
      (await page.locator('[data-issue-223]').textContent()) ?? '',
    );
    expect(values.size).toBe('page');
    expect(values.rows).toEqual([
      { name: 'Stored', visible: true, rowSize: 'page' },
      { name: 'Hidden', visible: false, rowSize: 'page' },
    ]);

    await page.goto(`/wp-admin/post.php?post=${post.id}&action=edit`);
    const close = page.locator(
      '.components-modal__header button[aria-label="Close"]',
    );
    if (await close.isVisible()) await close.click();

    const canvas = await getEditorCanvas(page);
    await canvas.locator(`[data-type="${name}"]`).click();
    await openSidebar(page);
    const blockTab = page.getByRole('tab', { name: 'Block', exact: true });
    if (await blockTab.isVisible()) await blockTab.click();

    await expect(page.locator('[data-id="size"] select')).toHaveValue('page');

    const visible = page.locator('[data-id="visible"] input[type="checkbox"]');
    await expect(visible).toHaveCount(2);
    await expect(visible.nth(0)).toBeChecked();
    await expect(visible.nth(1)).not.toBeChecked();

    const rowSize = page.locator('[data-id="rowSize"] select');
    await expect(rowSize).toHaveCount(1);
    await expect(rowSize).toHaveValue('page');
  } finally {
    const removed = await page.request.delete(
      `/wp-json/wp/v2/pages/${post.id}?force=true`,
      { headers },
    );
    expect(removed.ok()).toBe(true);
  }
});
