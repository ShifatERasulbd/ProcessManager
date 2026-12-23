<?php

namespace App\Http\Controllers;

use App\Models\FabricMill;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The Fabric Mill page: the list an order's "Fabric Mill Name" picks from. */
class FabricMillController extends Controller
{
    private const TAKEN_MESSAGE = 'This fabric mill name has already been taken.';

    /**
     * Every fabric mill, by name, with how many orders name it. Order editors
     * pick from this list when they fill in an order's sourcing, so they may
     * read it as well.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['read-fabric-mills', 'update-orders']), 403);

        $mills = FabricMill::query()
            ->with('creator:id,name')
            ->withCount('orders')
            ->orderBy('name')
            ->get()
            ->map(fn (FabricMill $mill) => $this->present($mill));

        return response()->json($mills);
    }

    public function show(FabricMill $fabricMill): JsonResponse
    {
        return response()->json($this->present($this->withDetails($fabricMill)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        try {
            $mill = FabricMill::query()->create([...$data, 'created_by' => $request->user()->id]);
        } catch (UniqueConstraintViolationException) {
            // Someone added the same name a moment ago.
            throw ValidationException::withMessages(['name' => self::TAKEN_MESSAGE]);
        }

        return response()->json($this->present($this->withDetails($mill)), 201);
    }

    public function update(Request $request, FabricMill $fabricMill): JsonResponse
    {
        $data = $this->validated($request, $fabricMill);

        try {
            $fabricMill->update($data);
        } catch (UniqueConstraintViolationException) {
            // Someone saved the same name a moment ago.
            throw ValidationException::withMessages(['name' => self::TAKEN_MESSAGE]);
        }

        return response()->json($this->present($this->withDetails($fabricMill)));
    }

    /** Not while an order names it: the order would lose its fabric mill unseen. Deleted orders lose it instead. */
    public function destroy(FabricMill $fabricMill): JsonResponse
    {
        $orders = $fabricMill->orders()->count();

        if ($orders > 0) {
            return response()->json([
                'message' => "{$fabricMill->name} is the fabric mill of {$orders} ".Str::plural('order', $orders).'. Change the sourcing of '
                    .($orders === 1 ? 'that order' : 'those orders').' first.',
            ], 422);
        }

        $fabricMill->delete();

        return response()->json(['message' => 'Fabric mill deleted']);
    }

    /**
     * The submitted fields, cleaned up: extra spaces removed, the email
     * lowercased, and blank optional fields saved as null. The name must not
     * belong to another mill, ignoring case.
     */
    private function validated(Request $request, ?FabricMill $mill = null): array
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
                'contact_person' => ['nullable', 'string', 'max:255'],
                'email' => ['nullable', 'string', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:50', 'regex:/^\+?[0-9][0-9\s().\-\/]*$/'],
                'address' => ['nullable', 'string', 'max:1000'],
            ],
            ['phone.regex' => 'Enter a valid phone number, using digits, spaces, +, -, ( and ) only.'],
            ['name' => 'fabric mill name', 'contact_person' => 'contact person', 'email' => 'email address', 'phone' => 'phone number'],
        );

        // Compared here rather than with the unique rule so that "ACME" and
        // "acme" clash on every database, not only case-insensitive ones.
        $taken = FabricMill::query()
            ->whereRaw('LOWER(name) = ?', [Str::lower($data['name'])])
            ->when($mill, fn ($query) => $query->whereKeyNot($mill->id))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => self::TAKEN_MESSAGE]);
        }

        return $data;
    }

    private function withDetails(FabricMill $mill): FabricMill
    {
        return $mill->load('creator:id,name')->loadCount('orders');
    }

    private function present(FabricMill $mill): array
    {
        return [
            'id' => $mill->id,
            'name' => $mill->name,
            'contact_person' => $mill->contact_person,
            'email' => $mill->email,
            'phone' => $mill->phone,
            'address' => $mill->address,
            'orders_count' => $mill->orders_count ?? 0,
            'creator' => $mill->creator?->only(['id', 'name']),
            'created_at' => $mill->created_at,
            'updated_at' => $mill->updated_at,
        ];
    }
}
