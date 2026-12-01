<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Patients\RegisterPatient;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePatientRequest;
use App\Http\Resources\PatientResource;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class PatientController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return PatientResource::collection(Patient::query()->latest()->get());
    }

    public function store(StorePatientRequest $request, RegisterPatient $registerPatient): JsonResponse
    {
        $patient = $registerPatient(
            $request->validated(),
            $request->file('document_photo'),
        );

        return (new PatientResource($patient))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
