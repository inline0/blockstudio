import { defaults as fillDefaults, omitBy } from 'lodash-es';

type Values = Record<string, unknown>;

// `getDefaults` returns an empty string for a field without a default. A
// reference to such a field has to stay unresolved.
export const getPopulateValues = (
  values: Values | undefined,
  defaults: Values,
): Values =>
  fillDefaults(
    {},
    values,
    omitBy(defaults, (value) => value === ''),
  );
