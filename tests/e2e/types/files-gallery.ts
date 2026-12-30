import { test, expect } from '@playwright/test';
import { login, getEditorCanvas, openSidebar } from '../utils/playwright-utils';

const name = 'blockstudio/issue-231';

test('files gallery: the media modal applies min and max without errors', async ({
  page,
}) => {
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));

  await login(page);
  await page.goto('/wp-admin/tools.php?page=blockstudio-admin');
  await page.waitForFunction(() => (window as any).blockstudioAdminPage?.nonce);
  const nonce = await page.evaluate(
    () => (window as any).blockstudioAdminPage.nonce as string,
  );
  const headers = { 'X-WP-Nonce': nonce };
  const created = await page.request.post('/wp-json/wp/v2/pages', {
    headers,
    data: {
      title: 'Issue 231',
      status: 'publish',
      content: `<!-- wp:${name} /-->`,
    },
  });
  expect(created.ok()).toBe(true);
  const post = await created.json();

  try {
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

    const open = page.getByRole('button', { name: 'Open Media Library' });
    const browse = page.locator('#menu-item-browse:visible');
    const item = (id: number) =>
      page.locator(`.attachments-browser li[data-id="${id}"]:visible`);
    const create = page.locator('.media-button-gallery:visible');
    const insert = page.locator('.media-button-insert:visible');

    await open.click();
    await browse.click();
    await item(1604).click();
    await expect(create).toHaveCSS('pointer-events', 'none');
    await item(1605).click();
    await expect(create).toHaveCSS('pointer-events', 'auto');
    await expect(item(3081)).toHaveCSS('pointer-events', 'none');

    await create.click();
    await expect(page.locator('.attachment-close')).toHaveCount(2);
    await expect(insert).toHaveCSS('pointer-events', 'auto');

    await item(1605).hover();
    await item(1605).locator('.attachment-close').click();
    await expect(insert).toHaveCSS('pointer-events', 'none');

    await page.locator('#menu-item-gallery-library:visible').click();
    await browse.click();
    await item(3081).click();
    await expect(insert).toHaveCSS('pointer-events', 'auto');
    await insert.click();
    await expect(page.locator('.attachment-close')).toHaveCount(2);
    await expect(insert).toHaveCSS('pointer-events', 'auto');
    await insert.click();

    const values = canvas.locator('[data-issue-231]');
    await expect(values).toHaveText('[1604,3081]');

    await open.click();
    await expect(page.locator('.attachment-close')).toHaveCount(2);
    await expect(insert).toHaveCSS('pointer-events', 'auto');

    expect(errors.filter((e) => e.includes("reading 'style'"))).toEqual([]);
  } finally {
    const removed = await page.request.delete(
      `/wp-json/wp/v2/pages/${post.id}?force=true`,
      { headers },
    );
    expect(removed.ok()).toBe(true);
  }
});
