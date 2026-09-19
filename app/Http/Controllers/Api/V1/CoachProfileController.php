<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateCoachProfileRequest;
use App\Http\Resources\CoachProfileResource;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Services\ActorContextResolver;
use App\Services\CoachProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class CoachProfileController extends Controller
{
    use ApiResponse;

    public function __construct(
        private CoachProfileService $profiles,
        private ActorContextResolver $actorContextResolver,
    ) {}

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->actorContextResolver->assertActiveActor($request, $user, 'coach');

        return $this->success(new CoachProfileResource($this->profiles->profile($user)), 'Profil pelatih berhasil diambil');
    }

    public function updateMe(UpdateCoachProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->actorContextResolver->assertActiveActor($request, $user, 'coach');

        return $this->success(new CoachProfileResource($this->profiles->updateForCoach($user, $request->validated())), 'Profil pelatih berhasil diperbarui');
    }

    public function updatePhoto(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->actorContextResolver->assertActiveActor($request, $user, 'coach');
        $request->validate([
            'photo' => ['sometimes', 'nullable', 'file', 'max:5120', 'mimetypes:image/jpeg,image/png,image/gif,image/webp'],
        ]);

        $profile = $this->profiles->profile($user);
        if (! $request->hasFile('photo') && ! $request->exists('photo')) {
            return $this->success(new CoachProfileResource($profile), 'Foto profil pelatih berhasil diperbarui');
        }

        $photo = $request->file('photo');
        if (! $photo instanceof UploadedFile) {
            $photo = null;
        }

        return $this->success(new CoachProfileResource($this->profiles->updatePhoto($user, $photo)), 'Foto profil pelatih berhasil diperbarui');
    }
}
