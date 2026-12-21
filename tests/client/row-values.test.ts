import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  getRowFields,
  getRowValues,
} from '../../src/blocks/utils/get-row-values';

const page = { value: 'page', label: 'Page' };
const definitions = {
  rows: {
    id: 'rows',
    field: 'repeater',
    attributes: [
      { id: 'name', field: 'text' },
      { id: 'visible', field: 'toggle', default: true },
      { id: 'size', field: 'select', default: page },
      { id: 'tone', field: 'color', default: { value: '#000' } },
      { id: 'fade', field: 'gradient', default: { value: 'none' } },
      {
        id: 'links',
        field: 'repeater',
        default: [{ label: 'Link' }],
        attributes: [{ id: 'label', field: 'text', default: 'More' }],
      },
    ],
  },
};
const fields = getRowFields(definitions, 'rows[0]');

test('a field absent from a stored row reads its declared default', () => {
  const row = { name: 'Stored' };

  assert.deepEqual(getRowValues(fields, row), {
    name: 'Stored',
    visible: true,
    size: page,
  });
  assert.deepEqual(row, { name: 'Stored' });
});

test('stored row values win over the default, including empty ones', () => {
  for (const value of ['', false, 0, null, []]) {
    assert.equal(getRowValues(fields, { size: value }).size, value);
  }
});

test('absent colors, gradients and nested repeaters stay absent', () => {
  const values = getRowValues(fields, {});

  for (const id of ['tone', 'fade', 'links']) assert.equal(id in values, false);
});

test('row fields resolve through nested repeaters', () => {
  assert.deepEqual(
    getRowValues(getRowFields(definitions, 'rows[1].links[0]'), {}),
    { label: 'More' },
  );
  assert.deepEqual(getRowFields(definitions, 'missing[0]'), []);
  assert.deepEqual(getRowFields(undefined, 'rows[0]'), []);
});
