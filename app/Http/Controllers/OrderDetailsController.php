<?php

namespace App\Http\Controllers;

use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\Sample;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Everything about one order, for its details page and the PDF printed from
 * it: the order and its files, the costing timeline and approval, its
 * sourcing (fabric mill, down and zipper suppliers and prices, FOB price), and its IE
 * Technical procedure, CAD entry and sample entry (for those who may see them). The
 * three departments are asked for their part the day the order is created, side by
 * side (Order::requestedOn). Emails with suppliers are on the Email page, not here.
 */
class OrderDetailsController extends Controller
{
    public function __invoke(Request $request, Order $order): JsonResponse
    {
        $order->load([
            'buyingOffice:id,name',
            'customer:id,name',
            'creator:id,name',
            'attachments:id,order_id,type,original_name,mime_type,size,created_at',
            'fabricMill:id,name',
            'downSupplier:id,name',
            'zipperSupplier:id,name',
        ]);
        // Whether each department is done: once all three are, a superior may approve it.
        $order->loadExists(Order::departmentsDoneExists());

        $canReadIeTechnical = $request->user()->can('read-ie-technical');
        $canReadCad = $request->user()->can('read-cad');
        // The merchant who created the order sees its sample too: it is emailed to them, and they may change it.
        $canReadSamples = $request->user()->can('read-samples') || (int) $order->created_by === (int) $request->user()->id;

        return response()->json([
            'order' => $order,
            'approved' => $this->approval($order),
            'can_read_ie_technical' => $canReadIeTechnical,
            'ie_technical' => $canReadIeTechnical
                ? $order->ieTechnical()->with(['authorizer:id,name', 'editor:id,name'])->first()
                : null,
            'ie_default_deadline_days' => IeTechnical::defaultDeadlineDays(),
            'can_read_cad' => $canReadCad,
            'cad_entry' => $canReadCad ? $order->cadEntry?->summary() : null,
            // CAD is asked for the fabric consumption the day the order is created; the days it has from then.
            'cad_requested_on' => $canReadCad ? $order->requestedOn() : null,
            'cad_deadline_days' => $canReadCad ? ($order->ieTechnical?->cadDeadlineDays() ?? IeTechnical::defaultCadDeadlineDays()) : null,
            'can_read_samples' => $canReadSamples,
            // The sample is asked for the same day; the days the sample department has from then.
            'sample_requested_on' => $canReadSamples ? $order->requestedOn() : null,
            'sample_deadline_days' => $canReadSamples ? Sample::deadlineDays() : null,
            'sample' => $canReadSamples && $order->sample
                ? [...$order->sample->setRelation('order', $order)->summary(), 'can_edit' => $order->sample->canBeChangedBy($request->user())]
                : null,
        ]);
    }

    /** When the order was approved and by whom, from the activity log; null while unapproved. */
    private function approval(Order $order): ?array
    {
        if ($order->approval !== Order::APPROVAL_APPROVED) {
            return null;
        }

        $activity = $order->activities()
            ->where('description', 'Order approved')
            ->with('causer:id,name')
            ->latest('id')
            ->first();

        return [
            'at' => $activity?->created_at,
            'by' => $activity?->causer?->only(['id', 'name']),
        ];
    }
}
