<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateStudentPasswordRequest;
use App\Http\Requests\Api\V1\UpdateStudentProfileRequest;
use App\Http\Resources\StudentResource;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Services\ActorContextResolver;
use App\Services\StudentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

class StudentProfileController extends Controller
{
    use ApiResponse;

    public function __construct(
        private StudentService $students,
        private ActorContextResolver $actorContextResolver,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->actorContextResolver->assertActiveActor($request, $user, 'student');
        $student = $this->students->profile($user);
        Gate::forUser($user)->authorize('view', $student);

        return $this->success(new StudentResource($student), 'Profil siswa berhasil diambil');
    }

    public function update(UpdateStudentProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->actorContextResolver->assertActiveActor($request, $user, 'student');
        $student = $this->students->profile($user);
        Gate::forUser($user)->authorize('update', $student);

        return $this->success(new StudentResource($this->students->updateProfile($user, $request->validated())), 'Profil siswa berhasil diperbarui');
    }

    public function updatePhoto(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->actorContextResolver->assertActiveActor($request, $user, 'student');
        $request->validate([
            'photo' => ['sometimes', 'nullable', 'file', 'max:5120', 'mimetypes:image/jpeg,image/png,image/gif,image/webp'],
        ]);

        $student = $this->students->profile($user);
        if (! $request->hasFile('photo') && ! $request->exists('photo')) {
            return $this->success(new StudentResource($student), 'Foto profil siswa berhasil diperbarui');
        }

        $photo = $request->file('photo');
        if (! $photo instanceof UploadedFile) {
            $photo = null;
        }

        return $this->success(new StudentResource($this->students->updatePhoto($user, $photo)), 'Foto profil siswa berhasil diperbarui');
    }

    public function updatePassword(UpdateStudentPasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->actorContextResolver->assertActiveActor($request, $user, 'student');
        $this->students->updatePassword($user, $request->string('password')->toString());

        return $this->success(null, 'Password siswa berhasil diperbarui');
    }
}
