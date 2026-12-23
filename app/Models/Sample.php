<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One order's line on the sample sheet: its dev sample (always needed, so
 * dev_sample_required is set; the sample department gives how many pieces).
 * The approval status and support needed are no longer kept (see
 * RETIRED_COLUMNS). The submission is requested the day the order is
 * created, side by side with IE and CAD (requestDateFor); the sample
 * department enters the day it was submitted (submission_date, today unless
 * another day is given; see SampleController); the "Delay or Advance"
 * is measured against the sample deadline (config sample.deadline_days).
 */
class Sample extends Model
{
    use LogsActivity;

    /**
     * What the sample department used to enter besides the dev sample: the
     * buyer's approval status (approved, rejected or returned) with a note,
     * and the support needed. Taken off the sample page; the columns keep
     * what was entered, but nothing reads or changes them.
     */
    public const RETIRED_COLUMNS = ['approval_status', 'approval_note', 'support_required'];

    /** What summary() reads, to load in one go. */
    public const SUMMARY_RELATIONS = [
        'creator:id,name',
        'editor:id,name',
    ];

    protected $fillable = [
        'order_id',
        'dev_sample_required',
        'dev_sample_qty',
    ];

    protected function casts(): array
    {
        return [
            'dev_sample_required' => 'boolean',
            'dev_sample_qty' => 'integer',
            'submission_date' => 'date:Y-m-d',
        ];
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

    /**
     * Whether `$user` may change or delete this sample once it is submitted:
     * a super admin, or the merchant who created its order. Not the sample
     * department, whatever their permissions.
     */
    public function canBeChangedBy(User $user): bool
    {
        return $user->isSuperAdmin() || ($this->order !== null && (int) $this->order->created_by === (int) $user->id);
    }

    /** The days the sample department has from the request to the submission. */
    public static function deadlineDays(): int
    {
        return (int) config('sample.deadline_days', 3);
    }

    /** The day the order's sample submission is requested: the day the order was created (Order::requestedOn). */
    public static function requestDateFor(Order $order): string
    {
        return $order->requestedOn();
    }

    /** Today in config app.local_timezone: the submission date of an entry saved now. */
    public static function today(): string
    {
        return now()->setTimezone(config('app.local_timezone'))->toDateString();
    }

    /** The day the submission was requested (see requestDateFor); null without one. */
    public function requestedDate(): ?string
    {
        return $this->order ? self::requestDateFor($this->order) : null;
    }

    /**
     * "Delay or Advance": days past the deadline the sample was submitted
     * (positive a delay, negative an advance, 0 on time); null without a
     * request or a submission.
     */
    protected function varianceDays(): Attribute
    {
        return Attribute::get(function (): ?int {
            $requested = $this->requestedDate();
            if ($requested === null || $this->submission_date === null) {
                return null;
            }

            return (int) round(Carbon::parse($requested)->diffInDays($this->submission_date, false)) - self::deadlineDays();
        });
    }

    /** Its values with the users' names, without the order (but its requested date, from the order). */
    public function summary(): array
    {
        $this->loadMissing(self::SUMMARY_RELATIONS);

        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'dev_sample_required' => $this->dev_sample_required,
            'dev_sample_qty' => $this->dev_sample_qty,
            'requested_date' => $this->requestedDate(),
            'deadline_days' => self::deadlineDays(),
            'submission_date' => $this->submission_date?->format('Y-m-d'),
            'variance_days' => $this->variance_days,
            'creator' => $this->creator?->only(['id', 'name']),
            'editor' => $this->editor?->only(['id', 'name']),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('Sample')
            ->logOnly([...$this->fillable, 'submission_date'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
