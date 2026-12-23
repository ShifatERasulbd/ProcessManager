import { useOrderContext } from '@/hooks/use-order-context';

import { fetchCadOrderContext } from './api';

/** What the side panel of the CAD add and edit forms shows for the picked order (see fetchCadOrderContext). */
export function useCadOrderContext(orderId) {
    return useOrderContext(fetchCadOrderContext, orderId, 'This order is not on the CAD sheet, or it was deleted.');
}
