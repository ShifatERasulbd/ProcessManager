<?php

namespace App\Http\Controllers;

use App\Models\BuyingOffice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The Buying Office page: each office's name, its address and the person to
 * contact there (contact_person, contact_designation, email, phone). The order form picks from
 * the same list and may add a name to it.
 */
class BuyingOfficeController extends Controller
{
    private const MAX_NAME_LENGTH = 100;

    /** Optional details beside the name. */
    private const CONTACT_FIELDS = ['contact_person', 'contact_designation', 'email', 'phone', 'address'];

    /**
     * Every buying office, by name. The order form picks from this list, so
     * anyone who can work with orders may read it as well.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->canAny(['read-buying-offices', 'read-orders', 'create-orders', 'update-orders']),
            403
        );

        $buyingOffices = BuyingOffice::query()
            ->with('creator:id,name')
            ->withCount('orders')
            ->orderBy('name')
            ->get()
            ->map(fn (BuyingOffice $buyingOffice) => $this->present($buyingOffice));

        return response()->json($buyingOffices);
    }

    public function show(BuyingOffice $buyingOffice): JsonResponse
    {
        return response()->json($this->present($this->withDetails($buyingOffice)));
    }

    /**
     * Add a buying office. The order form adds missing names here too, so
     * order editors may call it. If the name is already there (ignoring case
     * and extra spaces) the existing record is returned, unchanged, instead of
     * a duplicate. The address and contact are optional; the order form sends
     * only the name.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->canAny(['create-buying-offices', 'create-orders', 'update-orders']),
            403
        );

        $data = $this->validated($request);

        $buyingOffice = BuyingOffice::query()->firstOrCreate(
            ['name' => $data['name']],
            [...Arr::except($data, 'name'), 'created_by' => $request->user()->id],
        );

        return response()->json(
            $this->present($this->withDetails($buyingOffice)),
            $buyingOffice->wasRecentlyCreated ? 201 : 200
        );
    }

    /** The name, and those of the address and contact fields that are sent (one left out keeps its value). */
    public function update(Request $request, BuyingOffice $buyingOffice): JsonResponse
    {
        $data = $this->validated($request, $buyingOffice);

        try {
            $buyingOffice->update($data);
        } catch (UniqueConstraintViolationException) {
            // Someone saved the same name a moment ago.
            throw ValidationException::withMessages(['name' => 'The buying office name has already been taken.']);
        }

        return response()->json($this->present($this->withDetails($buyingOffice)));
    }

    /**
     * Orders keep their buying office, so one that is still in use cannot be deleted.
     */
    public function destroy(BuyingOffice $buyingOffice): JsonResponse
    {
        $activeOrders = $buyingOffice->orders()->count();

        if ($activeOrders > 0) {
            return response()->json([
                'message' => $buyingOffice->name.' is used on '.$activeOrders.' '.Str::plural('order', $activeOrders)
                    .' and cannot be deleted. Move '.($activeOrders === 1 ? 'that order' : 'those orders').' to another buying office first.',
            ], 409);
        }

        if ($buyingOffice->orders()->onlyTrashed()->exists()) {
            return response()->json([
                'message' => $buyingOffice->name.' is still linked to deleted orders and cannot be deleted.',
            ], 409);
        }

        $buyingOffice->delete();

        return response()->json(['message' => 'Buying office deleted']);
    }

    /**
     * The submitted name with extra spaces removed, and those of the address
     * and contact fields that were sent, tidied (blank ones become null; the
     * email lowercased). On update the name must not belong to another buying
     * office; names compare without regard to case.
     */
    private function validated(Request $request, ?BuyingOffice $buyingOffice = null): array
    {
        $tidy = static function (mixed $value, callable $format): mixed {
            if (! is_string($value)) {
                return $value; // null stays null; anything else fails the string rule.
            }

            $value = $format($value);

            return $value === '' ? null : $value;
        };
        $formats = [
            'contact_person' => Str::squish(...),
            'contact_designation' => Str::squish(...),
            'email' => fn (string $value) => Str::lower(trim($value)),
            'phone' => Str::squish(...),
            'address' => trim(...),
        ];
        $sent = array_values(array_filter(self::CONTACT_FIELDS, fn (string $field) => $request->exists($field)));

        $request->merge([
            'name' => Str::squish((string) $request->input('name')),
            ...collect($sent)->mapWithKeys(fn (string $field) => [$field => $tidy($request->input($field), $formats[$field])])->all(),
        ]);

        $nameRules = ['required', 'string', 'max:'.self::MAX_NAME_LENGTH];
        if ($buyingOffice) {
            $nameRules[] = Rule::unique('buying_offices', 'name')->ignore($buyingOffice->id);
        }

        $validated = $request->validate(
            [
                'name' => $nameRules,
                'contact_person' => ['nullable', 'string', 'max:255'],
                'contact_designation' => ['nullable', 'string', 'max:255'],
                'email' => ['nullable', 'string', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:50', 'regex:/^\+?[0-9][0-9\s().\-\/]*$/'],
                'address' => ['nullable', 'string', 'max:1000'],
            ],
            [
                'phone.regex' => 'Enter a valid phone number, using digits, spaces, +, -, ( and ) only.',
            ],
            [
                'name' => 'buying office name',
                'contact_person' => 'contact person',
                'contact_designation' => 'designation',
                'email' => 'email address',
                'phone' => 'phone number',
            ],
        );

        return Arr::only($validated, ['name', ...$sent]);
    }

    private function withDetails(BuyingOffice $buyingOffice): BuyingOffice
    {
        return $buyingOffice->load('creator:id,name')->loadCount('orders');
    }

    private function present(BuyingOffice $buyingOffice): array
    {
        return [
            'id' => $buyingOffice->id,
            'name' => $buyingOffice->name,
            'contact_person' => $buyingOffice->contact_person,
            'contact_designation' => $buyingOffice->contact_designation,
            'email' => $buyingOffice->email,
            'phone' => $buyingOffice->phone,
            'address' => $buyingOffice->address,
            'orders_count' => $buyingOffice->orders_count ?? 0,
            'creator' => $buyingOffice->creator?->only(['id', 'name']),
            'created_at' => $buyingOffice->created_at,
            'updated_at' => $buyingOffice->updated_at,
        ];
    }
}
