import { Draggable } from '@hello-pangea/dnd';
import {
  Button,
  __experimentalConfirmDialog as ConfirmDialog,
} from '@wordpress/components';
import {
  Fragment,
  createContext,
  useContext,
  useEffect,
  useRef,
  useState,
} from '@wordpress/element';
import { closeSmall, chevronDown, create } from '@wordpress/icons';
import { result } from 'lodash-es';
import type { MouseEvent } from 'react';
import { Base } from '@/blocks/components/base';
import { List } from '@/blocks/components/list';
import { getRowFields, getRowValues } from '@/blocks/utils/get-row-values';
import { isAllowedToRender } from '@/blocks/utils/is-allowed-to-render';
import {
  readRepeaterState,
  writeRepeaterState,
} from '@/blocks/utils/repeater-state';
import { BlockstudioAttribute } from '@/types/block';
import {
  Any,
  BlockstudioBlock,
  BlockstudioBlockAttributes,
  BlockstudioFieldsElement,
  BlockstudioFieldsListMove,
  BlockstudioFieldsRepeaterAddRemove,
  BlockstudioFieldsRepeaterSort,
} from '@/types/types';
import { __ } from '@/utils/__';
import { css } from '@/utils/css';

const border = '1px dashed #b9b9b9';
const postId = window.blockstudioAdmin?.postId;

const RepeaterRegistryContext = createContext<Record<string, string[]> | null>(
  null,
);

const getItemStyle = (
  isDragging: boolean,
  draggableStyle: object,
  index: number,
) => ({
  userSelect: 'none',
  margin: `0 -16px`,
  marginTop: index !== 0 && '-1px',
  padding: '16px 16px 16px 16px',
  background: '#fff',
  border,
  borderRight: 'none',
  boxShadow: isDragging ? '0 2px 8px 0 rgba(0,0,0,0.25)' : '',
  height: 'max-content',
  ...draggableStyle,
});

