<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Order extends Model
{
    use SoftDeletes, LogsActivity;

    /** What the buyer sent with the inquiry ("Item Received" column). */
    public const ITEM_TYPES = ['Image', 'Techpack', 'Physical Sample'];

    /**
     * The upload field for each item type's files (attachments[field][]).
     * Must match ATTACHMENT_TYPES in resources/js/components/order/orderOptions.jsx.
     */
    public const ATTACHMENT_FIELDS = [
        'Image' => 'image',
        'Techpack' => 'techpack',
        'Physical Sample' => 'physical_sample',
    ];

    /**
     * Values of the approval column. New orders start as pending (not
     * approved), but a superior approves an order only at the end of the
     * process: once IE, CAD and the sample department have all done their
     * part (see scopeDepartmentsDone). Until then it is in progress.
     */
    public const APPROVAL_PENDING = 'pending';
    public const APPROVAL_APPROVED = 'approved';

    /**
     * The fabric mill, down and zipper suppliers and their prices (the green
     * columns of the costing sheet) and the submitted FOB price (the yellow
     * one), which the merchandiser fills in once the order is created (see
     * OrderController::updateSourcing). Prices are in US dollars, up to 4
     * decimals. Each may be left empty.
     */
    public const SOURCING_COLUMNS = [
        'fabric_mill_id',
        'fabric_price',
        'down_supplier_id',
        'down_price',
        'zipper_supplier_id',
        'zipper_price',
        'fob_price',
    ];

    /**
     * The order's costing, filled in by the merchandiser: the freight and duty
     * costs, and other costs as a list of { label, amount }, in US dollars.
     */
    public const COSTING_COLUMNS = [
        'freight_cost',
        'duty_cost',
        'other_costs',
    ];

    /** Each sourcing column as the costing sheet heads it. */
    public const SOURCING_LABELS = [
        'fabric_mill_id' => 'Fabric Mill Name',
        'fabric_price' => 'Fabric Price',
        'down_supplier_id' => 'Down Supplier Name',
        'down_price' => 'Down Price',
        'zipper_supplier_id' => 'Zipper Supplier Name',
        'zipper_price' => 'Zipper Price',
        'fob_price' => 'Submitted FOB Price',
    ];

    /** The sourcing columns naming a supplier from the supplier list (the fabric mill has its own list). */
    public const SUPPLIER_COLUMNS = [
        'down_supplier_id',
        'zipper_supplier_id',
    ];

    /**
     * The supplier category each supplier column picks from, by name (any
     * case): the down supplier from the "Down" suppliers, the zipper supplier
     * from the "Zipper" ones.
     */
    public const SUPPLIER_CATEGORIES = [
        'down_supplier_id' => 'Down',
        'zipper_supplier_id' => 'Zipper',
    ];

    /**
     * The tables that keep rows by order id, and what becomes of a row left
     * behind by an order that is gone: deleted, or (a supplier reply, which
     * stays in the mailbox) kept as answering no order. Deleting an order for
     * good takes its rows with it (the foreign keys cascade), but emptying the
     * orders table by hand with foreign key checks off leaves them behind,
     * and the ids start over: a new order would collide with IE's row (one
     * per order) or take on a gone order's CAD entry and sample. See
     * clearLeftovers.
     */
    public const DEPENDENT_TABLES = [
        'ie_technicals' => 'delete',
        'cad_entries' => 'delete',
        'samples' => 'delete',
        'order_attachments' => 'delete',
        'order_supplier_emails' => 'delete',
        'order_supplier_replies' => 'detach',
    ];

    protected $fillable = [
        'buying_office_id',
        'customer_id',
        'style',
        'item_name',
        'item_received',
        // Its colors and sizes, as typed: "Black, Navy", "S, M, L, XL".
        'color',
        'size',
        'order_qty',
        // How many pieces the dev sample needs, as the merchandiser gives it; the sample entry starts from it.
        'dev_sample_qty',
        'composition',
        'inquiry_date',
        // The buyer deadline: the day the buyer wants the costing by, as the merchandiser gives it.
        'costing_requested_date',
        'created_by',
        ...self::SOURCING_COLUMNS,
        ...self::COSTING_COLUMNS,
    ];

    /**
     * The costing submission date is no longer taken (the merchandiser gives
     * the buyer deadline instead): its column stays, with the values saved
     * before, but is not shown.
     */
    protected $hidden = [
        'costing_submission_date',
    ];

    protected $appends = [
        // Whether every sourcing value is filled in: the last step before approval (see scopeReadyForApproval).
        'sourcing_complete',
    ];

    protected function casts(): array
    {
        return [
            'item_received' => 'array',
            'order_qty' => 'integer',
            'dev_sample_qty' => 'integer',
            'inquiry_date' => 'date:Y-m-d',
            'costing_requested_date' => 'date:Y-m-d',
            'fabric_price' => 'decimal:4',
            'down_price' => 'decimal:4',
            'zipper_price' => 'decimal:4',
            'fob_price' => 'decimal:4',
            'freight_cost' => 'decimal:4',
            'duty_cost' => 'decimal:4',
            'other_costs' => 'array',
        ];
    }

    /** The freight, duty and other costs added up; null while none is entered. */
    public function costingTotal(): ?float
    {
        $amounts = [
            $this->freight_cost,
            $this->duty_cost,
            ...array_column($this->other_costs ?? [], 'amount'),
        ];
        $entered = array_filter($amounts, fn ($amount) => $amount !== null && $amount !== '');

        return $entered === [] ? null : round(array_sum(array_map('floatval', $entered)), 4);
    }

    public function buyingOffice(): BelongsTo
    {
        return $this->belongsTo(BuyingOffice::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Its fabric mill, from the fabric mill list. */
    public function fabricMill(): BelongsTo
    {
        return $this->belongsTo(FabricMill::class);
    }

    public function downSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'down_supplier_id');
    }

    public function zipperSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'zipper_supplier_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(OrderAttachment::class)->orderBy('id');
    }

    /** Its IE Technical procedure (SMV & CM from IE, fabric consumption from CAD), once started. */
    public function ieTechnical(): HasOne
    {
        return $this->hasOne(IeTechnical::class);
    }

    /** Its line on the CAD sheet (the fabric consumption), once entered. */
    public function cadEntry(): HasOne
    {
        return $this->hasOne(CadEntry::class);
    }

    /** Its line on the sample sheet (dev sample, submission and approval), once entered. */
    public function sample(): HasOne
    {
        return $this->hasOne(Sample::class);
    }

    /** The emails this order was sent to suppliers in. */
    public function supplierEmails(): HasMany
    {
        return $this->hasMany(OrderSupplierEmail::class);
    }

    /** Replies to its supplier emails, read from the company mailbox. */
    public function supplierReplies(): HasMany
    {
        return $this->hasMany(OrderSupplierReply::class);
    }

    public function scopeApproved(Builder $query): void
    {
        $query->where('approval', self::APPROVAL_APPROVED);
    }

    /**
     * The styles saved together with $order in one Create Order (they share
     * batch_id), $order included. An order saved alone is its only style.
     */
    public function scopeStylesOf(Builder $query, self $order): void
    {
        $order->batch_id === null
            ? $query->whereKey($order->getKey())
            : $query->where('batch_id', $order->batch_id);
    }

    /**
     * The day every department is asked for its part: the day the order was
     * created, in config app.local_timezone. IE (SMV & CM), CAD (fabric
     * consumption) and the sample department all start on it, side by side,
     * and each one's deadline counts from it.
     */
    public function requestedOn(): string
    {
        return ($this->created_at ?? now())->copy()->setTimezone(config('app.local_timezone'))->toDateString();
    }

    /**
     * For an order just created: clears rows that already name its id (see
     * DEPENDENT_TABLES). Its id is new, so none of them can be its own: they
     * were left by an order removed without its rows. Each table cleared is
     * logged (storage/logs/laravel.log). Returns how many rows were cleared.
     */
    public function clearLeftovers(): int
    {
        $cleared = [];

        foreach (self::DEPENDENT_TABLES as $table => $action) {
            $rows = DB::table($table)->where('order_id', $this->getKey());
            $count = $action === 'detach' ? $rows->update(['order_id' => null]) : $rows->delete();

            if ($count > 0) {
                $cleared[$table] = $count;
            }
        }

        if ($cleared !== []) {
            Log::warning("New order #{$this->getKey()} reused the id of an order removed without its rows; cleared what that order left behind.", [
                'order_id' => $this->getKey(),
                'cleared' => $cleared,
            ]);
        }

        return array_sum($cleared);
    }

    /** Orders whose SMV & CM IE & Technical have authorized: IE's part is done. */
    public function scopeIeAuthorized(Builder $query): void
    {
        $query->whereHas('ieTechnical', fn (Builder $query) => $query->whereNotNull('authorized_on'));
    }

    /** Orders whose CAD entry has its fabric consumption: CAD's part is done. */
    public function scopeCadComplete(Builder $query): void
    {
        $query->whereHas('cadEntry', fn (Builder $query) => $query->complete());
    }

    /** Orders with any sourcing column still empty: the merchandiser is reminded of these (see SourcingReminders). */
    public function scopeSourcingIncomplete(Builder $query): void
    {
        $query->where(function (Builder $query) {
            foreach (self::SOURCING_COLUMNS as $column) {
                $query->orWhereNull($column);
            }
        });
    }

    /** Orders with every sourcing column filled in: the merchandiser's part is done. */
    public function scopeSourcingComplete(Builder $query): void
    {
        foreach (self::SOURCING_COLUMNS as $column) {
            $query->whereNotNull($column);
        }
    }

    /** Whether every sourcing value is filled in, as `sourcing_complete`. */
    protected function sourcingComplete(): Attribute
    {
        return Attribute::get(fn (): bool => collect(self::SOURCING_COLUMNS)->every(fn (string $column) => $this->getAttribute($column) !== null));
    }

    /** The labels (SOURCING_LABELS) of its sourcing columns still empty. */
    public function missingSourcing(): array
    {
        return array_values(array_filter(
            self::SOURCING_LABELS,
            fn (string $label, string $column) => $this->{$column} === null,
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /** Orders that name the supplier as their down or zipper supplier. */
    public function scopeNamingSupplier(Builder $query, int $supplierId): void
    {
        $query->where(function (Builder $query) use ($supplierId) {
            foreach (self::SUPPLIER_COLUMNS as $column) {
                $query->orWhere($column, $supplierId);
            }
        });
    }

    /** Orders whose sample is submitted: the sample department's part is done. */
    public function scopeSampleSubmitted(Builder $query): void
    {
        $query->whereHas('sample', fn (Builder $query) => $query->whereNotNull('submission_date'));
    }

    /**
     * Orders every department has done its part of: IE & Technical have
     * authorized the SMV & CM, CAD has given the fabric consumption and the
     * sample is submitted. They work side by side from the day the order is
     * created, in any order; once all three are done, the order goes to a
     * superior for approval.
     */
    public function scopeDepartmentsDone(Builder $query): void
    {
        $query->ieAuthorized()->cadComplete()->sampleSubmitted();
    }

    /**
     * Orders a superior may approve: every department has done its part and
     * the merchandiser has filled in all of the sourcing (the fabric mill,
     * down and zipper suppliers, their prices and the submitted FOB price).
     * The sourcing is the last step: the approval email goes out when it is
     * complete (see OrderApprovalRequest).
     */
    public function scopeReadyForApproval(Builder $query): void
    {
        $query->departmentsDone()->sourcingComplete();
    }

    /** Orders waiting for a superior: ready for approval (see scopeReadyForApproval), and not approved yet. */
    public function scopeAwaitingApproval(Builder $query): void
    {
        $query->unapproved()->readyForApproval();
    }

    /**
     * For withExists() and loadExists(): adds whether each department has
     * done its part: `ie_authorized`, `cad_complete` and `sample_submitted`.
     * Once all three are true and the sourcing is complete
     * (`sourcing_complete`), the order may be approved; the order pages tell
     * "in progress" from "pending approval" by them.
     */
    public static function departmentsDoneExists(): array
    {
        return [
            'ieTechnical as ie_authorized' => fn ($query) => $query->whereNotNull('authorized_on'),
            'cadEntry as cad_complete' => fn ($query) => $query->complete(),
            'sample as sample_submitted' => fn ($query) => $query->whereNotNull('submission_date'),
        ];
    }

    /** Whether a superior may approve it now: not approved yet, every department done and the sourcing complete. */
    public function isReadyForApproval(): bool
    {
        return $this->approval !== self::APPROVAL_APPROVED
            && self::query()->whereKey($this->getKey())->readyForApproval()->exists();
    }

    /** Every order not yet approved (pending, or any other status). */
    public function scopeUnapproved(Builder $query): void
    {
        $query->where('approval', '!=', self::APPROVAL_APPROVED);
    }


    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('Order')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
