<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One email an order was sent in (see OrderSupplierEmailController). */
class OrderSupplierEmail extends Model
{
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'order_id',
        'in_reply_to_id',
        'from_address',
        'recipients',
        'cc',
        'bcc',
        'subject',
        'message',
        'attachments',
        'status',
        'message_id',
        'internet_message_id',
        'error',
        'sent_by',
    ];

    protected function casts(): array
    {
        return [
            'recipients' => 'array',
            'cc' => 'array',
            'bcc' => 'array',
            'attachments' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** The Inbox email this answers, when it was written with Reply on the Email page. */
    public function inReplyTo(): BelongsTo
    {
        return $this->belongsTo(OrderSupplierReply::class, 'in_reply_to_id');
    }

    /** Replies read from the company mailbox (see ReplyImporter). */
    public function replies(): HasMany
    {
        return $this->hasMany(OrderSupplierReply::class);
    }

    /** The email as the mail pages show it. Load `sender` first. */
    public function toMailArray(): array
    {
        return [
            'id' => $this->id,
            'in_reply_to_id' => $this->in_reply_to_id,
            'from_address' => $this->from_address,
            'recipients' => $this->recipients ?? [],
            'cc' => $this->cc ?? [],
            'bcc' => $this->bcc ?? [],
            'subject' => $this->subject,
            'message' => $this->message,
            'attachments' => $this->attachments ?? [],
            'status' => $this->status,
            'error' => $this->error,
            'sender' => $this->sender?->only(['id', 'name']),
            'created_at' => $this->created_at,
        ];
    }
}
