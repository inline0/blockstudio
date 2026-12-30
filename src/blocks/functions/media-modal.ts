import { throttle } from 'lodash-es';
import { applyMediaLimits } from '@/blocks/utils/apply-media-limits';

export const mediaModal = () => {
  new MutationObserver(throttle(() => applyMediaLimits(document), 500)).observe(
    document.documentElement,
    {
      childList: true,
      subtree: true,
      attributes: true,
    },
  );
};
