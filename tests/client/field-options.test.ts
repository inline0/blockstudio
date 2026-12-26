import assert from 'node:assert/strict';
import { test } from 'node:test';
import { getFieldOptions } from '../../src/blocks/utils/get-field-options';

const top = [{ value: 'page', label: 'Page' }];
const own = [{ value: 'large', label: 'Large' }];
const populated = [{ value: 'post-1', label: 'Post 1' }];
const registered = { size: { id: 'size', options: top } };

test('a top-level field prefers its registered options', () => {
  assert.equal(getFieldOptions({ id: 'size', options: own }, registered), top);
  assert.equal(getFieldOptions({ id: 'other', options: own }, registered), own);
  assert.equal(getFieldOptions({ id: 'size', options: own }, undefined), own);
});

test('a row field never reads a top-level field with the same id', () => {
  const field = { id: 'size', options: own };

  assert.equal(getFieldOptions(field, registered, {}), own);
  assert.equal(
    getFieldOptions(field, registered, { definition: { id: 'size' } }),
    own,
  );
  assert.equal(getFieldOptions({ id: 'size' }, registered, {}), undefined);
});

test('a row field reads populated options from its own definition only', () => {
  const field = { id: 'size', options: own };

  assert.equal(
    getFieldOptions(field, registered, {
      definition: { id: 'size', options: populated },
    }),
    populated,
  );
  assert.equal(
    getFieldOptions(field, registered, {
      definition: { id: 'neighbor', options: populated },
    }),
    own,
  );
});
