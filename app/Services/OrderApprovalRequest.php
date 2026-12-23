<?php

namespace App\Services;

use App\Mail\OrderApprovalMail;
use App\Models\ApprovalEmail;
use App\Models\Order;
use App\Models\User;
use App\Services\SupplierMail\SendAsUser;
use App\Support\OrderApprovalDetails;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Asks the superiors to approve an order, at the end of the process: when
 * its last part before approval is done (see sendIfReady). IE & Technical,
 * CAD and the sample department work side by side from the day the order is
 * created, and the merchandiser fills in the sourcing, usually last: so the
 * email goes when the sourcing is completed (OrderController::updateSourcing)
 * or, if the sourcing was complete first, when the last department finishes:
 * IE authorizing the SMV & CM (IeTechnicalController), CAD giving the fabric
 * consumption (CadEntryController) or the sample being submitted
 * (SampleController). The email carries everything about the order.
 * Every address in the Approval Email module gets an email of its own, so an
 * address the mail server rejects does not stop the others and approvers do
 * not see each other's addresses. It is from the user who finished last,
 * through their own mailbox (see SendAsUser).
 *
 * Delivery is best effort: their part has already been saved. Each accepted
 * message is logged with the Message-ID the mail server reported (search for
 * it in the receiving side's message trace when an approver says the email
 * never arrived); a failure is logged and reported back.
 */
class OrderApprovalRequest
{
    public const ROLE_APPROVER = 'approver';

    public function __construct(private SendAsUser $sendAs) {}

    /**
     * Asks for the approval if the order is ready for it now: every
     * department is done, its sourcing is complete and it is not approved yet
     * (see Order::isReadyForApproval). Called when a department has just
     * finished its part or the sourcing has just been completed, by the user
     * who did it. [] when it is not ready, as send() reports otherwise.
     *
     * @return list<array{to: string, roles: list<string>, sent: bool}>
     */
    public function sendIfReady(?Order $order, User $finishedBy): array
    {
        if ($order === null || ! $order->isReadyForApproval()) {
            return [];
        }

        return $this->send($order, $finishedBy);
    }

    /**
     * Who was emailed: one { to, roles, sent } per approval address, as the
     * other notices report them.
     *
     * @return list<array{to: string, roles: list<string>, sent: bool}>
     */
    public function send(Order $order, User $sentBy): array
    {
        // Read again with everything the email shows: the caller's copy may hold relations from before the save.
        $order = $order->fresh(OrderApprovalDetails::RELATIONS) ?? $order;
        $server = $this->sendAs->server($sentBy);
        $results = [];

        foreach (ApprovalEmail::query()->orderBy('email')->pluck('email') as $recipient) {
            try {
                $sent = Mail::mailer($this->sendAs->mailer($sentBy))
                    ->to($recipient)
                    ->send(new OrderApprovalMail($order, $sentBy));

                Log::info("Approval notification for order #{$order->id} accepted by the mail server for {$recipient}.", [
                    'order_id' => $order->id,
                    'recipient' => $recipient,
                    'message_id' => $sent?->getMessageId(),
                    'from' => $sentBy->email,
                    ...$server,
                ]);
                $results[] = ['to' => $recipient, 'roles' => [self::ROLE_APPROVER], 'sent' => true];
            } catch (Throwable $exception) {
                Log::error("Approval notification for order #{$order->id} could not be sent to {$recipient}: {$this->sendAs->describe($exception, $sentBy)}", [
                    'order_id' => $order->id,
                    'sent_by' => $sentBy->id,
                    'recipient' => $recipient,
                    'from' => $sentBy->email,
                    ...$server,
                    'exception' => $exception,
                ]);
                $results[] = ['to' => $recipient, 'roles' => [self::ROLE_APPROVER], 'sent' => false];
            }
        }

        return $results;
    }
}
