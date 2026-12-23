<?php

namespace App\Models;

use App\Support\Signatures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One order's line on the CAD sheet: the fabric consumption per piece CAD
 * gives, in yards or meters (CONSUMPTION_UNITS). CAD is asked for it the day
 * the order is created, side by side with IE and the sample department. The fabric mill, down and zipper suppliers and their
 * prices were once entered here; they are the merchandiser's now, on the
 * order (Order::SOURCING_COLUMNS).
 *
 * CAD authorizes the consumption by signing it (signature_path, a copy of the
 * signer's account signature; signed_by, signed_at). The signature is a stamp
 * on top: CAD's part counts as done once the consumption is given, signed or not.
 */
class CadEntry extends Model
{
    use LogsActivity;

    /**
     * What CAD gives. An entry with it is complete: CAD's part of the order
     * is done (see Order::scopeDepartmentsDone).
     */
    public const VALUE_COLUMNS = [
        'fabric_consumption',
    ];

    /** The units the fabric consumption is given in, per piece: code => name. */
    public const CONSUMPTION_UNITS = [
        'yds' => 'yards',
        'm' => 'meters',
    ];

    /**
     * Columns the entries once had, which moved to the order: older changes
     * in the activity log still name them, and the CAD history leaves them out.
     */
    public const FORMER_COLUMNS = [
        'fabric_mill_id',
        'fabric_price',
        'down_supplier_id',
        'down_price',
        'zipper_supplier_id',
        'zipper_price',
    ];

    /** What summary() reads, to load in one go. */
    public const SUMMARY_RELATIONS = [
        'creator:id,name',
        'editor:id,name',
        'signer:id,name',
    ];

    protected $fillable = [
        'order_id',
        'fabric_consumption',
        'fabric_consumption_unit',
    ];

    protected $hidden = [
        'signature_path',
    ];

    protected $appends = [
        'signature_url',
    ];

    protected function casts(): array
    {
        return [
            'fabric_consumption' => 'decimal:4',
            'completed_at' => 'datetime',
            'signed_at' => 'datetime',
        ];
    }

    /**
     * completed_at: when the fabric consumption first came in, the "Receive
     * From CAD" date that ends CAD's deadline (see IeTechnical::cadDeadlineDays).
     * Changing the consumption later keeps it.
     */
    protected static function booted(): void
    {
        static::saving(function (self $entry) {
            if (! $entry->isComplete()) {
                $entry->completed_at = null;
            } elseif ($entry->completed_at === null) {
                $entry->completed_at = now();
            }
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Who saved it last. */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Who signed CAD's authorization (null while unsigned). */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    /** The signature as an image the app can show (null while unsigned); changes with the signature. */
    protected function signatureUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => Signatures::url("/api/cad/{$this->id}/signature", $this->signature_path));
    }

    /** Entries with CAD's value in. */
    public function scopeComplete(Builder $query): void
    {
        foreach (self::VALUE_COLUMNS as $column) {
            $query->whereNotNull($column);
        }
    }

    public function isComplete(): bool
    {
        foreach (self::VALUE_COLUMNS as $column) {
            if ($this->{$column} === null) {
                return false;
            }
        }

        return true;
    }

    /** "1.85 yds per piece"; "—" without a consumption. */
    public static function formatConsumption(mixed $value, ?string $unit): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $number = rtrim(rtrim(number_format((float) $value, 4, '.', ','), '0'), '.');

        return trim("{$number} ".($unit ?? '')).' per piece';
    }

    /** Its consumption, with who entered, last saved and signed it, without the order. */
    public function summary(): array
    {
        $this->loadMissing(self::SUMMARY_RELATIONS);

        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'fabric_consumption' => $this->fabric_consumption,
            'fabric_consumption_unit' => $this->fabric_consumption_unit,
            'creator' => $this->creator?->only(['id', 'name']),
            'editor' => $this->editor?->only(['id', 'name']),
            'completed_at' => $this->completed_at,
            'signature_url' => $this->signature_url,
            'signer' => $this->signature_path !== null ? $this->signer?->only(['id', 'name']) : null,
            'signed_at' => $this->signature_path !== null ? $this->signed_at : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('CAD')
            ->logFillable()
            ->logOnly(['signature_path'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
