import apiFetch from '@wordpress/api-fetch';
import {
  Button,
  ComboboxControl,
  SelectControl,
  Spinner,
} from '@wordpress/components';
import { useRef, useEffect, useState, useMemo } from '@wordpress/element';
import { debounce, get, isArray } from 'lodash-es';
import { Cards } from '@/blocks/components/list/cards';
import { getPopulateValues } from '@/blocks/utils/get-populate-values';
import {
  getNativeSelectOptions,
  isSameOptionValue,
  normalizeOptionValues,
} from '@/blocks/utils/option-values';
import {
  getPopulateRequest,
  resolvePopulate,
} from '@/blocks/utils/resolve-populate';
import { BlockstudioAttribute } from '@/types/block';
import {
  Any,
  BlockstudioBlockAttributes,
  BlockstudioFieldsOptions,
} from '@/types/types';
import { __ } from '@/utils/__';
import { css } from '@/utils/css';

const hasTemplateStrings = (obj: Any): boolean => {
  if (!obj) return false;
  return JSON.stringify(obj).includes('{attributes.');
};

const addSingleFetched = (
  options: BlockstudioFieldsOptions[],
  newItem: BlockstudioFieldsOptions,
) => {
  return options
    .concat(newItem)
    .filter(
      (
        item: BlockstudioFieldsOptions,
        index: number,
        self: BlockstudioFieldsOptions[],
      ) =>
        item?.value &&
        item?.label &&
        index ===
          self.findIndex(
            (t) => t.label === item.label && t.value === item.value,
          ),
    );
};

const AdvancedSelect = ({
  attributes,
  change,
  defaults,
  disable,
  inRepeater,
  item,
  multiple,
  options = [],
  value,
  ...rest
}: {
  attributes: BlockstudioBlockAttributes;
  change: (val: Any, direct?: boolean, size?: string) => void;
  defaults: Record<string, unknown>;
  disable: (id: string) => void;
  inRepeater: boolean;
  item: BlockstudioAttribute;
  multiple: boolean;
  options: BlockstudioFieldsOptions[];
  value: Any;
}) => {
  value = multiple ? normalizeOptionValues(value, options) : value;

  const hasDynamicArgs = hasTemplateStrings(item?.populate);
  const populateValues = useMemo(
    () =>
      getPopulateValues((attributes as Any)?.blockstudio?.attributes, defaults),
    [(attributes as Any)?.blockstudio?.attributes, defaults],
  );
  const isFetch =
    (item?.populate?.fetch && item?.populate?.type === 'query') ||
    item?.populate?.type === 'fetch' ||
    hasDynamicArgs;
  const ref = useRef(null);
  const fetchRequest = useRef(0);
  const [allOptions, setAllOptions] = useState(
    isFetch
      ? multiple
        ? [...options, value].filter((e) => e?.value && e?.label)
        : addSingleFetched(options, value)
      : options.filter((_, i) =>
          item?.allowNull && item?.allowNull !== '' ? i !== 0 : true,
        ),
  );
  const [isLoading, setIsLoading] = useState(false);
  const [searchValue, setSearchValue] = useState('');

  const filteredOptions = multiple
    ? allOptions.filter(
        (option) =>
          !value.some((e: Any) => isSameOptionValue(e.value, option.value)),
      )
    : allOptions;

  const allowReset = !!(!multiple && value?.value);

  const fetcher = async (searchValue: string) => {
    const request = ++fetchRequest.current;
    setIsLoading(true);
    try {
      let res: { label: string; value: string }[] | Response;
      if (item?.populate?.type === 'fetch') {
        res = await fetch(
          `${
            (
              item?.populate?.arguments as {
                urlSearch: string;
              }
            )?.urlSearch
          }${searchValue}`,
        );

        if (res.ok) {
          res = await res.json();
          res = (res as unknown as object[]).map((e) => ({
            label:
              get(e, item?.populate?.returnFormat?.label || '') ||
              `${Object.values(e)[0]}`,
            value:
              get(e, item?.populate?.returnFormat?.value || '') ||
              `${Object.values(e)[0]}`,
          }));
        }
      } else {
        const resolvedPopulate: Any = hasDynamicArgs
          ? resolvePopulate(item?.populate || {}, populateValues)
          : item?.populate || {};

        res = await apiFetch({
          path: '/blockstudio/v1/attributes/populate',
          method: 'POST',
          data: {
            ...item,
            fromEditor: true,
            populate: getPopulateRequest(resolvedPopulate, searchValue),
          },
        });
      }
      if (request === fetchRequest.current) {
        setAllOptions(
          addSingleFetched(
            res as {
              label: string;
              value: string;
            }[],
            value,
          ),
        );
      }
      return res;
    } finally {
      if (request === fetchRequest.current) {
        setIsLoading(false);
      }
    }
  };

  const fetcherRef = useRef(fetcher);
  fetcherRef.current = fetcher;

  const debouncedApiFetch = useMemo(() => {
    return debounce(
      (searchValue: string) => fetcherRef.current(searchValue),
      250,
    );
  }, []);

  useEffect(() => {
    return () => debouncedApiFetch.cancel();
  }, [debouncedApiFetch]);

  const onChange = (val: string | null | undefined) => {
    if (multiple) {
      change(
        isFetch
          ? [
              ...(value || []).filter((e: Any) => e.value && e.label),
              allOptions.find((e) => e.value === val),
            ]
          : val,
        isFetch,
      );

      const input = (ref.current as HTMLElement | null)?.querySelector('input');
      if (input) {
        input.blur();
        input.focus();
      }
    } else {
      change(
        !val ? false : isFetch ? allOptions.find((e) => e.value === val) : val,
        isFetch,
      );
    }
  };

  const onFilterChange = (val: string) => {
    setSearchValue(val);

    options.filter((option) =>
      option.label.toLowerCase().startsWith(val.toLowerCase()),
    );
  };

  useEffect(() => {
    const element = ref?.current as HTMLElement | null;
    const input = element?.querySelector('input');
    if (input && item?.allowNull) {
      input.placeholder = String(item.allowNull);
    }
  }, [allOptions]);

  const dynamicDepValues = useMemo(() => {
    if (!hasDynamicArgs) return '';
    const args = JSON.stringify(item?.populate || {});
    const refs = [...args.matchAll(/\{attributes\.([^}]+)\}/g)].map(
      (m) => m[1],
    );
    return refs.map((r) => JSON.stringify(get(populateValues, r))).join('|');
  }, [populateValues]);

  useEffect(() => {
    if (!hasDynamicArgs) return;
    fetcher('');
  }, [dynamicDepValues]);

  useEffect(() => {
    if (!isFetch) return;

    if (searchValue === '') {
      debouncedApiFetch.cancel();
      fetcher('');
    } else {
      debouncedApiFetch(searchValue);
    }
  }, [searchValue]);

  return (
    <div
      ref={ref}
      css={css({
        position: 'relative',

        '.components-form-token-field__suggestions-list': {
          '&:empty': {
            display: 'none',
          },
        },
        '.components-form-token-field__input': {
          paddingRight: isFetch ? '24px' : undefined,
        },
      })}
    >
      {isLoading && (
        <div
          css={css({
            position: 'absolute',
            right: multiple || !allowReset ? '-4px' : '20px',
            top: '2px',
          })}
        >
          <Spinner />
        </div>
      )}
      {(filteredOptions.length >= 1 || isFetch || !multiple) && (
        <ComboboxControl
          {...{ ...rest, allowReset }}
          options={filteredOptions}
          onFilterValueChange={onFilterChange}
          onChange={onChange}
          value={multiple ? null : value?.value || value}
          label={false}
          help={false}
        />
      )}
      {multiple && value.length >= 1 && (
        <Cards
          {...{ attributes, change, disable, inRepeater, item }}
          style={{ marginTop: '8px' }}
          v={value}
          ids={value}
        />
      )}
    </div>
  );
};