const DragElement = ({
  attributes,
  block,
  draggableId,
  duplicate,
  element,
  getId,
  group,
  index,
  innerId,
  item,
  length,
  moveDown,
  moveUp,
  remove,
  startMinimized,
  transformed,
}: {
  attributes: BlockstudioBlockAttributes;
  block: BlockstudioBlock;
  draggableId: string;
  duplicate: BlockstudioFieldsRepeaterAddRemove;
  element: BlockstudioFieldsElement;
  getId: (index: number) => string;
  group: string[];
  index: number;
  innerId: string;
  item: Any;
  length: number;
  moveDown?: BlockstudioFieldsListMove;
  moveUp?: BlockstudioFieldsListMove;
  remove: BlockstudioFieldsRepeaterAddRemove;
  startMinimized: boolean;
  transformed: BlockstudioBlock['blockstudio'];
}) => {
  const rowValues = getRowValues(
    getRowFields(block.attributes as Any, draggableId),
    result(attributes, `blockstudio.attributes.${draggableId}`),
  );
  let textMinimized = __('Repeater element') as string;

  if (typeof item?.textMinimized === 'string') {
    textMinimized = item.textMinimized;
  }

  if (item?.textMinimized?.id) {
    let minimizedValue = rowValues[item.textMinimized.id] as Any;

    if (minimizedValue && typeof minimizedValue === 'object') {
      const defaultKeys: Record<string, string> = {
        link: 'title',
        icon: 'icon',
        color: 'value',
        gradient: 'value',
      };

      const fieldType = item.attributes?.find(
        (a: Any) => a.id === item.textMinimized.id,
      )?.type;

      const key = item.textMinimized.key || defaultKeys[fieldType] || '';

      if (key) {
        minimizedValue = minimizedValue[key];
      }
    }

    textMinimized = `${item?.textMinimized?.prefix || ''}${
      minimizedValue || item?.textMinimized?.fallback || textMinimized
    }${item?.textMinimized?.suffix || ''}`;
  }

  // The storage lists the rows that differ from the default of their
  // repeater: minimized rows, or expanded rows when the repeater sets minimized.
  const storageKey = item?.minimized
    ? 'blockstudioRepeaterExpanded'
    : 'blockstudioRepeater';
  const id = `${postId}-${block.name}-${getId(index)}`;
  const [isHover, setIsHover] = useState(false);
  const [isRemoveOpen, setIsRemoveOpen] = useState(false);
  const removeTrigger = useRef<HTMLButtonElement | null>(null);
  const returnRemoveFocus = useRef(false);
  const [isMinimized, setIsMinimized] = useState(() => {
    const storage = readRepeaterState(storageKey);
    return item?.minimized
      ? startMinimized && !storage.includes(id)
      : storage.includes(id);
  });

  useEffect(() => {
    if (isRemoveOpen || !returnRemoveFocus.current) return;

    // Inspector clicks can leave focus in the canvas or inserter. Restore
    // the actual trigger after the modal has unmounted.
    returnRemoveFocus.current = false;
    removeTrigger.current?.focus({ preventScroll: true });
  }, [isRemoveOpen]);

  const repeaterId = draggableId
    .replaceAll('[', '')
    .replaceAll(']', '')
    .replaceAll('.', '');

  const rowBlockAttributes = {
    blockstudio: { attributes: rowValues },
  } as unknown as BlockstudioBlockAttributes;

  const renderGroup = (item: Any, index: number) => {
    if (!isAllowedToRender(item, rowBlockAttributes, attributes)) {
      return null;
    }

    const transformedAttributes = (transformed?.attributes || []) as Any[];
    const groupAttributes = item?.attributes || [];
    const getGroupTransform = (
      itemInner: BlockstudioAttribute,
      childIndex: number,
      fallback?: Any,
    ) => {
      if (itemInner?.id) {
        return (
          transformedAttributes.find(
            (attribute: BlockstudioAttribute) => attribute.id === itemInner.id,
          ) ||
          fallback ||
          transformedAttributes[childIndex]
        );
      }

      return fallback || transformedAttributes[childIndex];
    };
    const renderGroupAttribute = (
      itemInner: BlockstudioAttribute,
      childIndex: number,
      transform: Any,
    ) => {
      const itemInnerProps = { ...itemInner };

      if (itemInnerProps.type === 'group') {
        if (itemInnerProps.id || !itemInnerProps.attributes?.length) {
          return null;
        }

        if (
          !isAllowedToRender(itemInnerProps, rowBlockAttributes, attributes)
        ) {
          return null;
        }

        return (
          <div
            key={`${draggableId}.group.${index}.${childIndex}`}
            style={itemInnerProps.style}
            className={`blockstudio-space${
              itemInnerProps.class ? ` ${itemInnerProps.class}` : ''
            } `}
          >
            {itemInnerProps.attributes.map((nestedItem, nestedIndex) =>
              renderGroupAttribute(
                nestedItem as unknown as BlockstudioAttribute,
                nestedIndex,
                getGroupTransform(
                  nestedItem as unknown as BlockstudioAttribute,
                  nestedIndex,
                  transform?.attributes?.[nestedIndex],
                ),
              ),
            )}
          </div>
        );
      }

      if (item?.id && itemInnerProps.id) {
        itemInnerProps.id = `${item.id}_${itemInnerProps.id}`;
      }

      if (!isAllowedToRender(itemInnerProps, rowBlockAttributes, attributes)) {
        return null;
      }

      return (
        <Fragment key={`${draggableId}.${itemInnerProps.id}`}>
          {element(
            itemInnerProps,
            `${draggableId}.${itemInnerProps.id}`,
            (transform || itemInnerProps) as unknown as boolean,
          )}
        </Fragment>
      );
    };

    return (
      <Base
        key={`${draggableId}.group.${index}`}
        className="blockstudio-fields__field blockstudio-fields__field--group"
      >
        <div
          style={item.style}
          className={`blockstudio-space${item.class ? ` ${item.class}` : ''} `}
        >
          {groupAttributes.map(
            (itemInner: BlockstudioAttribute, childIndex: number) => {
              return renderGroupAttribute(
                itemInner,
                childIndex,
                getGroupTransform(itemInner, childIndex),
              );
            },
          )}
        </div>
      </Base>
    );
  };

  const getTransformedAttribute = (item: Any, index: number) => {
    const transformedAttributes = transformed?.attributes || [];

    if (item?.id) {
      return (
        transformedAttributes.find(
          (attribute: BlockstudioAttribute) => attribute.id === item.id,
        ) || transformedAttributes[index]
      );
    }

    return transformedAttributes[index];
  };

  return (
    <>
      <Draggable
        draggableId={draggableId}
        index={index}
        isDragDisabled={length === 1}
      >
        {(provided, snapshot) => (
          <div
            ref={provided.innerRef}
            {...provided.draggableProps}
            {...provided.dragHandleProps}
            id={repeaterId}
            style={{
              ...{ position: 'relative' },
              ...(getItemStyle(
                snapshot.isDragging,
                provided.draggableProps.style || {},
                index,
              ) as { [key: string]: string }),
            }}
            css={css({
              '&:hover > div, &:focus > div, &:focus-within > div': {
                opacity: 1,
              },
              '&:focus': {
                borderColor: 'var(--wp-admin-theme-color)',
                zIndex: 10,
              },
            })}
            className={`blockstudio-space blockstudio-repeater__item blockstudio-repeater__item--${
              index + 1
            }`}
            onMouseEnter={() => setIsHover(true)}
            onMouseLeave={() => setIsHover(false)}
            onFocus={() => setIsHover(true)}
            onBlur={() => setIsHover(false)}
            onKeyDown={(e) => {
              // Portal events must not reorder an ancestor repeater row.
              if (!e.currentTarget.contains(e.target as Node)) return;

              if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
                e.preventDefault();
                e.stopPropagation();
              }
              if (e.key === 'ArrowUp') moveUp?.(index, innerId, repeaterId);
              if (e.key === 'ArrowDown') moveDown?.(index, innerId, repeaterId);
            }}
          >
            <div
              css={css({
                position: 'absolute',
                right: '1px',
                top: 0,
                opacity: 0,
                display: snapshot.isDragging && !isHover ? 'none' : 'flex',
                borderBottom: border,
              })}
            >
              {[
                {
                  icon: chevronDown,
                  className: 'blockstudio-repeater__minimize',
                  /* translators: %d: number of the repeater row. */
                  label: isMinimized
                    ? __('Expand row %d')
                    : __('Collapse row %d'),
                  expanded: !isMinimized,
                  onClick: () => {
                    const next = !isMinimized;
                    writeRepeaterState(storageKey, id, next, !!item?.minimized);
                    setIsMinimized(next);
                  },
                  reverse: isMinimized,
                  condition: true,
                },
                {
                  icon: create,
                  className: 'blockstudio-repeater__duplicate',
                  /* translators: %d: number of the repeater row. */
                  label: __('Duplicate row %d'),
                  onClick: () => {
                    duplicate(getId(index));
                  },
                  condition: item.max ? length <= item.max : true,
                },
                {
                  icon: closeSmall,
                  className: 'blockstudio-repeater__remove',
                  /* translators: %d: number of the repeater row. */
                  label: __('Remove row %d'),
                  onClick: (event: MouseEvent<HTMLButtonElement>) => {
                    if (item?.textRemove === false) {
                      remove(getId(index));
                      return;
                    }

                    removeTrigger.current = event.currentTarget;
                    setIsRemoveOpen(true);
                  },
                  condition: item?.min ? item.min < length : true,
                },
              ]
                .filter((e) => e.condition)
                .map((control) => {
                  // A native button keeps Space from starting a keyboard drag of
                  // the row, because the drag sensor ignores interactive elements.
                  return (
                    <Button
                      key={control.className}
                      className={control.className}
                      icon={control.icon}
                      label={control.label.replace('%d', String(index + 1))}
                      aria-expanded={control.expanded}
                      size="small"
                      onClick={control.onClick}
                      css={css({
                        width: '24px',
                        minWidth: '24px',
                        height: '24px',
                        padding: 0,
                        border: 0,
                        borderLeft: border,
                        borderRadius: 0,
                        // Core buttons turn the accent color with aria-expanded.
                        color: 'inherit',
                        zIndex: 50,

                        '&:hover, &:focus': {
                          color: 'var(--wp-admin-theme-color)',
                        },

                        '& svg': {
                          transform: control.reverse
                            ? 'rotate(180deg)'
                            : undefined,
                          position: 'relative',
                          top: control.reverse ? '1px' : undefined,
                        },
                      })}
                    />
                  );
                })}
            </div>
            <div
              css={css({
                display: isMinimized ? 'none' : 'contents',
              })}
            >
              {group.map((e: Any, index: number) => {
                const transformedAttribute = getTransformedAttribute(e, index);

                if (e.options || transformedAttribute?.options) {
                  e = {
                    ...e,
                    options: transformedAttribute?.options || e.options,
                  };
                }

                if (e.type === 'group') {
                  return renderGroup(e, index);
                }

                return (
                  <Fragment key={`${draggableId}.${e.id}`}>
                    {element(
                      e,
                      `${draggableId}.${e.id}`,
                      transformedAttribute as unknown as boolean,
                    )}
                  </Fragment>
                );
              })}
            </div>
            <div
              css={css({
                display: !isMinimized ? 'none' : 'contents',
              })}
            >
              {textMinimized.replace('{index}', String(index + 1))}
            </div>
          </div>
        )}
      </Draggable>
      {isRemoveOpen && (
        <ConfirmDialog
          contentLabel={__('Remove row %d').replace('%d', String(index + 1))}
          confirmButtonText={__('Delete')}
          onCancel={() => {
            returnRemoveFocus.current = true;
            setIsRemoveOpen(false);
          }}
          onConfirm={() => {
            setIsRemoveOpen(false);
            remove(getId(index));
          }}
        >
          {typeof item?.textRemove === 'string' && item.textRemove
            ? __(item.textRemove, true)
            : __('Do you want to delete this row?')}
        </ConfirmDialog>
      )}
    </>
  );
};

