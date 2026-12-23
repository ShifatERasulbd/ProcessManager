import { Gauge } from 'lucide-react';

import { StagePill, formatCm, formatSmv, stageStatus } from '@/components/ieTechnical/ieTechnicalOptions';
import { Panel } from '@/components/layout/page';
import { formatOrderDate } from '@/components/order/orderOptions';
import { Fact } from '@/components/order/orderSidePanel';

const days = (value) => `${value} day${Number(value) === 1 ? '' : 's'}`;
const date = (value) => (value ? formatOrderDate(value) : '—');

/**
 * For the side panel of a later department's form: what IE & Technical
 * entered for the order (`ie`, as OrderSidePanel::ieTechnical sends it; null
 * without a record).
 */
export default function IePanel({ ie }) {
    return (
        <Panel icon={Gauge} title="IE Technical" description="The SMV & CM from IE, and their authorization.">
            {ie ? (
                <dl className="grid grid-cols-2 gap-x-4 gap-y-4 border-t border-slate-100 p-6 text-sm">
                    <Fact label="Requested from IE">{date(ie.ie_request_date)}</Fact>
                    <Fact label="Received from IE">{date(ie.ie_receive_date)}</Fact>
                    <Fact label="SMV">{formatSmv(ie.smv)}</Fact>
                    <Fact label="CM">{formatCm(ie.cm)}</Fact>
                    <Fact label="IE Deadline">
                        <span className="block">{days(ie.ie_deadline_days)}</span>
                        <span className="mt-1 block">
                            <StagePill status={stageStatus(ie.ie_request_date, ie.ie_receive_date, ie.ie_deadline_days)} />
                        </span>
                    </Fact>
                    <Fact label="Authorized">
                        {ie.authorized_on ? (
                            <>
                                {date(ie.authorized_on)}
                                {ie.authorized_by && <span className="block text-xs font-normal text-slate-500">by {ie.authorized_by}</span>}
                            </>
                        ) : (
                            <span className="text-red-600">Not authorized</span>
                        )}
                    </Fact>
                </dl>
            ) : (
                <p className="border-t border-slate-100 p-6 text-sm text-slate-500">IE has not entered anything for this order.</p>
            )}
        </Panel>
    );
}
