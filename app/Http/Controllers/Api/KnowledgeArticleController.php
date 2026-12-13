<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeArticle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class KnowledgeArticleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'in:recent,popular'],
        ]);
        $query = KnowledgeArticle::with('category:id,name')->select([
            'id', 'category_id', 'title', 'slug', 'is_published', 'published_at', 'views',
        ]);

        if (! $this->canManage($request)) {
            $query->published();
        }
        if (isset($filters['search'])) {
            $query->search($filters['search']);
        }
        if (isset($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }
        if (($filters['sort'] ?? null) === 'popular') {
            $query->popular();
        }

        return response()->json($query->orderByDesc('published_at')->orderByDesc('id')->paginate(20)->withQueryString());
    }

    public function show(Request $request, string $article): JsonResponse
    {
        $model = KnowledgeArticle::where('slug', $article)
            ->when(! $this->canManage($request), fn ($query) => $query->published())
            ->with(['category:id,name', 'author:id,name'])->firstOrFail();

        if ($model->is_published && $model->published_at?->isPast()) {
            $model->incrementViews();
        }

        return response()->json(['data' => $model]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->canManage($request), 403);
        $data = $this->validated($request);
        $data['published_at'] = $request->boolean('is_published') ? now() : null;

        return response()->json(['data' => KnowledgeArticle::create($data + ['user_id' => $request->user()->id])->refresh()], 201);
    }

    public function update(Request $request, string $article): JsonResponse
    {
        abort_unless($this->canManage($request), 403);
        $data = $this->validated($request);
        $model = DB::transaction(function () use ($data, $article, $request) {
            $model = KnowledgeArticle::where('slug', $article)->lockForUpdate()->firstOrFail();
            $data['published_at'] = $request->boolean('is_published') ? ($model->published_at ?? now()) : null;
            $model->update($data);

            return $model;
        }, attempts: 3);

        return response()->json(['data' => $model]);
    }

    public function destroy(Request $request, string $article): Response
    {
        abort_unless($this->canManage($request), 403);
        KnowledgeArticle::where('slug', $article)->firstOrFail()->update(['is_published' => false, 'published_at' => null]);

        return response()->noContent();
    }

    private function canManage(Request $request): bool
    {
        return $request->user()->hasAnyRole(['admin', 'manager']);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:30000'],
            'category_id' => ['required', Rule::exists('categories', 'id')->where('is_active', true)],
            'is_published' => ['required', 'boolean'],
        ]);
    }
}
