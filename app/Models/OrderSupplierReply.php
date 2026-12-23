<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A reply to one of an order's supplier emails, read from the company mailbox
 * (see App\Services\SupplierReplies\ReplyImporter). `attachments` lists the
 * saved files as [{ name, path, size, mime }] on OrderAttachment::DISK.
 */
class OrderSupplierReply extends Model
{
    protected $fillable = [
        'order_id',
        'order_supplier_email_id',
        'internet_message_id',
        'from_address',
        'from_name',
        'to',
        'cc',
        'subject',
        'body',
        'attachments',
        'received_at',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'to' => 'array',
            'cc' => 'array',
            'attachments' => 'array',
            'received_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** The supplier email this answers. */
    public function email(): BelongsTo
    {
        return $this->belongsTo(OrderSupplierEmail::class, 'order_supplier_email_id');
    }

    /** The emails sent in answer to this one (Reply on the Email page). */
    public function answers(): HasMany
    {
        return $this->hasMany(OrderSupplierEmail::class, 'in_reply_to_id');
    }

    /** The email as the mail pages show it. File paths stay on the server. */
    public function toMailArray(): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'order_supplier_email_id' => $this->order_supplier_email_id,
            'from_address' => $this->from_address,
            'from_name' => $this->from_name,
            'to' => $this->to ?? [],
            'cc' => $this->cc ?? [],
            'subject' => $this->subject,
            'body' => $this->body,
            'attachments' => collect($this->attachments ?? [])
                ->map(fn (array $file, int $index) => [
                    'index' => $index,
                    'name' => $file['name'],
                    'size' => $file['size'] ?? null,
                    'mime' => $file['mime'] ?? null,
                ])
                ->values()
                ->all(),
            'received_at' => $this->received_at,
            'read_at' => $this->read_at,
        ];
    }

    /**
     * Downloads one of the files that came with the email (404 if it is not
     * there). It came from outside, so it is never shown as a page of the app.
     */
    public function downloadAttachment(int $index): StreamedResponse
    {
        $file = ($this->attachments ?? [])[$index] ?? null;
        $disk = Storage::disk(OrderAttachment::DISK);

        abort_unless(is_array($file) && isset($file['path']) && $disk->exists($file['path']), 404, 'This file is missing from storage.');

        return $disk->download($file['path'], $file['name'], [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
