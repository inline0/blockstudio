import assert from 'node:assert/strict';
import { test } from 'node:test';
import { getDefaults } from '../../src/blocks/utils/get-defaults';
import { getPopulateValues } from '../../src/blocks/utils/get-populate-values';
import { resolvePopulate } from '../../src/blocks/utils/resolve-populate';

const post = { value: 'post', label: 'Post' };
const page = { value: 'page', label: 'Page' };
const defaults = getDefaults([
  {
    id: 'kind',
    type: 'object',
    field: 'select',
    default: post,
    options: [post, page],
  },
  { id: 'heading', type: 'string', field: 'text' },
  { id: 'sticky', type: 'boolean', field: 'toggle', default: false },
] as unknown as Parameters<typeof getDefaults>[0]);

test('a reference to a field with nothing stored resolves to its default', () => {
  for (const stored of [undefined, {}, { kind: undefined }]) {
    const values = getPopulateValues(stored, defaults);

    assert.equal(resolvePopulate('{attributes.kind.value}', values), 'post');
    assert.deepEqual(resolvePopulate('{attributes.kind}', values), post);
    assert.equal(resolvePopulate('{attributes.sticky}', values), false);
  }
});

test('stored values win over the default, including empty ones', () => {
  for (const kind of [page, false, '', null]) {
    assert.equal(getPopulateValues({ kind }, defaults).kind, kind);
  }
});

test('a reference to a field without a default stays unresolved', () => {
  assert.equal(
    resolvePopulate('{attributes.heading}', getPopulateValues({}, defaults)),
    '{attributes.heading}',
  );
});

test('neither input is changed', () => {
  const stored = { heading: 'Hello' };
  const before = structuredClone(defaults);

  getPopulateValues(stored, defaults);
  assert.deepEqual(stored, { heading: 'Hello' });
  assert.deepEqual(defaults, before);
});
