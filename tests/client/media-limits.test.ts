import assert from 'node:assert/strict';
import { test } from 'node:test';
import { JSDOM } from 'jsdom';
import { applyMediaLimits } from '../../src/blocks/utils/apply-media-limits';

const library = (selected: boolean[]) =>
  selected
    .map(
      (e) =>
        `<li class="attachment${e ? ' selected' : ''}"><button class="check"></button></li>`,
    )
    .join('');
const edit = (count: number) =>
  '<li class="attachment"><button class="attachment-close"></button></li>'.repeat(
    count,
  );

const render = (
  { min = 0, max = 'unlimited' }: { min?: number; max?: number | string },
  button: string,
  content: string,
) => {
  const { document } = new JSDOM(
    `<div class="media-frame blockstudio-function__media-min-${min} blockstudio-function__media-max-${max}">
      <ul>${content}</ul>
      ${button ? `<button class="media-button media-button-${button}"></button>` : ''}
    </div>`,
  ).window;

  applyMediaLimits(document);

  const isEnabled = (element: Element) =>
    (element as HTMLElement).style.pointerEvents !== 'none';

  return {
    button: button
      ? isEnabled(document.querySelector('.media-button')!)
      : undefined,
    items: [...document.querySelectorAll('li:not(.selection)')].map(isEnabled),
  };
};

test('a frame without an insert or select button is left alone', () => {
  assert.doesNotThrow(() => render({ min: 1, max: 2 }, '', library([true])));
  assert.doesNotThrow(() => applyMediaLimits(new JSDOM('').window.document));
});

for (const button of ['select', 'gallery']) {
  test(`the ${button} button follows the number of selected files`, () => {
    const limits = { min: 1, max: 2 };

    assert.deepEqual(render(limits, button, library([false, false, false])), {
      button: false,
      items: [true, true, true],
    });
    assert.deepEqual(render(limits, button, library([true, false, false])), {
      button: true,
      items: [true, true, true],
    });
    assert.deepEqual(render(limits, button, library([true, true, false])), {
      button: true,
      items: [true, true, false],
    });
    assert.deepEqual(render(limits, button, library([true, true, true])), {
      button: false,
      items: [true, true, true],
    });
    assert.deepEqual(render({}, button, library([true, true, false])), {
      button: true,
      items: [true, true, true],
    });
  });
}

test('selection thumbnails in the gallery toolbar are not counted', () => {
  assert.deepEqual(
    render(
      { max: 2 },
      'gallery',
      `${library([true, false])}<li class="attachment selection selected"></li>`,
    ),
    { button: true, items: [true, true] },
  );
});

test('the gallery edit view counts every image, selected or not', () => {
  const limits = { min: 2, max: 3 };

  assert.equal(render(limits, 'insert', edit(1)).button, false);
  assert.equal(render(limits, 'insert', edit(2)).button, true);
  assert.equal(render(limits, 'insert', edit(3)).button, true);
  assert.deepEqual(render(limits, 'insert', edit(4)), {
    button: false,
    items: [true, true, true, true],
  });
  assert.equal(render({}, 'insert', edit(4)).button, true);
});

test('adding images to a gallery is not blocked before its edit view', () => {
  assert.deepEqual(
    render({ min: 2, max: 3 }, 'insert', library([true, false])),
    { button: true, items: [true, true] },
  );
});
