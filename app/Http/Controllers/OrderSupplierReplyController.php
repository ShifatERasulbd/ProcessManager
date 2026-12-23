<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderSupplierReply;
use App\Services\SupplierReplies\ReplyImporter;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Inbox of the email-suppliers page: the emails that reached the company
 * mailbox, read by ReplyImporter (on a schedule, and when the page asks to
 * check). `replies` answer this order's supplier emails; `other` answer no
 * order email and show on every order's page.
 */
class OrderSupplierReplyController extends Controller
{
    /** How many of the emails with no order are listed. */
    private const OTHER_LIMIT = 200;

    public function index(Order $order): JsonResponse
    {
        return response()->json(['replies' => $this->list($order), 'other' => $this->other()]);
    }

    /**
     * Reads new replies from the mailbox, unless that was done in the last 30
     * seconds, then lists this order's. A mailbox error is reported with the
     * replies saved so far.
     */
    public function check(Order $order, ReplyImporter $importer): JsonResponse
    {
        $error = $importer->importIfDue();

        return response()->json(['replies' => $this->list($order), 'other' => $this->other(), 'error' => $error]);
    }

    public function read(Order $order, OrderSupplierReply $supplierReply): JsonResponse
    {
        $this->ensureShownOn($order, $supplierReply);

        if ($supplierReply->read_at === null) {
            $supplierReply->forceFill(['read_at' => now()])->save();
        }

        return response()->json(['reply' => $supplierReply->toMailArray()]);
    }

    /**
     * A file that came with a reply. It came from outside, so it is always
     * downloaded, never shown in the app's own pages.
     */
    public function attachment(Order $order, OrderSupplierReply $supplierReply, int $index): StreamedResponse
    {
        $this->ensureShownOn($order, $supplierReply);

        return $supplierReply->downloadAttachment($index);
    }

    /** This order's replies, newest first. */
    private function list(Order $order): array
    {
        return $order->supplierReplies()
            ->latest('received_at')
            ->latest('id')
            ->get()
            ->map(fn (OrderSupplierReply $reply) => $reply->toMailArray())
            ->all();
    }

    /** The newest emails that answer no order email. */
    private function other(): array
    {
        return OrderSupplierReply::query()
            ->whereNull('order_id')
            ->latest('received_at')
            ->latest('id')
            ->limit(self::OTHER_LIMIT)
            ->get()
            ->map(fn (OrderSupplierReply $reply) => $reply->toMailArray())
            ->all();
    }

    /** An email is reachable through its own order's page, or any page if it has no order. */
    private function ensureShownOn(Order $order, OrderSupplierReply $reply): void
    {
        abort_unless($reply->order_id === null || (int) $reply->order_id === (int) $order->id, 404);
    }
}