export const Select = ({
  attributes,
  change,
  defaults,
  disable,
  inRepeater,
  item,
  options = [],
  v,
  value,
  ...rest
}: {
  attributes: BlockstudioBlockAttributes;
  change: (val: Any, media?: boolean, size?: string) => void;
  defaults: Record<string, unknown>;
  disable: (id: string) => void;
  inRepeater: boolean;
  item: BlockstudioAttribute;
  options: BlockstudioFieldsOptions[];
  v: string;
  value: string;
}) => {
  const hasChanged = () => {
    const val = item.multiple ? (isArray(v) ? v : [v]) : [value];
    const values = val.map((e) => e?.value || e).flat();
    const defaultValues = item.default
      ? (!isArray(item.default) ? [item.default] : item.default)
          .map((e) => e?.value || e)
          .flat()
      : false;
    return JSON.stringify(values) !== JSON.stringify(defaultValues);
  };

  const resetDefault = () => {
    const findLabel = (val: string) =>
      options.find((e) => e.value === val) || { value: val, label: val };

    return item.default
      ? item.multiple
        ? (isArray(item.default) ? item.default : [item.default]).map((e) => ({
            value: e?.value || e,
            label: findLabel(e?.value || e).label,
          }))
        : {
            value:
              (
                item.default as {
                  value: string;
                }
              )?.value || item.default,
            label: findLabel(
              ((
                item.default as {
                  value: string;
                }
              )?.value || item.default) as string,
            ),
          }
      : item.multiple
        ? []
        : '';
  };

  return (
    <div
      css={css({
        display: 'flex',
        flexDirection: 'column',
        justifyContent: 'flex-end',
      })}
    >
      {item.stylisedUi ||
      item.multiple ||
      item?.populate?.fetch ||
      item?.populate?.type === 'fetch' ||
      hasTemplateStrings(item?.populate) ? (
        <AdvancedSelect
          {...{
            ...rest,
            attributes,
            change,
            defaults,
            disable,
            inRepeater,
            item,
            options,
          }}
          value={v}
          multiple={item.multiple ?? false}
        />
      ) : (
        <SelectControl
          {...{ ...rest, value }}
          options={getNativeSelectOptions(value, options)}
          className={`components-base-control`}
          help={false}
          label={false}
        />
      )}
      {item?.allowReset && hasChanged() && (
        <Button
          variant="link"
          css={css({
            marginLeft: 'auto',
            marginTop: '4px',
          })}
          onClick={() => {
            change(resetDefault(), true);
          }}
        >
          {typeof item.allowReset === 'string'
            ? __(item.allowReset, true)
            : __('Reset to default')}
        </Button>
      )}
    </div>
  );
};
