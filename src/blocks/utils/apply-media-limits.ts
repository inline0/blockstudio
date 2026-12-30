const id = 'blockstudio-function__media';

const toggle = (element: HTMLElement, enabled: boolean) => {
  element.style.pointerEvents = enabled ? 'auto' : 'none';
  element.style.opacity = enabled ? '1' : '0.5';
};

export const applyMediaLimits = (root: ParentNode) => {
  const modal = root.querySelector(`[class*=${id}]`);

  if (!modal) return;

  // `max-unlimited` gives NaN, which no count reaches or exceeds.
  const getLimit = (name: 'min' | 'max') =>
    Number(
      [...modal.classList]
        .find((e) => e.startsWith(`${id}-${name}-`))
        ?.split(`${id}-${name}-`)[1],
    );
  const min = getLimit('min');
  const max = getLimit('max');
  const isAllowed = (count: number) => !(count < min) && !(count > max);

  // The gallery frame repeats its selection as thumbnails in the toolbar.
  const attachments = [
    ...root.querySelectorAll<HTMLElement>('.attachment:not(.selection)'),
  ];
  const insertButton = root.querySelector<HTMLElement>('.media-button-insert');

  if (insertButton) {
    // Every image in a gallery's edit view is inserted, selected or not. Its
    // library view only adds to the edit view, which checks the total.
    const isLibrary = attachments.some((item) => item.querySelector('.check'));
    toggle(insertButton, isLibrary || isAllowed(attachments.length));

    return;
  }

  const selectButton = root.querySelector<HTMLElement>(
    '.media-button-select, .media-button-gallery',
  );

  if (!selectButton) return;

  const notSelected = attachments.filter(
    (item) => !item.classList.contains('selected'),
  );
  const count = attachments.length - notSelected.length;

  toggle(selectButton, isAllowed(count));

  if (count >= max) {
    notSelected.forEach((item) => toggle(item, false));
  } else {
    attachments.forEach((item) => toggle(item, true));
  }
};
