<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreStudentGuardianRequest;
use App\Http\Requests\Api\V1\UpdateStudentGuardianRequest;
use App\Http\Resources\StudentGuardianResource;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Services\StudentGuardianService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentGuardianController extends Controller
{
    use ApiResponse;

    public function __construct(private StudentGuardianService $guardians) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(
            StudentGuardianResource::collection($this->guardians->listForStudent($user))->resolve(),
            'Kontak wali berhasil diambil',
        );
    }

    public function store(StoreStudentGuardianRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $guardian = $this->guardians->createForStudent($user, $request->validated());

        return $this->success(
            new StudentGuardianResource($guardian),
            'Kontak wali berhasil disimpan',
            $guardian->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function update(UpdateStudentGuardianRequest $request, string $guardian): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(
            new StudentGuardianResource($this->guardians->updateForStudent($user, $guardian, $request->validated())),
            'Kontak wali berhasil diperbarui',
        );
    }
}
