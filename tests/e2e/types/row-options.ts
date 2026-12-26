import { test, expect } from '@playwright/test';
import { parse } from '@wordpress/block-serialization-default-parser';
import { login, getEditorCanvas, openSidebar } from '../utils/playwright-utils';

const name = 'blockstudio/issue-223';

test('row options: row selects keep their own options next to top-level fields with the same id', async ({
  page,
}) => {
  await login(page);
  await page.goto('/wp-admin/tools.php?page=blockstudio-admin');
  await page.waitForFunction(() => (window as any).blockstudioAdminPage?.nonce);
  const nonce = await page.evaluate(
    () => (window as any).blockstudioAdminPage.nonce as string,
  );
  const headers = { 'X-WP-Nonce': nonce };
  const attributes = {
    size: { value: 'home', label: 'Home' },
    glows: [
      {
        size: { value: 'large', label: 'Large' },
        tone: { value: 'cold', label: 'Cold' },
      },
    ],
  };
  const content = `<!-- wp:${name} ${JSON.stringify({ blockstudio: { attributes } })} /-->`;
  const created = await page.request.post('/wp-json/wp/v2/pages', {
    headers,
    data: { title: 'Issue 223', status: 'publish', content },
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

    const sizes = page.locator('.blockstudio-fields [data-id="size"] select');
    const tones = page.locator('.blockstudio-fields [data-id="tone"] select');
    await expect(sizes).toHaveCount(2);
    await expect(tones).toHaveCount(2);

    await expect(sizes.nth(0).locator('option')).toHaveText(['Page', 'Home']);
    await expect(sizes.nth(0)).toHaveValue('home');
    await expect(sizes.nth(1).locator('option')).toHaveText([
      'Medium',
      'Small',
      'Large',
    ]);
    await expect(sizes.nth(1)).toHaveValue('large');
    await expect(tones.nth(1).locator('option')).toHaveText(['Warm', 'Cold']);
    await expect(tones.nth(1)).toHaveValue('cold');

    await sizes.nth(1).selectOption('small');
    await expect(sizes.nth(1)).toHaveValue('small');
    await expect(sizes.nth(0)).toHaveValue('home');

    await page.evaluate(() =>
      (window as any).wp.data.dispatch('core/editor').savePost(),
    );
    const saved = await page.request.get(
      `/wp-json/wp/v2/pages/${post.id}?context=edit`,
      { headers },
    );
    expect(saved.ok()).toBe(true);
    const stored = parse((await saved.json()).content.raw)[0].attrs!.blockstudio
      .attributes;
    expect(stored.size).toEqual(attributes.size);
    expect(stored.glows[0].size).toEqual({ value: 'small', label: 'Small' });
  } finally {
    const removed = await page.request.delete(
      `/wp-json/wp/v2/pages/${post.id}?force=true`,
      { headers },
    );
    expect(removed.ok()).toBe(true);
  }
});
