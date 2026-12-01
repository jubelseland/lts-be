<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Passkeys\GeneratePasskeyAuthenticationOptionsAction as AppGeneratePasskeyAuthenticationOptionsAction;
use App\Actions\Passkeys\GeneratePasskeyRegisterOptionsAction as AppGeneratePasskeyRegisterOptionsAction;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginPasskeyRequest;
use App\Http\Requests\Api\V1\RegisterPasskeyRequest;
use App\Http\Resources\AuthSessionResource;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Services\AuthService;
use App\Support\EmailNormalizer;
use App\Support\PasskeyCeremonyStore;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Passkey;
use Spatie\LaravelPasskeys\Support\Config;
use Throwable;

class PasskeyController extends Controller
{
    use ApiResponse;

    public function __construct(
        private AuthService $authService,
        private PasskeyCeremonyStore $ceremonies,
        private AppGeneratePasskeyRegisterOptionsAction $registerOptionsAction,
        private AppGeneratePasskeyAuthenticationOptionsAction $authenticationOptionsAction,
    ) {}

    public function registerOptions(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $user = $this->user($request);
        $options = $this->registerOptionsAction->execute($user);

        if (! is_string($options)) {
            throw new ApiException('PASSKEY_CONFIGURATION_ERROR', 'Opsi registrasi passkey tidak valid', 500);
        }

        return $this->success($this->decodeOptions($options), 'Opsi registrasi passkey dibuat');
    }

    public function register(RegisterPasskeyRequest $request): JsonResponse
    {
        $this->ensureEnabled();
        $user = $this->user($request);
        $credential = $this->encodeCredential($request->credentialPayload());
        $options = $this->ceremonies->pullRegistrationOptions((string) $user->id, $credential);

        if ($options === null) {
            throw new ApiException('PASSKEY_OPTIONS_EXPIRED', 'Opsi registrasi passkey sudah kedaluwarsa', 422);
        }

        try {
            $action = Config::getAction('store_passkey', StorePasskeyAction::class);
            $passkey = $action->execute(
                $user,
                $credential,
                $options,
                (string) config('passkeys.relying_party.id'),
                ['name' => $request->deviceName() ?? 'Perangkat baru'],
            );
        } catch (Throwable $exception) {
            throw new ApiException('PASSKEY_INVALID', 'Passkey tidak valid atau tidak dapat didaftarkan', 422, [
                'reason' => app()->isLocal() ? $exception->getMessage() : null,
            ]);
        }

        return $this->success($this->passkeyPayload($passkey), 'Passkey berhasil didaftarkan', 201);
    }

    public function loginOptions(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $user = $this->userForLoginIdentifier($request->input('login'));

        if (! $user instanceof User) {
            throw new ApiException('PASSKEY_INVALID', 'Akun atau passkey tidak ditemukan', 401);
        }

        $this->authService->assertMayLogin($user);

        return $this->success(
            $this->decodeOptions($this->authenticationOptionsAction->execute($user)),
            'Opsi login passkey dibuat',
        );
    }

    public function login(LoginPasskeyRequest $request): JsonResponse
    {
        $this->ensureEnabled();
        $credential = $this->encodeCredential($request->credentialPayload());
        $options = $this->ceremonies->pullAuthenticationOptions($credential);

        if ($options === null) {
            throw new ApiException('PASSKEY_OPTIONS_EXPIRED', 'Opsi login passkey sudah kedaluwarsa', 422);
        }

        try {
            $action = Config::getAction('find_passkey', FindPasskeyToAuthenticateAction::class);
            $passkey = $action->execute($credential, $options);
        } catch (Throwable) {
            $passkey = null;
        }

        if (! $passkey || ! $passkey->authenticatable instanceof User) {
            throw new ApiException('PASSKEY_INVALID', 'Passkey tidak valid', 401);
        }

        $result = $this->authService->loginWithPasskey($passkey->authenticatable);

        return $this->success(
            data: (new AuthSessionResource($result['user'], $result['token']))->resolve(),
            message: 'Login berhasil',
        );
    }

    public function index(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $user = $this->user($request);

        return $this->success($user->passkeys()->latest()->get()->map(
            function (Model $passkey): array {
                return $passkey instanceof Passkey ? $this->passkeyPayload($passkey) : [];
            },
        )->filter(fn (array $passkey): bool => $passkey !== [])->values()->all());
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $user = $this->user($request);
        $passkey = $user->passkeys()->whereKey($id)->first();

        if (! $passkey instanceof Passkey) {
            throw new ApiException('NOT_FOUND', 'Passkey tidak ditemukan', 404);
        }

        $passkey->delete();

        return $this->success(null, 'Passkey dicabut');
    }

    private function ensureEnabled(): void
    {
        if (! config('passkeys.enabled', false)) {
            throw new ApiException('NOT_FOUND', 'Fitur passkey tidak tersedia', 404);
        }
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException('UNAUTHENTICATED', 'Anda belum login atau token tidak valid', 401);
        }

        return $user;
    }

    private function userForLoginIdentifier(mixed $login): ?User
    {
        if (! is_string($login) || trim($login) === '') {
            return null;
        }

        $email = EmailNormalizer::normalize($login);

        return $email === null
            ? null
            : User::query()->where('email', $email)->with('passkeys')->first();
    }

    /** @return array<string, mixed> */
    private function decodeOptions(string $options): array
    {
        return json_decode($options, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $credential */
    private function encodeCredential(array $credential): string
    {
        return json_encode($credential, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function passkeyPayload(Passkey $passkey): array
    {
        $createdAt = $passkey->getAttribute('created_at');
        $lastUsedAt = $passkey->getAttribute('last_used_at');

        return [
            'id' => (string) $passkey->getKey(),
            'credential_id' => $passkey->credential_id,
            'device_name' => $passkey->name,
            'created_at' => $createdAt instanceof DateTimeInterface ? $createdAt->format(DateTimeInterface::ATOM) : null,
            'last_used_at' => $lastUsedAt instanceof DateTimeInterface ? $lastUsedAt->format(DateTimeInterface::ATOM) : null,
        ];
    }
}
