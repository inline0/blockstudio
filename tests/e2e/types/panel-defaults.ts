import { test, expect } from '@playwright/test';
import { parse } from '@wordpress/block-serialization-default-parser';
import { login, getEditorCanvas } from '../utils/playwright-utils';

const name = 'blockstudio/issue-217';

test('panel defaults: absent fields show declared defaults and preserve them on edit', async ({
  page,
}) => {
  await login(page);
  await page.goto('/wp-admin/tools.php?page=blockstudio-admin');
  await page.waitForFunction(() => (window as any).blockstudioAdminPage?.nonce);
  const nonce = await page.evaluate(
    () => (window as any).blockstudioAdminPage.nonce as string,
  );
  const headers = { 'X-WP-Nonce': nonce };
  const content = `<!-- wp:${name} {"blockstudio":{"attributes":{"heading":"Hello"}}} /-->`;
  const created = await page.request.post('/wp-json/wp/v2/pages', {
    headers,
    data: { title: 'Issue 217 One', status: 'publish', content },
  });
  expect(created.ok()).toBe(true);
  const post = await created.json();

  try {
    await page.goto(`/wp-admin/post.php?post=${post.id}&action=edit`);
    const close = page.locator(
      '.components-modal__header button[aria-label="Close"]',
    );
    if (await close.isVisible()) await close.click();

    let canvas = await getEditorCanvas(page);
    await canvas.locator(`[data-type="${name}"]`).click();
    const blockTab = page.getByRole('tab', { name: 'Block', exact: true });
    if (await blockTab.isVisible()) await blockTab.click();

    const parts = page.locator('[data-id="parts"]');
    const one = parts.getByRole('checkbox', { name: 'One', exact: true });
    const two = parts.getByRole('checkbox', { name: 'Two', exact: true });
    const three = parts.getByRole('checkbox', { name: 'Three', exact: true });
    const labels = page.locator('[data-id="labels"] input[type="checkbox"]');

    await expect(one).toBeChecked();
    await expect(two).toBeChecked();
    await expect(three).not.toBeChecked();
    await expect(labels).toBeChecked();

    await three.click();
    await expect(one).toBeChecked();
    await expect(two).toBeChecked();
    await expect(three).toBeChecked();

    await page.evaluate(() =>
      (window as any).wp.data.dispatch('core/editor').savePost(),
    );
    const saved = await page.request.get(
      `/wp-json/wp/v2/pages/${post.id}?context=edit`,
      { headers },
    );
    expect(saved.ok()).toBe(true);
    const raw = (await saved.json()).content.raw;
    const stored = parse(raw)[0].attrs!;
    expect(
      stored.blockstudio.attributes.parts.map((item: any) => item.value),
    ).toEqual(['one', 'two', 'three']);

    await page.reload();
    canvas = await getEditorCanvas(page);
    await canvas.locator(`[data-type="${name}"]`).click();
    if (await blockTab.isVisible()) await blockTab.click();
    await expect(one).toBeChecked();
    await expect(two).toBeChecked();
    await expect(three).toBeChecked();
    await expect(labels).toBeChecked();
  } finally {
    const removed = await page.request.delete(
      `/wp-json/wp/v2/pages/${post.id}?force=true`,
      { headers },
    );
    expect(removed.ok()).toBe(true);
  }
});
