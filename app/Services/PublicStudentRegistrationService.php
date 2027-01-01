<?php

namespace App\Services;

use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Support\EmailNormalizer;
use App\Support\UsernameGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublicStudentRegistrationService
{
    public function __construct(
        private readonly PublicStudentRegistrationQuota $registrationQuota,
        private readonly UsernameGenerator $usernameGenerator,
    ) {}

    /**
     * @param  array{name: string, birth_date: string, gender: string, nisn: string, origin_school: string, address?: ?string, guardian_name: string, guardian_relation: string, guardian_phone: string, email?: ?string}  $data
     */
    public function register(Tenant $tenant, array $data): Student
    {
        return DB::transaction(function () use ($tenant, $data): Student {
            $this->registrationQuota->lockAndAssertAvailable($tenant);

            $studentRole = Role::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('code', 'siswa')
                ->first();

            if (! $studentRole instanceof Role) {
                throw ValidationException::withMessages([
                    'registration' => 'Pendaftaran belum dapat diproses. Silakan hubungi akademi.',
                ]);
            }

            $this->assertNotAlreadyRegistered($tenant, $data);

            $email = EmailNormalizer::normalize($data['email'] ?? null);
            $account = $this->createStudentAccount($tenant, $data, $studentRole);

            $student = Student::query()->create([
                'tenant_id' => $tenant->getKey(),
                'user_id' => $account->getKey(),
                'requested_squad_id' => null,
                'registration_consent_at' => now(),
                'registration_consent_version' => 'student-registration-v1',
                'name' => trim($data['name']),
                'birth_date' => $data['birth_date'],
                'gender' => $data['gender'],
                'nisn' => $data['nisn'],
                'origin_school' => $data['origin_school'],
                'address' => filled($data['address'] ?? null) ? trim((string) $data['address']) : null,
                'phone' => null,
                'registration_status' => 'submitted',
                'registration_submitted_at' => now(),
                'player_status' => 'pending',
            ]);

            app(SsbWorkflowNotificationService::class)->studentRegistrationSubmitted((string) $student->getKey());

            try {
                $student->guardians()->create([
                    'tenant_id' => $tenant->getKey(),
                    'name' => trim($data['guardian_name']),
                    'relation' => $data['guardian_relation'],
                    'phone' => trim($data['guardian_phone']),
                    'email' => $email,
                    'is_primary_contact' => true,
                    'is_emergency_contact' => true,
                ]);
            } catch (ValidationException $exception) {
                if (! array_key_exists('phone', $exception->errors())) {
                    throw $exception;
                }

                throw ValidationException::withMessages([
                    'guardian_phone' => 'Nomor WhatsApp ini tidak dapat dipakai untuk pendaftaran karena sudah terdaftar pada data lain. Gunakan nomor lain atau hubungi akademi.',
                ]);
            }

            return $student->load('guardians');
        });
    }

    /**
     * @param  array{name: string, birth_date: string, nisn: string}  $data
     */
    private function assertNotAlreadyRegistered(Tenant $tenant, array $data): void
    {
        $nisnTaken = Student::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('nisn', $data['nisn'])
            ->exists();

        if ($nisnTaken) {
            throw ValidationException::withMessages([
                'nisn' => 'NIS/NISN ini sudah terdaftar di akademi ini. Periksa kembali atau hubungi akademi.',
            ]);
        }

        $alreadyRegistered = Student::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['name']))])
            ->whereDate('birth_date', $data['birth_date'])
            ->whereIn('registration_status', ['submitted', 'under_review', 'accepted', 'waitlisted'])
            ->exists();

        if ($alreadyRegistered) {
            throw ValidationException::withMessages([
                'name' => 'Calon siswa dengan nama dan tanggal lahir yang sama sudah terdaftar di akademi ini.',
            ]);
        }
    }

    /**
     * @param  array{name: string, birth_date: string}  $data
     */
    private function createStudentAccount(Tenant $tenant, array $data, Role $studentRole): User
    {
        $birthDate = Carbon::parse($data['birth_date']);

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $username = $this->usernameGenerator->generate(
                (string) $tenant->getKey(),
                $data['name'],
            );

            try {
                $account = DB::transaction(fn (): User => User::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'username' => $username,
                    'email' => null,
                    'password' => $birthDate->format('dmy'),
                    'is_active' => false,
                ]));
            } catch (QueryException $exception) {
                if ($this->usernameGenerator->isCollision($exception)) {
                    continue;
                }

                throw $exception;
            }

            $account->roles()->syncWithoutDetaching([$studentRole->getKey()]);

            return $account;
        }

        throw ValidationException::withMessages([
            'birth_date' => 'Akun siswa otomatis tidak dapat dibuat. Silakan coba lagi.',
        ]);
    }
}
