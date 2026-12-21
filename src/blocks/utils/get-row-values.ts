type Definition = {
  id?: string;
  field?: string;
  default?: unknown;
  attributes?: Definition[];
};

type Values = Record<string, unknown>;

// Clearing a color or gradient in a row removes its key, so an absent one can
// be a deliberate choice. Nested repeaters write their own rows on mount.
const unfilled = ['color', 'gradient', 'repeater'];

export const getRowFields = (
  definitions: Record<string, Definition> | undefined,
  path: string,
): Definition[] => {
  const [root, ...nested] = path.replace(/\[\d+\]/g, '').split('.');

  return nested.reduce<Definition[]>(
    (fields, id) =>
      Object.values(fields.find((field) => field.id === id)?.attributes ?? {}),
    Object.values(definitions?.[root]?.attributes ?? {}),
  );
};

// Block::with_row_defaults() applies the same rule to the render.
export const getRowValues = (
  fields: Definition[],
  row: Values | undefined,
): Values => {
  const values = { ...row };

  fields.forEach((field) => {
    if (
      field.id &&
      field.default !== undefined &&
      field.default !== null &&
      values[field.id] === undefined &&
      !unfilled.includes(field.field ?? '')
    )
      values[field.id] = field.default;
  });

  return values;
};
