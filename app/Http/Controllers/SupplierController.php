<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Supplier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupplierController extends Controller
{
    private const TAKEN_MESSAGE = 'This supplier name has already been taken.';

    /**
     * Every supplier, by name. Order editors pick from this list when they
     * email an order to suppliers, so they may read it as well.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['read-suppliers', 'update-orders']), 403);

        $suppliers = Supplier::query()
            ->with(['creator:id,name', 'category:id,name'])
            ->orderBy('name')
            ->get()
            ->map(fn (Supplier $supplier) => $this->present($supplier));

        return response()->json($suppliers);
    }

    public function show(Supplier $supplier): JsonResponse
    {
        return response()->json($this->present($this->withDetails($supplier)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        try {
            $supplier = Supplier::query()->create([...$data, 'created_by' => $request->user()->id]);
        } catch (UniqueConstraintViolationException) {
            // Someone added the same name a moment ago.
            throw ValidationException::withMessages(['name' => self::TAKEN_MESSAGE]);
        }

        return response()->json($this->present($this->withDetails($supplier)), 201);
    }

    public function update(Request $request, Supplier $supplier): JsonResponse
    {
        $data = $this->validated($request, $supplier);

        try {
            $supplier->update($data);
        } catch (UniqueConstraintViolationException) {
            // Someone saved the same name a moment ago.
            throw ValidationException::withMessages(['name' => self::TAKEN_MESSAGE]);
        }

        return response()->json($this->present($this->withDetails($supplier)));
    }

    /**
     * Not while an order names it as its down or zipper supplier: the order
     * would lose it unseen. Deleted orders lose it instead.
     */
    public function destroy(Supplier $supplier): JsonResponse
    {
        $orders = Order::query()->namingSupplier($supplier->id)->count();

        if ($orders > 0) {
            return response()->json([
                'message' => "{$supplier->name} is named on {$orders} ".Str::plural('order', $orders).'. Change the sourcing of '
                    .($orders === 1 ? 'that order' : 'those orders').' first.',
            ], 422);
        }

        $supplier->delete();

        return response()->json(['message' => 'Supplier deleted']);
    }

    /**
     * The submitted fields, cleaned up: extra spaces removed, the email
     * lowercased, and blank optional fields saved as null. The name must not
     * belong to another supplier, ignoring case.
     */
    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        $tidy = function (mixed $value, callable $format): mixed {
            if (! is_string($value)) {
                return $value; // null stays null; anything else fails the string rule.
            }

            $value = $format($value);

            return $value === '' ? null : $value;
        };

        $request->merge([
            'name' => $tidy($request->input('name'), Str::squish(...)),
            'contact_person' => $tidy($request->input('contact_person'), Str::squish(...)),
            'email' => $tidy($request->input('email'), fn (string $value) => Str::lower(trim($value))),
            'phone' => $tidy($request->input('phone'), Str::squish(...)),
            'address' => $tidy($request->input('address'), trim(...)),
        ]);

        $data = $request->validate(
            [
                'name' => ['required', 'string', 'max:255'],
                'supplier_category_id' => ['nullable', 'integer', Rule::exists('supplier_categories', 'id')],
                'contact_person' => ['nullable', 'string', 'max:255'],
                'email' => ['nullable', 'string', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:50', 'regex:/^\+?[0-9][0-9\s().\-\/]*$/'],
                'address' => ['nullable', 'string', 'max:1000'],
            ],
            [
                'phone.regex' => 'Enter a valid phone number, using digits, spaces, +, -, ( and ) only.',
                'supplier_category_id.exists' => 'This category no longer exists. Pick another one.',
            ],
            ['name' => 'supplier name', 'supplier_category_id' => 'category', 'contact_person' => 'contact person', 'email' => 'email address', 'phone' => 'phone number'],
        );

        // Compared here rather than with the unique rule so that "ACME" and
        // "acme" clash on every database, not only case-insensitive ones.
        $taken = Supplier::query()
            ->whereRaw('LOWER(name) = ?', [Str::lower($data['name'])])
            ->when($supplier, fn ($query) => $query->whereKeyNot($supplier->id))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => self::TAKEN_MESSAGE]);
        }

        return $data;
    }

    private function withDetails(Supplier $supplier): Supplier
    {
        return $supplier->load(['creator:id,name', 'category:id,name']);
    }

    private function present(Supplier $supplier): array
    {
        return [
            'id' => $supplier->id,
            'name' => $supplier->name,
            'supplier_category_id' => $supplier->supplier_category_id,
            'category' => $supplier->category?->only(['id', 'name']),
            'contact_person' => $supplier->contact_person,
            'email' => $supplier->email,
            'phone' => $supplier->phone,
            'address' => $supplier->address,
            'creator' => $supplier->creator?->only(['id', 'name']),
            'created_at' => $supplier->created_at,
            'updated_at' => $supplier->updated_at,
        ];
    }
}
