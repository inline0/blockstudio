import { useDispatch } from '@wordpress/data';
import { useEffect, useMemo, useRef } from '@wordpress/element';
import { seen, unseen } from '@wordpress/icons';
import { set, unset, result, isNumber, cloneDeep, get } from 'lodash-es';
import { Base } from '@/blocks/components/base';
import { Control } from '@/blocks/components/control';
import { El } from '@/blocks/components/el';
import { Checkbox } from '@/blocks/components/fields/components/checkbox';
import { CodeAssets } from '@/blocks/components/fields/components/code-assets';
import { CodeActions } from '@/blocks/components/fields/components/code-popout';
import { Color } from '@/blocks/components/fields/components/color';
import { Date } from '@/blocks/components/fields/components/date';
import { Datetime } from '@/blocks/components/fields/components/datetime';
import { Files } from '@/blocks/components/fields/components/files';
import { Gradient } from '@/blocks/components/fields/components/gradient';
import { HtmlTag } from '@/blocks/components/fields/components/html-tag';
import { Icon } from '@/blocks/components/fields/components/icon';
import { Link } from '@/blocks/components/fields/components/link';
import { Message } from '@/blocks/components/fields/components/message';
import { NumberField } from '@/blocks/components/fields/components/number';
import { Radio } from '@/blocks/components/fields/components/radio';
import { Range } from '@/blocks/components/fields/components/range';
import { Repeater } from '@/blocks/components/fields/components/repeater';
import { Select } from '@/blocks/components/fields/components/select';
import { Text } from '@/blocks/components/fields/components/text';
import { Textarea } from '@/blocks/components/fields/components/textarea';
import { Toggle } from '@/blocks/components/fields/components/toggle';
import { Token } from '@/blocks/components/fields/components/token';
import { Unit } from '@/blocks/components/fields/components/unit';
import {
  Attributes,
  Classes,
  Code,
  WYSIWYG,
} from '@/blocks/components/fields/lazy-fields';
import {
  getFieldType,
  isCustomFieldTypeName,
  sanitizeFieldTypeClassName,
} from '@/blocks/components/fields/registry';
import { LabelAction } from '@/blocks/components/label';
import { Styles } from '@/blocks/components/styles';
import { useBlockAttributes } from '@/blocks/hooks/use-block-attributes';
import { createBlocks } from '@/blocks/utils/create-blocks';
import { dispatch } from '@/blocks/utils/dispatch';
import {
  getDefaults,
  getRepeaterRowDefaults,
} from '@/blocks/utils/get-defaults';
import { getFieldValue } from '@/blocks/utils/get-field-value';
import { getRowFields, getRowValues } from '@/blocks/utils/get-row-values';
import { isAllowedToRender } from '@/blocks/utils/is-allowed-to-render';
import {
  findOption,
  getOptionLabel,
  getOptionValue,
  toggleOptionValue,
} from '@/blocks/utils/option-values';
import { BlockstudioAttribute } from '@/types/block';
import {
  Any,
  BlockstudioBlock,
  BlockstudioBlockAttributes,
  BlockstudioFieldsChange,
  BlockstudioFieldsElement,
  BlockstudioFieldsRepeaterAddRemove,
  BlockstudioFieldsRepeaterSort,
} from '@/types/types';
import { css } from '@/utils/css';
import { isNumeric } from '@/utils/is-numeric';

