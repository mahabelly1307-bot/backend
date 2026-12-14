<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Category::class);

        $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'is_active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Category::query();

        $isSupervisor = $request->user()
            ->hasAnyRole(['admin', 'manager']);

        if ($isSupervisor) {

            $query->withCount([
                'tickets',
                'technicians',
            ]);

            if ($request->filled('is_active')) {
                $query->where(
                    'is_active',
                    $request->boolean('is_active')
                );
            }

        } else {
            $query->active();
        }

        if ($request->filled('search')) {

            $search = $request->input('search');

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere(
                        'description',
                        'like',
                        "%{$search}%"
                    );
            });
        }

        return CategoryResource::collection(
            $query->orderBy('name')
                ->paginate($request->integer('per_page', 15))
                ->withQueryString()
        );
    }

    public function store(StoreCategoryRequest $request)
    {
        $category = Category::create(
            $request->validated()
        );

        return response()->json([
            'success' => true,
            'message' => 'Catégorie créée avec succès.',
            'category' => new CategoryResource($category->refresh()),
        ], 201);
    }

    public function show(Request $request, Category $category)
    {
        Gate::authorize('view', $category);

        if ($request->user()->hasAnyRole(['admin', 'manager'])) {
            $category->loadCount([
                'tickets',
                'technicians',
            ]);
        }

        return new CategoryResource($category);
    }

    public function update(
        UpdateCategoryRequest $request,
        Category $category
    ) {
        $category = $this->updateLocked($category, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Catégorie modifiée avec succès.',
            'category' => new CategoryResource($category),
        ]);
    }

    public function destroy(Category $category): Response
    {
        Gate::authorize('delete', $category);

        DB::transaction(function () use ($category) {
            Category::query()->lockForUpdate()->findOrFail($category->id)->delete();
        }, attempts: 3);

        return response()->noContent();
    }

    public function updateStatus(
        Request $request,
        Category $category
    ) {
        Gate::authorize('toggleStatus', $category);

        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $category = $this->updateLocked($category, $data);

        return response()->json([
            'success' => true,
            'message' => 'État de la catégorie modifié.',
            'category' => new CategoryResource($category),
        ]);
    }

    private function updateLocked(Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data) {
            $current = Category::query()->lockForUpdate()->findOrFail($category->id);
            $current->update($data);

            return $current;
        }, attempts: 3);
    }
}
