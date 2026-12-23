<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One file the buyer sent with an order (see Order::ATTACHMENT_FIELDS). */
class OrderAttachment extends Model
{
    /** Private disk: files are served only through OrderController::attachment. */
    public const DISK = 'local';

    protected $fillable = [
        'order_id',
        'type',
        'original_name',
        'path',
        'mime_type',
        'size',
        'uploaded_by',
    ];

    protected $hidden = [
        'path',
    ];

    protected $appends = [
        'url',
        'is_image',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Where the signed-in user opens the file; add ?download=1 to save it instead. */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => "/api/orders/{$this->order_id}/attachments/{$this->id}");
    }

    protected function isImage(): Attribute
    {
        return Attribute::get(fn (): bool => str_starts_with((string) $this->mime_type, 'image/'));
    }
}
