import { ClipboardList } from 'lucide-react';

import { InlineAlert, LoadingState, Panel } from '@/components/layout/page';
import OrderSidePanel from '@/components/order/orderSidePanel';

/**
 * Beside the CAD add and edit forms: for the order picked in them
 * (`orderId`), the order and its files. CAD's own dates and deadline are in
 * the form. `context`, `isLoading` and `error` come from
 * useCadOrderContext.
 */
export default function CadSidePanel({ orderId, context, isLoading = false, error = '' }) {
    if (!orderId) {
        return (
            <Panel icon={ClipboardList} title="Order Details" description="Of the order this entry is for.">
                <p className="border-t border-slate-100 p-6 text-sm text-slate-500">
                    Pick an order to see its details and its files.
                </p>
            </Panel>
        );
    }

    if (isLoading) {
        return <LoadingState label="Loading the order..." />;
    }

    if (error || !context) {
        return <InlineAlert tone="red">{error || 'Failed to load the order.'}</InlineAlert>;
    }

    return (
        <OrderSidePanel department="cad" details={context.order_details} />
    );
}
