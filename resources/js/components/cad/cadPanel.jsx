import { DraftingCompass } from 'lucide-react';

import { cadDeadline, cadStatus, formatConsumption } from '@/components/cad/cadOptions';
import { StagePill, localDate } from '@/components/ieTechnical/ieTechnicalOptions';
import { Panel } from '@/components/layout/page';
import { formatOrderDate } from '@/components/order/orderOptions';
import { Fact } from '@/components/order/orderSidePanel';

/**
 * For the side panel of another department's form: the order at CAD, as on
 * the CAD sheet. `requestedOn` is the day CAD was asked (the day the order
 * was created, side by side with the other departments), `ie` what IE
 * entered (it holds CAD's deadline), `cad` CAD's entry (null without one),
 * as OrderSidePanel::details, ::ieTechnical and ::cad send them.
 */
export default function CadPanel({ ie, cad, requestedOn = null }) {
    const deadline = cadDeadline({ cad_requested_on: requestedOn, cad_deadline_days: ie?.cad_deadline_days, cad_entry: cad });

    return (
        <Panel icon={DraftingCompass} title="CAD (Fab Cons)" description="The fabric consumption per piece from CAD.">
            {requestedOn || cad ? (
                <dl className="grid grid-cols-2 gap-x-4 gap-y-4 border-t border-slate-100 p-6 text-sm">
                    <Fact label="Request to CAD">{requestedOn ? formatOrderDate(requestedOn) : '—'}</Fact>
                    <Fact label="Receive From CAD">
                        {cad?.completed_at ? formatOrderDate(localDate(cad.completed_at)) : <span className="font-normal text-slate-500">Not yet</span>}
                    </Fact>
                    <Fact label="Delay or Advance">
                        {deadline ? (
                            <>
                                <StagePill status={deadline.status} />
                                <span className="mt-1 block text-xs font-normal text-slate-500">
                                    {deadline.days} day{deadline.days === 1 ? '' : 's'} deadline
                                </span>
                            </>
                        ) : (
                            '—'
                        )}
                    </Fact>
                    <Fact label="Fabric Consumption">
                        {cadStatus(cad) === 'complete' ? formatConsumption(cad.fabric_consumption, cad.fabric_consumption_unit) : '—'}
                    </Fact>
                </dl>
            ) : (
                <p className="border-t border-slate-100 p-6 text-sm text-slate-500">Nothing from CAD yet.</p>
            )}
        </Panel>
    );
}
