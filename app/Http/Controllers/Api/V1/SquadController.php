<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SquadIndexRequest;
use App\Http\Requests\Api\V1\SquadPlayerIndexRequest;
use App\Http\Resources\SquadResource;
use App\Http\Resources\StudentSquadMembershipResource;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Services\SquadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SquadController extends Controller
{
    use ApiResponse;

    public function __construct(private SquadService $squads) {}

    public function index(SquadIndexRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $squads = $this->squads->paginate($user, $request->validated());

        return $this->success(
            SquadResource::collection($squads)->resolve(),
            'Data squad berhasil diambil',
            meta: [
                'current_page' => $squads->currentPage(),
                'per_page' => $squads->perPage(),
                'total' => $squads->total(),
                'last_page' => $squads->lastPage(),
            ],
        );
    }

    public function show(Request $request, string $squad): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(new SquadResource($this->squads->find($user, $squad)), 'Data squad berhasil diambil');
    }

    public function players(SquadPlayerIndexRequest $request, string $squad): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $players = $this->squads->players($user, $squad, $request->validated());

        return $this->success(
            StudentSquadMembershipResource::collection($players)->resolve(),
            'Roster squad berhasil diambil',
            meta: [
                'current_page' => $players->currentPage(),
                'per_page' => $players->perPage(),
                'total' => $players->total(),
                'last_page' => $players->lastPage(),
            ],
        );
    }

    public function studentSquads(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(
            StudentSquadMembershipResource::collection($this->squads->forStudentAccount($user))->resolve(),
            'Riwayat squad siswa berhasil diambil',
        );
    }
}
