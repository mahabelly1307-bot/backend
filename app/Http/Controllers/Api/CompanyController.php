<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DepartmentResource;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Company::orderBy('name')->get(['id', 'name']),
            'internal_company_id' => Company::INTERNAL_ID,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $company = Company::create($request->validate([
            'name' => ['required', 'string', 'max:150', 'unique:companies,name'],
        ]));

        return response()->json([
            'message' => 'Entreprise créée avec succès.',
            'company' => $company->only(['id', 'name']),
        ], 201);
    }

    public function show(Request $request, Company $company): JsonResponse
    {
        abort_if($company->id === Company::INTERNAL_ID, 404);
        abort_unless($request->user()->isAdmin() || $request->user()->company_id === $company->id, 404);

        return response()->json([
            'data' => $company->only(['id', 'name']) + [
                'departments' => DepartmentResource::collection($company->departments()->orderBy('name')->get()),
            ],
        ]);
    }
}
