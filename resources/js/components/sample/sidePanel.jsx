import { ClipboardList } from 'lucide-react';

import { InlineAlert, LoadingState, Panel } from '@/components/layout/page';
import OrderSidePanel from '@/components/order/orderSidePanel';
import { SAMPLE_HISTORY_FIELDS } from '@/components/sample/sampleOptions';

/**
 * Beside the sample add and edit forms: for the order picked in them
 * (`orderId`), the order and its files, and what was saved on its sample
 * entry before. `context`, `isLoading`
 * and `error` come from useSampleOrderContext.
 */
export default function SampleSidePanel({ orderId, context, isLoading = false, error = '' }) {
    if (!orderId) {
        return (
            <Panel icon={ClipboardList} title="Order Details" description="Of the order this entry is for.">
                <p className="border-t border-slate-100 p-6 text-sm text-slate-500">
                    Pick an order to see its details, its files and the sample data saved before.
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
        <OrderSidePanel department="sample" details={context.order_details} history={context.history} fields={SAMPLE_HISTORY_FIELDS} />
    );
}
