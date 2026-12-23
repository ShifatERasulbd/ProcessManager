<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    private const MAX_NAME_LENGTH = 255;

    /**
     * Every customer, by name. The order form picks from this list, so anyone
     * who can work with orders may read it as well.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->canAny(['read-customers', 'read-orders', 'create-orders', 'update-orders']),
            403
        );

        $customers = Customer::query()
            ->with('creator:id,name')
            ->withCount('orders')
            ->orderBy('name')
            ->get()
            ->map(fn (Customer $customer) => $this->present($customer));

        return response()->json($customers);
    }

    public function show(Customer $customer): JsonResponse
    {
        return response()->json($this->present($this->withDetails($customer)));
    }

    /**
     * Add a customer. The order form adds missing names here too, so order
     * editors may call it. If the name is already there (ignoring case and
     * extra spaces) the existing record is returned instead of a duplicate.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->canAny(['create-customers', 'create-orders', 'update-orders']),
            403
        );

        $name = $this->validatedName($request);

        $customer = Customer::query()->firstOrCreate(
            ['name' => $name],
            ['created_by' => $request->user()->id],
        );

        return response()->json(
            $this->present($this->withDetails($customer)),
            $customer->wasRecentlyCreated ? 201 : 200
        );
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        $name = $this->validatedName($request, $customer);

        try {
            $customer->update(['name' => $name]);
        } catch (UniqueConstraintViolationException) {
            // Someone saved the same name a moment ago.
            throw ValidationException::withMessages(['name' => 'The customer name has already been taken.']);
        }

        return response()->json($this->present($this->withDetails($customer)));
    }

    /**
     * Orders keep their customer, so one that is still in use cannot be deleted.
     */
    public function destroy(Customer $customer): JsonResponse
    {
        $activeOrders = $customer->orders()->count();

        if ($activeOrders > 0) {
            return response()->json([
                'message' => $customer->name.' is used on '.$activeOrders.' '.Str::plural('order', $activeOrders)
                    .' and cannot be deleted. Move '.($activeOrders === 1 ? 'that order' : 'those orders').' to another customer first.',
            ], 409);
        }

        if ($customer->orders()->onlyTrashed()->exists()) {
            return response()->json([
                'message' => $customer->name.' is still linked to deleted orders and cannot be deleted.',
            ], 409);
        }

        $customer->delete();

        return response()->json(['message' => 'Customer deleted']);
    }

    /**
     * The submitted name with extra spaces removed. On update the name must not
     * belong to another customer; names compare without regard to case.
     */
    private function validatedName(Request $request, ?Customer $customer = null): string
    {
        $request->merge(['name' => Str::squish((string) $request->input('name'))]);

        $rules = ['required', 'string', 'max:'.self::MAX_NAME_LENGTH];

        if ($customer) {
            $rules[] = Rule::unique('customers', 'name')->ignore($customer->id);
        }

        return $request->validate(['name' => $rules], [], ['name' => 'customer name'])['name'];
    }

    private function withDetails(Customer $customer): Customer
    {
        return $customer->load('creator:id,name')->loadCount('orders');
    }

    private function present(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'orders_count' => $customer->orders_count ?? 0,
            'creator' => $customer->creator?->only(['id', 'name']),
            'created_at' => $customer->created_at,
            'updated_at' => $customer->updated_at,
        ];
    }
}
