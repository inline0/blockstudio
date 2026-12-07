import assert from 'node:assert/strict';
import { test } from 'node:test';
import { getDefaults } from '../../src/blocks/utils/get-defaults';
import { getFieldValue } from '../../src/blocks/utils/get-field-value';
import { toggleOptionValue } from '../../src/blocks/utils/option-values';

const options = [
  { value: 'one', label: 'One' },
  { value: 'two', label: 'Two' },
  { value: 'three', label: 'Three' },
];
const definitions = [
  { id: 'heading', type: 'string', field: 'text' },
  {
    id: 'parts',
    type: 'array',
    field: 'checkbox',
    options,
    default: [options[0], options[1]],
  },
  { id: 'labels', type: 'boolean', field: 'toggle', default: true },
  {
    id: 'rows',
    type: 'array',
    field: 'repeater',
    min: 1,
    attributes: [{ id: 'title', type: 'string', field: 'text' }],
  },
] as unknown as Parameters<typeof getDefaults>[0];
const defaults = getDefaults(definitions);
const parts = { id: 'parts', type: 'checkbox' };
const labels = { id: 'labels', type: 'toggle' };

test('a field absent from a partly stored block reads its declared default', () => {
  const stored = { heading: 'Hello' };

  assert.equal(
    getFieldValue({ id: 'heading', type: 'text' }, stored, defaults),
    'Hello',
  );
  assert.deepEqual(getFieldValue(parts, stored, defaults), [
    options[0],
    options[1],
  ]);
  assert.equal(getFieldValue(labels, stored, defaults), true);

  for (const values of [undefined, {}]) {
    assert.deepEqual(getFieldValue(parts, values, defaults), defaults.parts);
    assert.equal(getFieldValue(labels, values, defaults), true);
  }
});

test('the first change to an absent checkbox field keeps its default options', () => {
  assert.deepEqual(
    toggleOptionValue(
      getFieldValue(parts, { heading: 'Hello' }, defaults),
      'three',
      options,
    ),
    options,
  );
});

test('stored values win over the default, including empty ones', () => {
  for (const value of ['', false, 0, null, []]) {
    assert.equal(getFieldValue(parts, { parts: value }, defaults), value);
    assert.equal(getFieldValue(labels, { labels: value }, defaults), value);
  }
});

test('an absent repeater stays absent for its own initialization', () => {
  assert.notEqual(defaults.rows, undefined);
  assert.equal(
    getFieldValue({ id: 'rows', type: 'repeater' }, {}, defaults),
    undefined,
  );
});