export const Repeater = ({
  add,
  attributes,
  block,
  context,
  duplicate,
  element,
  id,
  item,
  remove,
  sort,
  transformed,
  v,
}: {
  add: BlockstudioFieldsRepeaterAddRemove;
  attributes: BlockstudioBlockAttributes;
  block: BlockstudioBlock;
  context: boolean;
  duplicate: BlockstudioFieldsRepeaterAddRemove;
  element: BlockstudioFieldsElement;
  id: string;
  item: BlockstudioAttribute;
  remove: BlockstudioFieldsRepeaterAddRemove;
  sort: BlockstudioFieldsRepeaterSort;
  transformed: BlockstudioBlock['blockstudio'];
  v: string[];
}) => {
  const [groups, setGroups] = useState<Any[]>([]);
  // With minimized, the rows that exist when the field mounts start
  // collapsed; rows added afterwards start expanded so they can be filled in.
  const initialRows = useRef(v?.length ?? 0);
  if ((v?.length ?? 0) < initialRows.current) {
    initialRows.current = v?.length ?? 0;
  }
  const innerId = id === '' ? item.id : id;
  const listId = id || item.id || '';

  const parentRegistry = useContext(RepeaterRegistryContext);
  const ownRegistry = useRef<Record<string, string[]>>({});
  const registry = parentRegistry ?? ownRegistry.current;

  useEffect(() => {
    registry[listId] = groups as string[];
    return () => {
      delete registry[listId];
    };
  }, [groups, listId, registry]);

  useEffect(() => {
    if (v?.length) {
      createGroup();
    }
  }, [attributes]);

  const createGroup = () => {
    let newGroups: Any[] = [];
    const attributes = ((item.attributes || []) as Any[]).filter(
      (attribute) => attribute.type !== 'group' || !attribute.id,
    );

    v.forEach(() => {
      newGroups = [...newGroups, attributes];
    });
    setGroups(newGroups);
  };

  const getId = (index: number) => {
    return `${innerId}[${index}]`;
  };

  const ids = groups.map((_, index) => getId(index));

  return (
    <RepeaterRegistryContext.Provider value={registry}>
      <Base
        css={css({
          '& > div > .components-base-control__label': {
            marginBottom: '12px',
          },
        })}
      >
        <List
          {...{ ids, context }}
          repeaters={registry}
          id={listId}
          style={{
            marginLeft: '8px',
          }}
          onChange={(items, repeaterId: string) => sort(items, repeaterId)}
        >
          {({ moveUp, moveDown }) =>
            v &&
            groups
              .filter((e: Any) => e.type !== 'group')
              .map((group: Any, index: number) => {
                const draggableId = getId(index);
                return (
                  <DragElement
                    attributes={attributes}
                    block={block}
                    draggableId={draggableId}
                    duplicate={duplicate}
                    element={element}
                    getId={getId}
                    group={group}
                    index={index}
                    innerId={innerId ?? ''}
                    item={item}
                    length={
                      groups.filter((e: Any) => e.type !== 'group').length
                    }
                    moveDown={moveDown}
                    moveUp={moveUp}
                    remove={remove}
                    startMinimized={index < initialRows.current}
                    transformed={transformed as Any}
                    key={draggableId}
                  />
                );
              })
          }
        </List>
        <Button
          variant="secondary"
          onClick={() => add(innerId ?? '')}
          css={css({
            marginTop: '16px',
            marginLeft: '-4px',
          })}
          disabled={!!(item?.max && item.max <= v?.length)}
        >
          {item?.textButton ? __(item.textButton, true) : __('Add row')}
        </Button>
      </Base>
    </RepeaterRegistryContext.Provider>
  );
};
