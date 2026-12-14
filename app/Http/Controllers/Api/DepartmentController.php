<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DepartmentResource;
use App\Models\Company;
use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    public function index(Request $request)
    {
        $query = Department::with('company');

        if ($request->user()->isAdmin()) {
            $query->withCount('users');
        } else {
            $query->active();
            if ($request->user()->isCompanyClient()) {
                $query->where('company_id', $request->user()->company_id);
            } elseif ($request->user()->isClient()) {
                $query->whereRaw('1 = 0');
            }
        }

        return DepartmentResource::collection(
            $query->orderBy('name')->get()
        );
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $companyId = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
        ])['company_id'] ?? ($actor->isAdmin() ? Company::INTERNAL_ID : $actor->company_id);
        abort_unless($actor->isAdmin() || ($companyId !== null && (int) $companyId === $actor->company_id), 403);

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('departments', 'name')->where('company_id', $companyId),
            ],
            'description' => ['nullable', 'string'],
        ]);

        $department = Department::create($data + ['company_id' => $companyId])->load('company');

        return response()->json([
            'success' => true,
            'message' => 'Département créé avec succès.',
            'department' => new DepartmentResource($department),
        ], 201);
    }

    public function update(
        Request $request,
        Department $department
    ) {
        $this->ensureCompany($request, $department);
        $data = $request->validate([
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:150',
                Rule::unique('departments', 'name')
                    ->where('company_id', $department->company_id)
                    ->ignore($department->id),
            ],

            'description' => [
                'sometimes',
                'nullable',
                'string',
            ],
        ]);

        $department->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Département modifié avec succès.',
            'department' => new DepartmentResource($department),
        ]);
    }

    public function updateStatus(
        Request $request,
        Department $department
    ) {
        $this->ensureCompany($request, $department);
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $department->is_active = $data['is_active'];
        $department->save();

        return response()->json([
            'success' => true,
            'message' => 'État du département modifié.',
            'department' => new DepartmentResource($department),
        ]);
    }

    public function destroy(Request $request, Department $department)
    {
        $this->ensureCompany($request, $department);

        DB::transaction(function () use ($department) {
            Department::query()->lockForUpdate()->findOrFail($department->id)->delete();
        });

        return response()->noContent();
    }

    private function ensureCompany(Request $request, Department $department): void
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() || $actor->company_id === $department->company_id, 404);
    }
}
