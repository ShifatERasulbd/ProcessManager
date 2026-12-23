<?php

namespace App\Support;

use App\Models\Order;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * What the IE Technical, CAD and Sample forms show beside them: the order as
 * the merchandiser entered it, with its files, what the other departments
 * have given for it so far (they work side by side from the day the order is
 * created), and what was saved on the page's own record for the order before
 * (from the activity log).
 */
class OrderSidePanel
{
    /**
     * The order as the merchandiser entered it, and `requested_on`, the day
     * every department was asked for its part (Order::requestedOn), and whether
     * each department has done its part (`ie_authorized`, `cad_complete`,
     * `sample_submitted`): the panel shows the page's own as its status. Each file
     * opens at "{$filesUrl}/{id}": a route of the page itself, so whoever may
     * use the page may open them.
     */
    public static function details(Order $order, string $filesUrl): array
    {
        $order->loadMissing([
            'buyingOffice:id,name',
            'customer:id,name',
            'creator:id,name',
            'attachments:id,order_id,type,original_name,mime_type,size,created_at',
        ]);
        $order->loadExists(Order::departmentsDoneExists());

        return [
            'id' => $order->id,
            'buying_office' => $order->buyingOffice?->name,
            'customer' => $order->customer?->name,
            'style' => $order->style,
            'item_name' => $order->item_name,
            'order_qty' => $order->order_qty,
            'dev_sample_qty' => $order->dev_sample_qty,
            'color' => $order->color,
            'size' => $order->size,
            'composition' => $order->composition,
            'item_received' => $order->item_received ?? [],
            'inquiry_date' => $order->inquiry_date?->format('Y-m-d'),
            'costing_requested_date' => $order->costing_requested_date?->format('Y-m-d'),
            'approval' => $order->approval,
            'ie_authorized' => (bool) $order->ie_authorized,
            'cad_complete' => (bool) $order->cad_complete,
            'sample_submitted' => (bool) $order->sample_submitted,
            'creator' => $order->creator?->name,
            'created_at' => $order->created_at,
            'requested_on' => $order->requestedOn(),
            'attachments' => $order->attachments->map(fn ($file) => [
                'id' => $file->id,
                'type' => $file->type,
                'original_name' => $file->original_name,
                'size' => $file->size,
                'is_image' => $file->is_image,
                'url' => "{$filesUrl}/{$file->id}",
            ])->values()->all(),
        ];
    }

    /**
     * What IE & Technical entered for the order, with CAD's deadline (counted,
     * like IE's, from the day the order was created); null without a record.
     */
    public static function ieTechnical(Order $order): ?array
    {
        $order->loadMissing('ieTechnical.authorizer:id,name');
        $ie = $order->ieTechnical;
        if ($ie === null) {
            return null;
        }

        return [
            'ie_request_date' => $ie->ie_request_date?->format('Y-m-d'),
            'ie_deadline_days' => $ie->ieDeadlineDays(),
            'ie_receive_date' => $ie->ie_receive_date?->format('Y-m-d'),
            'smv' => $ie->smv,
            'cm' => $ie->cm,
            'authorized_on' => $ie->authorized_on?->format('Y-m-d'),
            'authorized_by' => $ie->authorized_on !== null ? $ie->authorizer?->name : null,
            'cad_deadline_days' => $ie->cadDeadlineDays(),
        ];
    }

    /**
     * What CAD gave for the order: its fabric consumption per piece and when
     * it came in (completed_at); null without a CAD entry.
     */
    public static function cad(Order $order): ?array
    {
        $order->loadMissing('cadEntry');
        $entry = $order->cadEntry;

        return $entry === null ? null : [
            'id' => $entry->id,
            'fabric_consumption' => $entry->fabric_consumption,
            'fabric_consumption_unit' => $entry->fabric_consumption_unit,
            'completed_at' => $entry->completed_at,
        ];
    }

    /**
     * The record's changes, newest first (the last $limit), from the activity
     * log: [{ at, by, event, changes: [{ field, old, new }] }]; [] without a
     * record. $present(field, value) gives a value as shown (a name for an
     * id, say). The fields in $hidden are left out, and so are values that
     * did not change and entries left with no change.
     *
     * @param  list<string>  $hidden
     * @param  (Closure(string, mixed): mixed)|null  $present
     */
    public static function history(?Model $record, array $hidden = [], ?Closure $present = null, int $limit = 20): array
    {
        if ($record === null) {
            return [];
        }

        $present ??= fn (string $field, mixed $value) => $value;

        return $record->activities()
            ->with('causer:id,name')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(function ($activity) use ($hidden, $present) {
                $new = $activity->properties['attributes'] ?? [];
                $old = $activity->properties['old'] ?? [];

                return [
                    'at' => $activity->created_at,
                    'by' => $activity->causer?->name,
                    'event' => $activity->event ?? $activity->description,
                    'changes' => collect($new)
                        ->except($hidden)
                        ->map(fn ($value, $field) => [
                            'field' => $field,
                            'old' => $present($field, $old[$field] ?? null),
                            'new' => $present($field, $value),
                        ])
                        ->reject(fn ($change) => $change['old'] === $change['new'])
                        ->values()
                        ->all(),
                ];
            })
            ->reject(fn ($entry) => $entry['changes'] === [])
            ->values()
            ->all();
    }
}
