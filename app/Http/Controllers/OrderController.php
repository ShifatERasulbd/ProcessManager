<?php

namespace App\Http\Controllers;

use App\Mail\OrderApprovedMail;
use App\Models\FabricMill;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\User;
use App\Services\OrderApprovalRequest;
use App\Services\SupplierMail\SendAsUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class OrderController extends Controller
{
    /** Sent with every order: the office and customer names, who entered it, its files, and its mill and suppliers. */
    private const RELATIONS = [
        'buyingOffice:id,name',
        'customer:id,name',
        'creator:id,name',
        'attachments:id,order_id,type,original_name,mime_type,size,created_at',
        'fabricMill:id,name',
        'downSupplier:id,name',
        'zipperSupplier:id,name',
    ];

    /** A price on the sourcing columns: US dollars, up to 4 decimals, as decimal(12,4) holds. */
    private const PRICE_RULES = ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:99999999.9999'];

    /** How many other costs an order's costing may list. */
    private const MAX_OTHER_COSTS = 30;

    /**
     * Shared by every style of an order: who it is for, when the inquiry
     * arrived and the buyer deadline (costing_requested_date), the day the
     * buyer wants the costing by, which the merchandiser gives.
     */
    private const HEADER_FIELDS = [
        'buying_office_id',
        'customer_id',
        'inquiry_date',
        'costing_requested_date',
    ];

    /** The most styles one new order may have. */
    private const MAX_STYLES = 50;

    /** Images and physical sample photos. Sizes are in kilobytes. */
    private const IMAGE_FILE_RULES = [
        'file',
        'max:10240',
        'extensions:jpg,jpeg,png,webp,gif',
        'mimetypes:image/jpeg,image/png,image/webp,image/gif',
    ];

    /**
     * Techpacks: PDF or Excel. Older servers report .xlsx as application/zip
     * and .xls as application/CDFV2 or x-ole-storage, so those are accepted
     * too; the extension rule still limits uploads to .pdf, .xls and .xlsx.
     */
    private const DOCUMENT_FILE_RULES = [
        'file',
        'max:20480',
        'extensions:pdf,xls,xlsx',
        'mimetypes:application/pdf,application/vnd.ms-excel,application/vnd.ms-office,'
            .'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,'
            .'application/zip,application/CDFV2,application/x-ole-storage',
    ];

    /** ?approval=approved or ?approval=unapproved narrows the list; without it every order is sent. */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'approval' => ['nullable', Rule::in(['approved', 'unapproved'])],
        ]);

        $approval = $validated['approval'] ?? null;

        $orders = $this->query()
            ->when($approval === 'approved', fn ($query) => $query->approved())
            ->when($approval === 'unapproved', fn ($query) => $query->unapproved())
            ->orderByDesc('inquiry_date')
            ->orderByDesc('id')
            ->get();

        return response()->json($orders);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json($this->loaded($order));
    }

    /**
     * Creates a new order with one or more styles. `styles` lists them, each
     * with its own style, item name, item received (and its files as
     * styles[n][attachments][field][]), color, size, quantity, dev sample
     * requirement (dev_sample_qty, pieces) and composition; all share
     * the buying office, customer, inquiry date and buyer deadline, which the
     * merchandiser gives (costing_requested_date). Each style is saved as an
     * order of its own, because IE Technical, CAD, Sample and supplier emails
     * all work per style; the styles share a batch_id, which links them (to
     * email several styles to suppliers at once, for one). Either every style
     * is saved or none is. Each starts in progress, at IE: the superiors are
     * asked to approve it only once its sample is submitted (see
     * OrderApprovalRequest), not now.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            ...$this->headerRules(),
            'styles' => ['required', 'array', 'min:1', 'max:'.self::MAX_STYLES],
            ...$this->styleRules('styles.*.'),
        ], $this->messages('styles.*.'), $this->attributeNames('styles.*.'));

        $user = $request->user();
        $batchId = (string) Str::uuid();
        $header = Arr::only($validated, self::HEADER_FIELDS);
        $written = [];

        try {
            $ids = DB::transaction(function () use ($request, $validated, $header, $user, $batchId, &$written) {
                $ids = [];

                foreach ($validated['styles'] as $index => $line) {
                    $order = new Order(['created_by' => $user->id]);
                    $order->batch_id = $batchId;
                    $uploads = $this->uploadsFor($request, $line['item_received'], "styles.{$index}.");
                    $this->write($order, [...$header, ...$this->styleAttributes($line)], $uploads, [], $user, $written);
                    $ids[] = $order->id;
                }

                return $ids;
            });
        } catch (Throwable $exception) {
            Storage::disk(OrderAttachment::DISK)->delete($written);
            throw $exception;
        }

        $orders = $this->query()->whereKey($ids)->orderBy('id')->get();

        return response()->json(['orders' => $orders], 201);
    }

    public function update(Request $request, Order $order): JsonResponse
    {
        $order = $this->save($request, $order);

        return response()->json($this->loaded($order->fresh()));
    }

    /** Every style of the order (see Order::scopeStylesOf), in the order they were entered: { styles }. */
    public function styles(Order $order): JsonResponse
    {
        return response()->json([
            'styles' => $this->query()->stylesOf($order)->orderBy('id')->get(),
        ]);
    }

    /**
     * Saves the order's styles together, as the edit form shows them. The
     * shared fields go on every style. `styles` lists the styles to keep:
     * one with an `id` updates that style (with its new files and
     * remove_attachment_ids, as in update), one without is added as a new
     * style, starting at IE like a new order. `remove_ids` deletes styles, which needs the
     * delete-orders permission. Styles of the order in neither list keep
     * their own fields but get the shared ones. All or nothing, like store.
     * Responds with the styles as they now are: { styles }.
     */
    public function updateStyles(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            ...$this->headerRules(),
            'styles' => ['required', 'array', 'min:1', 'max:'.self::MAX_STYLES],
            'styles.*.id' => ['nullable', 'integer', 'distinct'],
            'styles.*.remove_attachment_ids' => ['nullable', 'array'],
            'styles.*.remove_attachment_ids.*' => ['integer'],
            ...$this->styleRules('styles.*.'),
            'remove_ids' => ['nullable', 'array'],
            'remove_ids.*' => ['integer', 'distinct'],
        ], [
            ...$this->messages('styles.*.'),
            'styles.required' => 'An order needs at least one style. Delete the order instead.',
            'styles.min' => 'An order needs at least one style. Delete the order instead.',
        ], $this->attributeNames('styles.*.'));

        $user = $request->user();
        $styles = Order::query()->stylesOf($order)->get()->keyBy('id');
        $keepIds = array_values(array_filter(array_map(fn (array $line) => isset($line['id']) ? (int) $line['id'] : null, $validated['styles'])));
        $removeIds = array_map('intval', $validated['remove_ids'] ?? []);

        foreach ([...$keepIds, ...$removeIds] as $id) {
            if (! $styles->has($id)) {
                throw ValidationException::withMessages([
                    'styles' => 'One of the styles is no longer part of this order. Reload the page and try again.',
                ]);
            }
        }

        if (array_intersect($keepIds, $removeIds) !== []) {
            throw ValidationException::withMessages(['remove_ids' => 'A style cannot be both kept and deleted.']);
        }

        abort_if($removeIds !== [] && ! $user->can('delete-orders'), 403, 'You do not have permission to delete styles.');

        $batchId = $order->batch_id ?? (string) Str::uuid();
        $header = Arr::only($validated, self::HEADER_FIELDS);
        $written = [];
        $removedPaths = [];

        try {
            DB::transaction(function () use ($request, $validated, $styles, $keepIds, $removeIds, $batchId, $header, $user, &$written, &$removedPaths) {
                foreach ($validated['styles'] as $index => $line) {
                    $isNew = empty($line['id']);
                    $style = $isNew ? new Order(['created_by' => $user->id]) : $styles->get((int) $line['id']);
                    $style->batch_id = $batchId;

                    $uploads = $this->uploadsFor($request, $line['item_received'], "styles.{$index}.");
                    $removeFileIds = array_map('intval', $line['remove_attachment_ids'] ?? []);
                    array_push($removedPaths, ...$this->write($style, [...$header, ...$this->styleAttributes($line)], $uploads, $removeFileIds, $user, $written));
                }

                foreach ($styles as $id => $style) {
                    if (in_array($id, $removeIds, true)) {
                        $style->delete();
                    } elseif (! in_array($id, $keepIds, true)) {
                        // Not on the form (added since it was opened): it keeps its own fields but gets the shared ones.
                        $style->batch_id = $batchId;
                        $style->fill($header)->save();
                    }
                }
            });
        } catch (Throwable $exception) {
            Storage::disk(OrderAttachment::DISK)->delete($written);
            throw $exception;
        }

        Storage::disk(OrderAttachment::DISK)->delete($removedPaths);

        $order->batch_id = $batchId;

        return response()->json([
            'styles' => $this->query()->stylesOf($order)->orderBy('id')->get(),
        ]);
    }

    /**
     * What the sourcing form picks from: every fabric mill, the suppliers of
     * the "Down" and of the "Zipper" category (Order::SUPPLIER_CATEGORIES),
     * by name, and the id of each of those categories (null while there is
     * none), for a supplier added from the form.
     */
    public function sourcingOptions(): JsonResponse
    {
        $suppliers = [];
        $categories = [];

        foreach (Order::SUPPLIER_CATEGORIES as $column => $category) {
            $key = Str::before($column, '_supplier_id');
            $suppliers["{$key}_suppliers"] = Supplier::query()
                ->whereHas('category', fn ($query) => $query->named($category))
                ->orderBy('name')
                ->get(['id', 'name']);
            $categories["{$key}_category_id"] = SupplierCategory::query()->named($category)->value('id');
        }

        return response()->json([
            'fabric_mills' => FabricMill::query()->orderBy('name')->get(['id', 'name']),
            ...$suppliers,
            ...$categories,
        ]);
    }

    /**
     * Saves the sourcing (Order::SOURCING_COLUMNS) of the order's styles: the
     * fabric mill, down and zipper suppliers and their prices, and the
     * submitted FOB price, which the merchandiser fills in once the order is
     * created. `styles` lists the styles to save, each with its `id` and its
     * seven values; a value left
     * out is kept, one sent empty is cleared. Every style must belong to the
     * order (see Order::scopeStylesOf). All or nothing. The supplier may be
     * any on the supplier list: the form offers those of the column's
     * category. Responds with every style of the order: { styles,
     * notifications }.
     *
     * The sourcing is the last step before approval: a style whose sourcing
     * this save completes, with IE, CAD and its sample done, is sent to the
     * superiors for approval from the user saving it (see
     * OrderApprovalRequest). `notifications`: who was emailed, as the
     * departments' saves report it.
     */
    public function updateSourcing(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'styles' => ['required', 'array', 'min:1', 'max:'.self::MAX_STYLES],
            'styles.*.id' => ['required', 'integer', 'distinct'],
            'styles.*.fabric_mill_id' => ['nullable', 'integer', Rule::exists('fabric_mills', 'id')],
            'styles.*.fabric_price' => self::PRICE_RULES,
            'styles.*.down_supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')],
            'styles.*.down_price' => self::PRICE_RULES,
            'styles.*.zipper_supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')],
            'styles.*.zipper_price' => self::PRICE_RULES,
            'styles.*.fob_price' => self::PRICE_RULES,
        ], [
            'styles.*.fabric_mill_id.exists' => 'This fabric mill was deleted. Pick another one.',
            'styles.*.down_supplier_id.exists' => 'This supplier was deleted. Pick another one.',
            'styles.*.zipper_supplier_id.exists' => 'This supplier was deleted. Pick another one.',
            'styles.*.*.decimal' => 'Enter the price with at most 4 decimals.',
            'styles.*.*.min' => 'The price cannot be negative.',
            'styles.*.*.max' => 'The price is too large.',
        ], [
            'styles.*.fabric_mill_id' => 'fabric mill',
            'styles.*.fabric_price' => 'fabric price',
            'styles.*.down_supplier_id' => 'down supplier',
            'styles.*.down_price' => 'down price',
            'styles.*.zipper_supplier_id' => 'zipper supplier',
            'styles.*.zipper_price' => 'zipper price',
            'styles.*.fob_price' => 'submitted FOB price',
        ]);

        $styles = Order::query()->stylesOf($order)->get()->keyBy('id');
        // The styles whose sourcing is not complete yet: saving may complete it.
        $incomplete = $styles->reject(fn (Order $style) => $style->sourcing_complete)->keys();

        foreach ($validated['styles'] as $line) {
            if (! $styles->has((int) $line['id'])) {
                throw ValidationException::withMessages([
                    'styles' => 'One of the styles is no longer part of this order. Reload the page and try again.',
                ]);
            }
        }

        DB::transaction(function () use ($validated, $styles) {
            foreach ($validated['styles'] as $line) {
                $styles->get((int) $line['id'])->fill(Arr::only($line, Order::SOURCING_COLUMNS))->save();
            }
        });

        $approvals = app(OrderApprovalRequest::class);
        $notifications = $styles->only($incomplete->all())
            ->filter(fn (Order $style) => $style->sourcing_complete)
            ->flatMap(fn (Order $style) => $approvals->sendIfReady($style, $request->user()))
            ->values()
            ->all();

        return response()->json([
            'styles' => $this->query()->stylesOf($order)->orderBy('id')->get(),
            'notifications' => $notifications,
        ]);
    }

    /**
     * The order's costing, filled in by the merchandiser: the freight and duty
     * costs, and any other costs (`other_costs`, [{ label, amount }], in the
     * order given), all in US dollars; null (or []) for none. Responds with
     * the order as show() does.
     */
    public function updateCosting(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'freight_cost' => self::PRICE_RULES,
            'duty_cost' => self::PRICE_RULES,
            'other_costs' => ['nullable', 'array', 'max:'.self::MAX_OTHER_COSTS],
            'other_costs.*' => ['array'],
            'other_costs.*.label' => ['required', 'string', 'max:100'],
            'other_costs.*.amount' => ['required', ...array_slice(self::PRICE_RULES, 1)],
        ], [
            'other_costs.max' => 'List at most '.self::MAX_OTHER_COSTS.' other costs.',
            'other_costs.*.label.required' => 'Name this cost.',
            'other_costs.*.amount.required' => 'Enter the amount.',
            '*.decimal' => 'Enter the cost with at most 4 decimals.',
            '*.min' => 'The cost cannot be negative.',
            '*.max' => 'The cost is too large.',
            'other_costs.*.amount.decimal' => 'Enter the amount with at most 4 decimals.',
            'other_costs.*.amount.min' => 'The amount cannot be negative.',
            'other_costs.*.amount.max' => 'The amount is too large.',
            'other_costs.*.label.max' => 'Keep the name to 100 characters.',
        ], [
            'freight_cost' => 'freight cost',
            'duty_cost' => 'duty cost',
        ]);

        $otherCosts = collect($validated['other_costs'] ?? [])
            ->map(fn (array $cost) => ['label' => Str::squish($cost['label']), 'amount' => number_format((float) $cost['amount'], 4, '.', '')])
            ->values()
            ->all();

        $order->fill([
            'freight_cost' => $validated['freight_cost'] ?? null,
            'duty_cost' => $validated['duty_cost'] ?? null,
            'other_costs' => $otherCosts === [] ? null : $otherCosts,
        ])->save();

        return response()->json($this->loaded($order));
    }

    /**
     * Marks the order approved, which moves it from the pending list to the
     * approved one, and emails the person who created it. Approval is the end
     * of the process: an order is approved only once IE, CAD and the sample
     * department have all done their part and its sourcing is complete
     * (Order::isReadyForApproval). Approving an order that is already
     * approved changes nothing and sends no email.
     *
     * Only a superior (a user with a role in config permissions.superior_roles)
     * may approve; a Super Admin without that role may not.
     */
    public function approve(Request $request, Order $order): JsonResponse
    {
        abort_unless($request->user()->isSuperior(), 403, 'Only a superior can approve orders.');

        $justApproved = $order->approval !== Order::APPROVAL_APPROVED;

        abort_if(
            $justApproved && ! $order->isReadyForApproval(),
            409,
            'This order can be approved once IE, CAD and the sample department have all done their part and its sourcing is filled in. It is still in progress.',
        );

        if ($justApproved) {
            $previous = $order->approval;
            $order->forceFill(['approval' => Order::APPROVAL_APPROVED])->save();

            activity('Order')
                ->performedOn($order)
                ->causedBy($request->user())
                ->event('updated')
                ->withProperties(['old' => ['approval' => $previous], 'attributes' => ['approval' => Order::APPROVAL_APPROVED]])
                ->log('Order approved');
        }

        $order = $this->loaded($order->fresh());

        if ($justApproved) {
            $this->sendApprovedNotification($order, $request->user());
        }

        return response()->json($order);
    }

    public function destroy(Order $order): JsonResponse
    {
        // Soft delete: the order's files are kept with it.
        $order->delete();

        return response()->json(['message' => 'Order deleted']);
    }

    /** Opens one of the order's files in the browser, or downloads it with ?download=1. */
    public function attachment(Request $request, Order $order, OrderAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk(OrderAttachment::DISK);

        abort_unless($disk->exists($attachment->path), 404, 'This file is missing from storage.');

        return $disk->response(
            $attachment->path,
            $attachment->original_name,
            [
                'Content-Type' => $attachment->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=3600',
            ],
            $request->boolean('download') ? 'attachment' : 'inline',
        );
    }

    /**
     * Orders as every response sends them: with RELATIONS and whether each
     * department is done (`ie_authorized`, `cad_complete`, `sample_submitted`;
     * see Order::departmentsDoneExists).
     */
    private function query(): Builder
    {
        return Order::query()->with(self::RELATIONS)->withExists(Order::departmentsDoneExists());
    }

    /** The order as query() sends it. */
    private function loaded(Order $order): Order
    {
        return $order->load(self::RELATIONS)->loadExists(Order::departmentsDoneExists());
    }

    /**
     * Validates the request and saves the order (one style) with its files.
     * Files are written inside the transaction and deleted again if it fails;
     * removed files are deleted from disk only once it has committed.
     * Leaving color, size or composition out keeps the saved one; sending it empty clears it.
     */
    private function save(Request $request, Order $order): Order
    {
        $validated = $request->validate([
            ...$this->headerRules(),
            ...$this->styleRules(),
            'remove_attachment_ids'   => ['nullable', 'array'],
            'remove_attachment_ids.*' => ['integer'],
        ], $this->messages(), $this->attributeNames());

        $removeIds = array_map('intval', $validated['remove_attachment_ids'] ?? []);
        $uploads = $this->uploadsFor($request, $validated['item_received']);
        $attributes = [...Arr::only($validated, self::HEADER_FIELDS), ...$this->styleAttributes($validated)];
        $user = $request->user();

        $written = [];
        $removedPaths = [];

        try {
            DB::transaction(function () use ($order, $attributes, $uploads, $removeIds, $user, &$written, &$removedPaths) {
                $removedPaths = $this->write($order, $attributes, $uploads, $removeIds, $user, $written);
            });
        } catch (Throwable $exception) {
            Storage::disk(OrderAttachment::DISK)->delete($written);
            throw $exception;
        }

        Storage::disk(OrderAttachment::DISK)->delete($removedPaths);

        return $order;
    }

    /**
     * Saves the order and its files; call it inside a transaction. A new
     * order's IE Technical procedure is started (see IeTechnical::startFor). Adds the
     * uploaded files of every ticked item type, and deletes the files listed
     * in $removeIds and those of item types no longer ticked. Paths of the
     * files it stores are added to $written, so the caller can delete them
     * if the transaction fails; the paths of removed files are returned, to
     * be deleted from disk once it has committed.
     *
     * @param  array<string, UploadedFile[]>  $uploads
     * @return string[]
     */
    private function write(Order $order, array $attributes, array $uploads, array $removeIds, User $user, array &$written): array
    {
        $isNew = ! $order->exists;
        $order->fill($attributes)->save();

        // A new order is requested from IE at once, so IE Technical shows it with its deadline running.
        // Rows left under its id by an order removed by hand (see Order::clearLeftovers) go first.
        if ($isNew) {
            $order->clearLeftovers();
            IeTechnical::startFor($order);
        }
        $itemTypes = $order->item_received;

        $removed = $order->attachments()
            ->where(fn ($query) => $query->whereIn('id', $removeIds)->orWhereNotIn('type', $itemTypes))
            ->get();
        OrderAttachment::query()->whereKey($removed->modelKeys())->delete();

        $added = [];
        foreach ($uploads as $type => $files) {
            foreach ($files as $file) {
                $path = $file->store("orders/{$order->id}", OrderAttachment::DISK);

                if ($path === false) {
                    throw new RuntimeException("Could not save {$file->getClientOriginalName()}.");
                }

                $written[] = $path;
                $order->attachments()->create([
                    'type' => $type,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'path' => $path,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size' => $file->getSize(),
                    'uploaded_by' => $user->id,
                ]);
                $added[] = "{$type}: {$file->getClientOriginalName()}";
            }
        }

        $this->logAttachmentChanges($order, $user, $added, $removed->map(
            fn (OrderAttachment $attachment) => "{$attachment->type}: {$attachment->original_name}"
        )->all());

        return $removed->pluck('path')->all();
    }

    /**
     * The order columns of one validated style. Composition is included only
     * when it was sent, so an update that leaves it out keeps the saved one.
     */
    private function styleAttributes(array $line): array
    {
        $attributes = Arr::only($line, ['style', 'item_name', 'order_qty', 'dev_sample_qty']);
        $attributes['item_received'] = array_values(array_unique($line['item_received']));

        // Left out, each keeps the saved value; sent empty, it is cleared.
        foreach (['color', 'size', 'composition'] as $field) {
            if (array_key_exists($field, $line)) {
                $attributes[$field] = $line[$field];
            }
        }

        return $attributes;
    }

    /**
     * Emails the person who created the order that it has been approved.
     * Delivery is best effort: the approval has already been saved. Nothing is sent when the order has no creator
     * (their account was deleted) or the creator has no email address. It is
     * from the approver, through their own mailbox (see SendAsUser).
     */
    private function sendApprovedNotification(Order $order, User $approvedBy): void
    {
        // The JSON response only carries the creator's id and name.
        $creator = User::query()->find($order->created_by);
        $recipient = $creator?->email;
        $sendAs = app(SendAsUser::class);
        $server = $sendAs->server($approvedBy);

        if (blank($recipient)) {
            Log::warning("Approved notice for order #{$order->id} was not sent: the order has no creator with an email address.", [
                'order_id' => $order->id,
                'created_by' => $order->created_by,
            ]);

            return;
        }

        try {
            $sent = Mail::mailer($sendAs->mailer($approvedBy))
                ->to($recipient, $creator->name)
                ->send(new OrderApprovedMail($order, $approvedBy));

            Log::info("Approved notice for order #{$order->id} accepted by the mail server for {$recipient}.", [
                'order_id' => $order->id,
                'recipient' => $recipient,
                'message_id' => $sent?->getMessageId(),
                'from' => $approvedBy->email,
                ...$server,
            ]);
        } catch (Throwable $exception) {
            Log::error("Approved notice for order #{$order->id} could not be sent to {$recipient}: {$sendAs->describe($exception, $approvedBy)}", [
                'order_id' => $order->id,
                'approved_by' => $approvedBy->id,
                'recipient' => $recipient,
                'from' => $approvedBy->email,
                ...$server,
                'exception' => $exception,
            ]);
        }
    }

    /**
     * The uploaded files to keep, by item type. Files sent for a type that is
     * not ticked are ignored. $prefix is where the style's fields are, such
     * as 'styles.0.'.
     *
     * @return array<string, UploadedFile[]>
     */
    private function uploadsFor(Request $request, array $itemTypes, string $prefix = ''): array
    {
        $uploads = [];

        foreach (Order::ATTACHMENT_FIELDS as $type => $field) {
            if (in_array($type, $itemTypes, true)) {
                $uploads[$type] = Arr::wrap($request->file("{$prefix}attachments.{$field}", []));
            }
        }

        return $uploads;
    }

    private function logAttachmentChanges(Order $order, User $user, array $added, array $removed): void
    {
        if ($added === [] && $removed === []) {
            return;
        }

        activity('Order')
            ->performedOn($order)
            ->causedBy($user)
            ->event('updated')
            ->withProperties(['attachments' => ['added' => $added, 'removed' => $removed]])
            ->log('Order files changed');
    }

    /** The fields every style of an order shares. */
    private function headerRules(): array
    {
        return [
            'buying_office_id'        => ['required', 'integer', Rule::exists('buying_offices', 'id')],
            'customer_id'             => ['required', 'integer', Rule::exists('customers', 'id')],
            'inquiry_date'            => ['required', 'date'],
            'costing_requested_date'  => ['required', 'date', 'after_or_equal:inquiry_date'],
        ];
    }

    /**
     * The fields of one style, under $prefix ('' or 'styles.*.'). Item types
     * have no distinct rule: under styles.* it would compare them across
     * styles. Duplicates are dropped when saving instead.
     */
    private function styleRules(string $prefix = ''): array
    {
        $rules = [
            "{$prefix}style"                  => ['required', 'string', 'max:100'],
            "{$prefix}item_name"              => ['required', 'string', 'max:255'],
            "{$prefix}item_received"          => ['required', 'array', 'min:1'],
            "{$prefix}item_received.*"        => ['string', Rule::in(Order::ITEM_TYPES)],
            "{$prefix}order_qty"              => ['required', 'integer', 'min:1', 'max:4294967295'],
            "{$prefix}dev_sample_qty"         => ['required', 'integer', 'min:1', 'max:1000000'],
            "{$prefix}color"                  => ['nullable', 'string', 'max:255'],
            "{$prefix}size"                   => ['nullable', 'string', 'max:255'],
            "{$prefix}composition"            => ['nullable', 'string', 'max:500'],
            "{$prefix}attachments"            => ['nullable', 'array'],
        ];

        // Two lines of one new order may not have the same style number.
        if ($prefix !== '') {
            $rules["{$prefix}style"][] = 'distinct:ignore_case';
        }

        foreach (Order::ATTACHMENT_FIELDS as $type => $field) {
            $rules["{$prefix}attachments.{$field}"] = ['nullable', 'array', 'max:20'];
            $rules["{$prefix}attachments.{$field}.*"] = $type === 'Techpack' ? self::DOCUMENT_FILE_RULES : self::IMAGE_FILE_RULES;
        }

        return $rules;
    }

    private function messages(string $prefix = ''): array
    {
        $p = $prefix;

        return [
            'styles.required' => 'Add at least one style.',
            'styles.min' => 'Add at least one style.',
            'styles.max' => 'Add at most '.self::MAX_STYLES.' styles at a time.',
            'costing_requested_date.required' => 'Enter the buyer deadline.',
            'costing_requested_date.after_or_equal' => 'The buyer deadline cannot be before the inquiry receiving date.',
            "{$p}style.distinct" => 'This style number is on another line too.',
            "{$p}dev_sample_qty.required" => 'Enter how many pieces the dev sample needs.',
            "{$p}dev_sample_qty.integer" => 'Enter a whole number of pieces, at least 1.',
            "{$p}dev_sample_qty.min" => 'Enter a whole number of pieces, at least 1.',
            "{$p}attachments.image.*.extensions" => 'Images must be JPG, PNG, WEBP or GIF files.',
            "{$p}attachments.image.*.mimetypes" => 'Images must be JPG, PNG, WEBP or GIF files.',
            "{$p}attachments.image.*.max" => 'Each image must be 10 MB or smaller.',
            "{$p}attachments.physical_sample.*.extensions" => 'Sample photos must be JPG, PNG, WEBP or GIF files.',
            "{$p}attachments.physical_sample.*.mimetypes" => 'Sample photos must be JPG, PNG, WEBP or GIF files.',
            "{$p}attachments.physical_sample.*.max" => 'Each sample photo must be 10 MB or smaller.',
            "{$p}attachments.techpack.*.extensions" => 'Techpacks must be PDF or Excel (.xls, .xlsx) files.',
            "{$p}attachments.techpack.*.mimetypes" => 'Techpacks must be PDF or Excel (.xls, .xlsx) files.',
            "{$p}attachments.techpack.*.max" => 'Each techpack must be 20 MB or smaller.',
        ];
    }

    private function attributeNames(string $prefix = ''): array
    {
        $p = $prefix;

        return [
            'buying_office_id' => 'buying office',
            'customer_id' => 'customer',
            'inquiry_date' => 'inquiry receiving date',
            'costing_requested_date' => 'buyer deadline',
            "{$p}style" => 'style',
            "{$p}item_name" => 'item name',
            "{$p}order_qty" => 'order quantity',
            "{$p}dev_sample_qty" => 'dev sample requirement',
            "{$p}item_received" => 'item received',
            "{$p}color" => 'color',
            "{$p}size" => 'size',
            "{$p}composition" => 'composition',
            "{$p}attachments.image.*" => 'image',
            "{$p}attachments.techpack.*" => 'techpack',
            "{$p}attachments.physical_sample.*" => 'sample photo',
        ];
    }
}
