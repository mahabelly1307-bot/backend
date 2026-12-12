<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DepartmentResource;
use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    public function index(Request $request)
    {
        $query = Department::query();

        if ($request->user()->isAdmin()) {
            $query->withCount('users');
        } else {
            $query->where('is_active', true);
        }

        return DepartmentResource::collection(
            $query->orderBy('name')->get()
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:150',
                'unique:departments,name',
            ],
            'description' => ['nullable', 'string'],
        ]);

        $department = Department::create($data);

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
        $data = $request->validate([
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:150',
                Rule::unique('departments', 'name')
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
}