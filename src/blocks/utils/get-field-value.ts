type Values = Record<string, unknown>;

// WordPress applies the registered `blockstudio` default only when the block
// comment has no such object. A comment that holds some fields leaves the
// others absent, and the render fills those from the declared defaults.
// Repeaters are left out: they write their default rows when they mount.
export const getFieldValue = (
  field: { id?: string; type?: string },
  values: Values | undefined,
  defaults: Values,
) => {
  const id = field.id ?? '';
  const stored = values?.[id];

  return stored === undefined && field.type !== 'repeater'
    ? defaults[id]
    : stored;
};
