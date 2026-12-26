type Definition = { id?: string; options?: unknown[] };

// The registered definition carries populated options. Row fields can share an
// id with a top-level field, so they only read the definition of their row.
// Without a definition of that id the row passes its neighbor by position.
export const getFieldOptions = (
  field: Definition,
  registered: Record<string, Definition> | undefined,
  row?: { definition?: Definition },
) => {
  const definition = row
    ? row.definition?.id === field.id
      ? row.definition
      : undefined
    : registered?.[field.id ?? ''];

  return definition?.options || field.options;
};
