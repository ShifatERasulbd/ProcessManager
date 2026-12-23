<?php

namespace App\Http\Controllers;

use App\Models\SupplierCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The Supplier Category page: the list the supplier form's Category field picks from. */
class SupplierCategoryController extends Controller
{
    private const MAX_NAME_LENGTH = 100;

    private const TAKEN_MESSAGE = 'This category name has already been taken.';

    /**
     * Every supplier category, by name, with how many suppliers are in it.
     * The supplier pages show and pick from this list, so anyone who works
     * with suppliers may read it as well.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->canAny(['read-supplier-categories', 'read-suppliers', 'create-suppliers', 'update-suppliers']),
            403
        );

        $categories = SupplierCategory::query()
            ->with('creator:id,name')
            ->withCount('suppliers')
            ->orderBy('name')
            ->get()
            ->map(fn (SupplierCategory $category) => $this->present($category));

        return response()->json($categories);
    }

    public function show(SupplierCategory $supplierCategory): JsonResponse
    {
        return response()->json($this->present($this->withDetails($supplierCategory)));
    }

    /**
     * Add a category. The supplier form adds missing names here too, so
     * anyone who may add or edit suppliers may call it. A name already on the
     * list (ignoring case and extra spaces) returns that category, with 200
     * instead of 201, rather than adding a duplicate.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->canAny(['create-supplier-categories', 'create-suppliers', 'update-suppliers']),
            403
        );

        $name = $this->validatedName($request);
        $category = $this->named($name)->first();

        if (! $category) {
            try {
                $category = SupplierCategory::query()->create(['name' => $name, 'created_by' => $request->user()->id]);
            } catch (UniqueConstraintViolationException) {
                // Someone added the same name a moment ago.
                $category = $this->named($name)->firstOrFail();
            }
        }

        return response()->json(
            $this->present($this->withDetails($category)),
            $category->wasRecentlyCreated ? 201 : 200
        );
    }

    /** Rename a category. Its suppliers keep it, so they show the new name. */
    public function update(Request $request, SupplierCategory $supplierCategory): JsonResponse
    {
        $name = $this->validatedName($request);

        if ($this->named($name)->whereKeyNot($supplierCategory->id)->exists()) {
            throw ValidationException::withMessages(['name' => self::TAKEN_MESSAGE]);
        }

        try {
            $supplierCategory->update(['name' => $name]);
        } catch (UniqueConstraintViolationException) {
            // Someone saved the same name a moment ago.
            throw ValidationException::withMessages(['name' => self::TAKEN_MESSAGE]);
        }

        return response()->json($this->present($this->withDetails($supplierCategory)));
    }

    /** Not while suppliers are in it: they would lose their category unseen. */
    public function destroy(SupplierCategory $supplierCategory): JsonResponse
    {
        $suppliers = $supplierCategory->suppliers()->count();

        if ($suppliers > 0) {
            return response()->json([
                'message' => "{$supplierCategory->name} is used by {$suppliers} ".Str::plural('supplier', $suppliers)
                    .' and cannot be deleted. Move '.($suppliers === 1 ? 'that supplier' : 'those suppliers')
                    .' to another category first.',
            ], 409);
        }

        $supplierCategory->delete();

        return response()->json(['message' => 'Supplier category deleted']);
    }

    /** The submitted name with extra spaces removed. */
    private function validatedName(Request $request): string
    {
        $request->merge(['name' => Str::squish((string) $request->input('name'))]);

        return $request->validate(
            ['name' => ['required', 'string', 'max:'.self::MAX_NAME_LENGTH]],
            [],
            ['name' => 'category name'],
        )['name'];
    }

    private function named(string $name): Builder
    {
        return SupplierCategory::query()->named($name);
    }

    private function withDetails(SupplierCategory $category): SupplierCategory
    {
        return $category->load('creator:id,name')->loadCount('suppliers');
    }

    private function present(SupplierCategory $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'suppliers_count' => $category->suppliers_count ?? 0,
            'creator' => $category->creator?->only(['id', 'name']),
            'created_at' => $category->created_at,
            'updated_at' => $category->updated_at,
        ];
    }
}