export const Fields = ({
  attributes,
  block,
  clientId = '',
  config = false,
  extensions,
  portal,
  setAttributes: inheritedSetAttributes,
}: {
  attributes: BlockstudioBlockAttributes;
  block: BlockstudioBlock;
  clientId?: string;
  config?: boolean;
  extensions?: boolean;
  portal?: boolean;
  setAttributes: (attributes: BlockstudioBlockAttributes) => void;
}) => {
  if (config && !block?.name) return null;

  const setAttributes = useBlockAttributes(clientId, inheritedSetAttributes);

  const {
    __unstableMarkNextChangeAsNotPersistent: markNextChangeAsNotPersistent,
  } = useDispatch('core/block-editor') as unknown as {
    __unstableMarkNextChangeAsNotPersistent: () => void;
  };

  const defaultsRepeaters = useRef(false);
  const defaultValue = useRef(false);
  const isDeleting = useRef(false);

  const defaults = useMemo(
    () => getDefaults(Object.values(block?.attributes || {}), attributes),
    [block?.attributes, attributes],
  );

  useEffect(() => {
    if (!config) return;
    if (defaultValue.current === false && Object.values(defaults).length) {
      setAttributes({
        ...attributes,
        blockstudio: {
          ...attributes.blockstudio,
          attributes: {
            ...attributes.blockstudio.attributes,
            ...defaults,
          },
        },
      });
    }

    defaultValue.current = true;
  }, []);

  const element: BlockstudioFieldsElement = (
    item,
    repeaterId = '',
    transform = false,
  ) => {
    if (
      portal &&
      item.type !== 'repeater' &&
      !(item.type === 'code' && (item.asset || extensions)) &&
      !isCustomFieldTypeName(item.type)
    )
      return false;

    if (item.type === 'message')
      return <Message {...{ attributes, block }} value={item.value ?? ''} />;

    // Tabs render through El, which repeater rows bypass. Without this branch
    // the field has no control and leaves an empty row.
    if (item.type === 'tabs' && repeaterId !== '')
      return (
        <Base>
          <div className="blockstudio-fields__unsupported">
            Field type <code>tabs</code> is not supported inside a repeater.
          </div>
        </Base>
      );

    const transformed = transform || (block.attributes as Any)?.[item.id ?? ''];

    if (item.type === 'group' || !item.id || !item.type) return false;

    const props: Any = { ...item };
    const transformedOptions =
      (block?.attributes as Any)?.[item.id]?.options || item.options;
    delete props.type;
    delete props.id;
    // WPML metadata must not become a native HTML translate attribute.
    delete props.translate;

    // Row fields are read from their row below and share ids with top-level
    // fields, so only top-level fields fall back to the declared default.
    let v =
      repeaterId === ''
        ? getFieldValue(
            item,
            attributes.blockstudio?.attributes as Any,
            defaults,
          )
        : (attributes.blockstudio?.attributes as Any)?.[item.id];
    let val = v?.value;
    const key = `blockstudio.attributes.${repeaterId}`;

    const getRepeaterKey = (id: string) => {
      return id.split('.')[0].split('[')[0];
    };

    let rowValues: Record<string, unknown> = {};

    if (repeaterId !== '') {
      const rowId = repeaterId.slice(0, -item.id.length - 1);
      rowValues = getRowValues(
        getRowFields(block.attributes as Any, rowId),
        result(attributes, `blockstudio.attributes.${rowId}`),
      );

      if (
        !isAllowedToRender(
          item,
          {
            blockstudio: { attributes: rowValues },
          } as unknown as BlockstudioBlockAttributes,
          attributes as unknown as boolean,
          defaults,
        )
      ) {
        return false;
      }
    }

    const getValue = (item: Any, value: string | number) => {
      const finder = (innerValue: unknown = value) =>
        findOption(transformedOptions, innerValue) as Any;

      const optionValue =
        isNumeric(value) && isNumber(getOptionValue(finder()))
          ? Number(value)
          : value;

      return (item.type === 'select' && !item?.multiple) ||
        item.type === 'radio'
        ? {
            value: optionValue,
            label: finder()?.label || value,
          }
        : item.type === 'checkbox' ||
            (item.type === 'select' && item?.multiple === true)
          ? toggleOptionValue(v, value, transformedOptions)
          : // @ts-ignore
            item.type === 'token'
            ? typeof value === 'string'
              ? [{ value, label: finder(value).label }]
              : (
                  value as unknown as {
                    value: string | number;
                    label: string;
                  }[]
                ).map((e) => {
                  return e?.value
                    ? e
                    : {
                        value:
                          finder(e as unknown as number | string)?.value || e,
                        label:
                          finder(e as unknown as number | string)?.label || e,
                      };
                })
            : item.type === 'color' || item.type === 'gradient'
              ? {
                  value,
                  name: value && finder()?.name,
                  slug: value && finder()?.slug,
                }
              : value;
    };

    const setRepeater = (
      newAttributes: BlockstudioBlockAttributes,
      key: string,
    ) => {
      setAttributes({
        ...attributes,
        blockstudio: {
          ...attributes.blockstudio,
          attributes: {
            ...attributes.blockstudio.attributes,
            [key]: (newAttributes.blockstudio.attributes as Any)?.[key]
              ? (newAttributes.blockstudio.attributes as Any)[key].filter(
                  (e: Any) => e,
                )
              : false,
          },
        },
      });
    };

    if (repeaterId !== '') {
      const stored = rowValues[item.id] as Any;
      const isMultipleOption =
        item.type === 'checkbox' ||
        (item.type === 'select' && item.multiple === true);

      if (
        stored ||
        (item.type === 'repeater' && stored !== undefined) ||
        (stored === 0 && isMultipleOption)
      ) {
        v = stored;
        val = v?.value || v;
      } else {
        v = '';
      }
    }

    if (
      item.type === 'repeater' &&
      (v === undefined || v === '') &&
      !isDeleting.current
    ) {
      if (Array.isArray(item?.default) && item.default.length > 0) {
        v = item.default;
      } else if (item?.min && item.min >= 1) {
        const arr: Any[] = [];

        Array.from({ length: item.min }).forEach(() => {
          const obj = getDefaults(transformed?.attributes);
          arr.push(obj);
        });

        v = [...(v || []), ...arr];
      }

      if (v) {
        const key = `blockstudio.attributes.${repeaterId || item.id}`;
        const newAttributes = JSON.parse(JSON.stringify(attributes));
        const isNewRepeater = !attributes.blockstudio.attributes;

        if (!defaultsRepeaters.current)
          defaultsRepeaters.current = newAttributes;

        const updatedObj = isNewRepeater
          ? defaultsRepeaters.current
          : newAttributes;

        set(updatedObj, key, v);

        if (isNewRepeater) markNextChangeAsNotPersistent();
        setRepeater(
          updatedObj,
          repeaterId ? getRepeaterKey(repeaterId) : item.id,
        );
      }
    }

    const change: BlockstudioFieldsChange = (
      value,
      direct = false,
      suffix = '',
    ) => {
      let updatedAttributes: Any;

      const newValue = direct ? value : getValue(item, value);

      if (repeaterId !== '') {
        const newAttributes = JSON.parse(JSON.stringify(attributes));
        const objectKey = repeaterId.split('[')[0];
        set(newAttributes, key + suffix, newValue);

        if (
          value === undefined &&
          (item.type === 'color' || item.type === 'gradient')
        ) {
          unset(newAttributes, key);
        }

        updatedAttributes = newAttributes;

        setRepeater(newAttributes, objectKey);
      } else {
        updatedAttributes = {
          ...attributes.blockstudio.attributes,
          [item.id + suffix]: newValue,
        };

        setAttributes({
          ...attributes,
          blockstudio: {
            ...attributes.blockstudio,
            attributes: updatedAttributes,
          },
        });
      }

      if (
        (item.type === 'select' && !item?.multiple) ||
        item.type === 'radio'
      ) {
        const innerBlocks = (findOption(transformedOptions, value) as Any)
          ?.innerBlocks;

        if (innerBlocks) {
          createBlocks(innerBlocks, clientId);
        }
      }

      const eventData = {
        block: {
          name: block.name,
          category: block?.category,
          blockstudio: block?.blockstudio,
        },
        attribute: { ...item },
        attributes: { ...updatedAttributes },
        value: newValue,
        clientId,
        repeaterId: repeaterId === '' ? false : repeaterId,
        update() {
          dispatch(block, 'loaded');
        },
      };
      dispatch(block, `attributes/${item.id}/update`, eventData);
      if (item.key) {
        dispatch(block, `attributes/${item.key}/update`, eventData);
      }
      dispatch(
        false as unknown as BlockstudioBlock,
        `attributes/update`,
        eventData,
      );
    };

    const disable: BlockstudioFieldsRepeaterAddRemove = (id) => {
      const disable = !attributes?.blockstudio?.disabled?.includes(id);

      setAttributes({
        ...attributes,
        blockstudio: {
          ...attributes.blockstudio,
          disabled: disable
            ? [id, ...(attributes?.blockstudio?.disabled ?? [])]
            : attributes?.blockstudio?.disabled?.filter(
                (e: string) => e !== id,
              ),
        },
      });
    };

    const sort: BlockstudioFieldsRepeaterSort = (order, id) => {
      const key = `blockstudio.attributes.${id}`;
      const newAttributes = JSON.parse(JSON.stringify(attributes));
      const normalizedOrder = (Array.isArray(order) ? order : [order]).map(
        Number,
      );
      const values = ((result(newAttributes, key) || []) as Any[]).map(
        (e: Any, index: number) => {
          return {
            ...e,
            __BLOCKSTUDIO_INDEX: index,
          };
        },
      );
      const sortedValues = values.sort(
        (a, b) =>
          normalizedOrder.indexOf(
            (
              a as unknown as {
                __BLOCKSTUDIO_INDEX: number;
              }
            ).__BLOCKSTUDIO_INDEX,
          ) -
          normalizedOrder.indexOf(
            (
              b as unknown as {
                __BLOCKSTUDIO_INDEX: number;
              }
            ).__BLOCKSTUDIO_INDEX,
          ),
      );

      set(
        newAttributes,
        key,
        sortedValues.map((obj) => ({
          ...obj,
          __BLOCKSTUDIO_INDEX: undefined,
        })),
      );

      setRepeater(newAttributes, getRepeaterKey(id));
    };

    const add: BlockstudioFieldsRepeaterAddRemove = (id) => {
      isDeleting.current = false;
      const key = `blockstudio.attributes.${id}`;
      const newAttributes = JSON.parse(JSON.stringify(attributes));
      const values = result(
        newAttributes,
        key,
      ) as BlockstudioBlock['blockstudio']['attributes'];

      const obj = getRepeaterRowDefaults(transformed.attributes);

      set(newAttributes, key, [...(values || []), obj]);
      setRepeater(newAttributes, getRepeaterKey(id));
    };

    const remove: BlockstudioFieldsRepeaterAddRemove = (id) => {
      isDeleting.current = true;
      const key = `blockstudio.attributes.${id}`;
      const newAttributes = JSON.parse(JSON.stringify(attributes));
      unset(newAttributes, key);

      const outerRepeater = key.replace(/\[\d+\]$/, '');

      const filteredAttributes = (
        (result(newAttributes, outerRepeater) || []) as Any[]
      ).filter((e: Any) => e);

      set(newAttributes, outerRepeater, filteredAttributes);

      if (filteredAttributes.length === 0) {
        set(newAttributes, outerRepeater, false);
      }

      setRepeater(newAttributes, getRepeaterKey(id));
    };

    const duplicate: BlockstudioFieldsRepeaterAddRemove = (id) => {
      const key = `blockstudio.attributes.${id}`;
      const newAttributes = cloneDeep(attributes);
      const attributeToDuplicate = get(newAttributes, key);
      const duplicatedAttribute = cloneDeep(attributeToDuplicate);
      const outerRepeater = key.replace(/\[\d+\]$/, '');
      const repeaterAttributes = (result(newAttributes, outerRepeater) ||
        []) as Any[];
      const attributeIndex = repeaterAttributes.findIndex(
        (attr: Any) => attr.id === id,
      );
      repeaterAttributes.splice(attributeIndex + 1, 0, duplicatedAttribute);
      set(newAttributes, outerRepeater, repeaterAttributes);
      const repeaterKey = getRepeaterKey(id);
      setRepeater(newAttributes, repeaterKey);
    };

    const allProps = {
      ...props,
      value: v,
      onChange: (value: string) => change(value),
    } as Any;

    const textProps = () => {
      const { min: _min, max: _max, ...rest } = allProps;

      return rest;
    };

    const optionSetter = () => {
      const transform = transformedOptions?.map((e: Any) => {
        return {
          value: getOptionValue(e),
          label: getOptionLabel(e),
          disabled: e?.disabled || false,
          innerBlocks: e?.innerBlocks || false,
        };
      });

      return {
        options:
          item.type === 'select' && item?.allowNull
            ? [...[{ value: '', label: item?.allowNull || '' }], ...transform]
            : transform,
      };
    };

    const optionProps = () => {
      return {
        ...allProps,
        ...optionSetter(),
      };
    };

    if (portal && item.type === 'code') {
      return (
        <CodeAssets
          {...textProps()}
          {...{ clientId, extensions, repeaterId }}
          properties={props}
          item={item}
          inRepeater={repeaterId !== ''}
        />
      );
    }
    if (extensions && portal) {
      return null;
    }

    const ActionsWrapper = item.type === 'code' ? CodeActions : null;
    const customField = getFieldType(item.type);
    const CustomField = customField?.component;

    const controlContent = (existingActions?: LabelAction[]) => {
      const isDisabled = attributes.blockstudio?.disabled?.includes(
        item.id ?? '',
      );

      const switchAction: LabelAction[] =
        item?.switch === true && repeaterId === ''
          ? [
              {
                icon: isDisabled ? unseen : seen,
                onClick: () => disable(item.id ?? ''),
                label: isDisabled ? 'Enable field' : 'Disable field',
              },
            ]
          : [];

      const actions = [...(existingActions || []), ...switchAction];

      return (
        <Control
          active={!isDisabled}
          actions={actions.length > 0 ? actions : undefined}
          className={`blockstudio-fields__field blockstudio-fields__field--${sanitizeFieldTypeClassName(item.type)}`}
          enabled={false}
          help={item.help}
          inRepeater={repeaterId !== ''}
          isRepeater={item.type === 'repeater'}
          label={item.label}
          name={item.id}
          description={item.description}
          onClick={() => disable(item.id ?? '')}
          remove={() => remove(repeaterId)}
          type={item.type}
        >
          {item.type === 'text' ? (
            <Text {...textProps()} properties={props} />
          ) : item.type === 'textarea' ? (
            <Textarea {...textProps()} properties={props} />
          ) : item.type === 'number' ? (
            <NumberField {...allProps} />
          ) : item.type === 'unit' ? (
            <Unit {...allProps} />
          ) : item.type === 'toggle' ? (
            <Toggle {...allProps} checked={v} />
          ) : item.type === 'range' ? (
            <Range {...allProps} />
          ) : item.type === 'select' ? (
            <Select
              {...{
                ...optionProps(),
                attributes,
                change,
                disable,
                item,
                v,
              }}
              value={
                val ??
                (typeof v === 'string' || typeof v === 'number' ? v : undefined)
              }
              inRepeater={repeaterId !== ''}
            />
          ) : item.type === 'checkbox' ? (
            <Checkbox {...{ ...optionSetter(), item, change, v }} />
          ) : item.type === 'radio' ? (
            <Radio {...{ ...props, ...optionSetter(), item, val, change }} />
          ) : // @ts-ignore
          item.type === 'token' ? (
            <Token {...{ ...allProps, item, transformedOptions }} />
          ) : item.type === 'color' ? (
            <Color {...{ ...allProps, item, transformedOptions }} value={val} />
          ) : item.type === 'gradient' ? (
            <Gradient
              {...{ ...allProps, item, transformedOptions }}
              value={val}
            />
          ) : item.type === 'files' ? (
            <Files
              {...{
                ...props,
                attributes,
                change,
                config,
                disable,
                item,
                repeaterId,
                transformed,
                v,
              }}
              inRepeater={repeaterId !== ''}
            />
          ) : item.type === 'date' ? (
            <Date {...{ item, v, change }} />
          ) : item.type === 'datetime' ? (
            <Datetime {...{ ...props, item, v, change }} />
          ) : item.type === 'link' ? (
            <Base>
              <Link {...{ ...props, item, change }} value={v} />
            </Base>
          ) : item.type === 'html-tag' ? (
            <HtmlTag {...{ item, v, change }} />
          ) : item.type === 'icon' ? (
            <Icon {...({ item, change } as Any)} value={v} />
          ) : item.type === 'repeater' ? (
            <Repeater
              {...{
                add,
                attributes,
                block,
                duplicate,
                element,
                item,
                remove,
                sort,
                transformed,
                v,
              }}
              id={repeaterId}
              context={repeaterId === ''}
            />
          ) : item.type === 'wysiwyg' ? (
            <WYSIWYG {...textProps()} properties={props} item={item} />
          ) : item.type === 'code' ? (
            <Code
              {...textProps()}
              {...{ clientId, extensions, repeaterId }}
              item={item}
              inRepeater={repeaterId !== ''}
            />
          ) : item.type === 'classes' ? (
            <Classes
              {...{ attributes, setAttributes, clientId }}
              attributeId={item.id}
              keyName={`${key}${item.id}`}
              label=""
              tailwind={item.tailwind}
              value={v || ''}
            />
          ) : item.type === 'attributes' ? (
            <Attributes
              {...{ attributes, setAttributes }}
              keyName={`${key}${item.id}`}
              link={item.link ?? false}
              media={item.media ?? false}
            />
          ) : CustomField ? (
            <CustomField
              {...props}
              type={item.type}
              id={item.id}
              field={item}
              value={v}
              defaultValue={item.default}
              onChange={(value) => change(value, true)}
              attributes={attributes}
              block={block}
              clientId={clientId}
              inRepeater={repeaterId !== ''}
              repeaterId={repeaterId}
              disabled={!!isDisabled}
            />
          ) : isCustomFieldTypeName(item.type) ? (
            <Base>
              <div className="blockstudio-fields__custom-missing">
                Custom field type <code>{item.type}</code> is not registered.
              </div>
            </Base>
          ) : null}
        </Control>
      );
    };

    if (ActionsWrapper) {
      return (
        <ActionsWrapper item={item}>
          {({ actions }) => controlContent(actions)}
        </ActionsWrapper>
      );
    }

    return controlContent();
  };

  return (
    <>
      {!portal && <Styles />}
      <div
        className={`blockstudio-fields blockstudios-space`}
        css={css({
          background: '#fff',
          '.components-panel__body:empty': {
            display: 'none',
          },
        })}
      >
        {block.blockstudio?.attributes?.map(
          (item: BlockstudioAttribute, index: number) => {
            if (!isAllowedToRender(item, attributes, false, defaults))
              return false;
            if (item.type === 'tabs' && index !== 0) return null;

            return (
              <El
                key={`field-${index}`}
                {...{ item, element, attributes, block, defaults, portal }}
              />
            );
          },
        )}
      </div>
    </>
  );
};
