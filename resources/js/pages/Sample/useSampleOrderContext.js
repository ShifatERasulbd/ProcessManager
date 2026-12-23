import { useOrderContext } from '@/hooks/use-order-context';

import { fetchSampleOrderContext } from './api';

/** What the side panel of the sample add and edit forms shows for the picked order (see fetchSampleOrderContext). */
export function useSampleOrderContext(orderId) {
    return useOrderContext(fetchSampleOrderContext, orderId);
}
