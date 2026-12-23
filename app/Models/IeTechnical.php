<?php

namespace App\Models;

use App\Support\Signatures;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * The IE Technical procedure of one order (see the ie_technicals migrations):
 * SMV & CM requested from and received back from IE, within the order's
 * deadline, and their authorization by IE & Technical, which can be signed.
 * Made when the order is created (see startFor): SMV & CM are requested from
 * IE that day. The receive date and the authorization date are also set for
 * the user: the day SMV & CM are saved and the day they are authorized (see
 * IeTechnicalController::update). None of the dates are edited.
 *
 * It also holds the order's deadlines, set on the Deadline page:
 * ie_deadline_days, from the request to SMV & CM coming back, and
 * cad_deadline_days, from the day the order is created (when CAD is asked
 * too, side by side with IE) to the CAD entry being complete. Null is the
 * standard days (see ieDeadlineDays, cadDeadlineDays).
 */
class IeTechnical extends Model
{
    use LogsActivity;

    protected $fillable = [
        'order_id',
        'ie_request_date',
        'ie_deadline_days',
        'cad_deadline_days',
        'ie_receive_date',
        'smv',
        'cm',
        'authorized_on',
    ];

    protected $hidden = [
        'signature_path',
    ];

    protected $appends = [
        'ie_variance_days',
        'signature_url',
    ];

    protected function casts(): array
    {
        return [
            'ie_request_date' => 'date:Y-m-d',
            'ie_deadline_days' => 'integer',
            'ie_receive_date' => 'date:Y-m-d',
            'smv' => 'decimal:2',
            'cm' => 'decimal:2',
            'authorized_on' => 'date:Y-m-d',
            'cad_deadline_days' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Who entered the authorization from IE & Technical. */
    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    /** Who saved it last. */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The standard days IE has to send SMV & CM back: the IE deadline of an order without its own. */
    public static function defaultDeadlineDays(): int
    {
        return (int) config('ie_technical.ie_deadline_days', 3);
    }

    /** The standard days CAD has to complete its entry: the CAD deadline of an order without its own. */
    public static function defaultCadDeadlineDays(): int
    {
        return (int) config('cad.deadline_days', 3);
    }

    /** The days IE has: the order's own IE deadline, else the standard days. */
    public function ieDeadlineDays(): int
    {
        return $this->ie_deadline_days ?? self::defaultDeadlineDays();
    }

    /** The days CAD has: the order's own CAD deadline, else the standard days. */
    public function cadDeadlineDays(): int
    {
        return $this->cad_deadline_days ?? self::defaultCadDeadlineDays();
    }

    /** Whether the Deadline page gave the order an IE or a CAD deadline of its own. */
    public function hasOwnDeadline(): bool
    {
        return $this->ie_deadline_days !== null || $this->cad_deadline_days !== null;
    }

    /** Today in config app.local_timezone: the date SMV & CM are received or authorized when the form is saved. */
    public static function today(): string
    {
        return now()->setTimezone(config('app.local_timezone'))->toDateString();
    }

    /** The day SMV & CM are requested from IE: the day the order was created (Order::requestedOn). */
    public static function requestDateFor(Order $order): string
    {
        return $order->requestedOn();
    }

    /** Starts the order's procedure: requested from IE the day it was created, with the standard deadlines. */
    public static function startFor(Order $order): self
    {
        return self::query()->create([
            'order_id' => $order->id,
            'ie_request_date' => self::requestDateFor($order),
        ]);
    }

    /**
     * "Delay or Advance": days past the order's deadline that SMV & CM came
     * back (positive a delay, negative an advance, 0 on time); null until both
     * dates are in.
     */
    protected function ieVarianceDays(): Attribute
    {
        return Attribute::get(function (): ?int {
            if ($this->ie_request_date === null || $this->ie_receive_date === null) {
                return null;
            }

            $days = (int) round($this->ie_request_date->diffInDays($this->ie_receive_date, false));

            return $days - $this->ieDeadlineDays();
        });
    }

    /** Where the signed-in user sees the signature (see App\Support\Signatures); null when unsigned. */
    protected function signatureUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => Signatures::url("/api/ie-technical/{$this->order_id}/signature", $this->signature_path));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('IE Technical')
            ->logFillable()
            ->logOnly(['signature_path'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
