import { Page, Frame } from '@playwright/test';
import {
  count,
  openBlockInserter,
  removeBlocks,
  testType,
} from '../utils/playwright-utils';

testType(
  'text',
  false,
  () => {
    return [
      {
        description: 'load multiple reusables',
        testFunction: async (page: Page, canvas: Frame) => {
          await removeBlocks(page);
          await openBlockInserter(page);
          await page.click('[role="tab"]:has-text("Patterns")');
          await page
            .locator(
              '[role="tab"]:has-text("Site patterns"), [role="tab"]:has-text("My patterns"), button:has-text("My patterns")',
            )
            .first()
            .click();
          await page.click('#core\\/block\\/2644');
          await page.click('#core\\/block\\/2643');
          await count(canvas, '[data-type="blockstudio/type-text"]', 2);
          await count(canvas, '[data-type="blockstudio/type-textarea"]', 2);
        },
      },
    ];
  },
  false,
);
