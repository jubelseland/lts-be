<?php

namespace Database\Seeders;

use App\Enums\CmsPublicationStatus;
use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use App\Models\User;
use App\Support\UsernameGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class DevelopmentSecondTenantSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->updateOrCreate(
            ['slug' => env('SSB_DEV_SECOND_TENANT_SLUG', 'development-alt')],
            [
                'name' => env('SSB_DEV_SECOND_TENANT_NAME', 'SSB Tunas Cakrawala Bandung'),
                'subdomain' => env('SSB_DEV_SECOND_TENANT_SUBDOMAIN', 'tunas-cakrawala'),
                'academy_code' => 'SSB-TCB-2018',
                'owner_name' => 'Fajar Nugraha',
                'founded_at' => '2018-06-12',
                'short_name' => 'Tunas Cakrawala',
                'official_nickname' => 'Bina Muda Berkarakter',
                'description' => 'Akademi sepak bola usia dini di Bandung yang membina teknik dasar, pemahaman permainan, kebugaran, dan karakter melalui latihan bertahap serta kompetisi yang sehat.',
                'address' => 'Jl. Cikutra No. 148, Neglasari, Kec. Cibeunying Kaler, Kota Bandung, Jawa Barat 40124',
                'main_address' => 'Lapangan Sepak Bola Cikutra, Jl. Cikutra No. 148, Neglasari, Kota Bandung',
                'main_province' => 'Jawa Barat',
                'main_city' => 'Bandung',
                'main_district' => 'Cibeunying Kaler',
                'main_postal_code' => '40124',
                'phone' => '0812-2048-7615',
                'email' => 'info@tunascakrawala.id',
                'status' => 'active',
            ],
        );

        TenantCmsProfile::query()->updateOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'vision' => 'Menjadi akademi sepak bola usia dini yang membantu anak tumbuh sebagai pemain terampil, percaya diri, disiplin, dan menghargai sesama.',
                'missions' => [
                    ['text' => 'Menyelenggarakan latihan sepak bola yang aman, menyenangkan, dan sesuai tahap perkembangan anak.'],
                    ['text' => 'Mengembangkan teknik dasar, koordinasi gerak, dan pemahaman permainan secara bertahap.'],
                    ['text' => 'Membangun sportivitas, tanggung jawab, disiplin, dan kerja sama di dalam maupun di luar lapangan.'],
                    ['text' => 'Menjalin komunikasi rutin dengan orang tua mengenai kehadiran dan perkembangan pemain.'],
                ],
                'curriculum' => 'Kurikulum Grassroots dan Pembinaan Bertahap',
                'curriculum_description' => 'Materi latihan disesuaikan dengan kelompok usia, mulai dari pengenalan bola dan koordinasi gerak hingga teknik, pengambilan keputusan, dan permainan tim. Evaluasi dilakukan berkala oleh pelatih.',
                'facilities' => [
                    ['name' => 'Lapangan latihan', 'desc' => 'Lapangan rumput dengan pembagian area latihan untuk kelompok usia berbeda.'],
                    ['name' => 'Peralatan latihan', 'desc' => 'Bola sesuai kelompok usia, cone, marker, agility ladder, dan rompi latihan.'],
                    ['name' => 'Area tunggu orang tua', 'desc' => 'Area duduk di sisi lapangan untuk orang tua menunggu sesi latihan.'],
                    ['name' => 'Ruang ganti dan sanitasi', 'desc' => 'Fasilitas dasar untuk berganti pakaian dan membersihkan diri setelah latihan.'],
                ],
                'registration_open' => true,
                'registration_label' => 'Penerimaan Siswa Baru 2026/2027',
                'registration_quota' => 40,
                'registration_deadline' => '2026-12-15',
                'registration_age_groups' => 'U-8 sampai U-15 (kelahiran 2011–2018)',
                'registration_note' => 'Calon siswa dapat mengikuti satu sesi pengenalan sebelum menentukan kelompok latihan. Jadwal sesi dan persyaratan pendaftaran dikonfirmasi oleh admin akademi.',
                'registration_cta_title' => 'Mulai perjalanan sepak bola anak bersama Tunas Cakrawala',
                'registration_cta_description' => 'Hubungi admin untuk informasi jadwal sesi pengenalan, kelompok usia, dan proses pendaftaran siswa baru.',
                'registration_fee_title' => 'Pendaftaran dan perlengkapan awal',
                'registration_fee_description' => 'Biaya awal untuk administrasi pendaftaran dan perlengkapan dasar latihan siswa.',
                'registration_fee' => 1250000,
                'registration_fee_period' => 'Dibayar satu kali saat pendaftaran',
                'registration_includes' => [
                    ['text' => 'Administrasi dan pendataan siswa'],
                    ['text' => 'Satu set seragam latihan'],
                    ['text' => 'Kaos kaki dan pelindung tulang kering'],
                    ['text' => 'Asuransi kegiatan latihan sesuai ketentuan akademi'],
                ],
                'monthly_tuition_title' => 'Iuran latihan bulanan',
                'monthly_tuition_description' => 'Iuran rutin untuk sesi latihan terjadwal dan operasional kegiatan akademi.',
                'monthly_tuition' => 350000,
                'tuition_period' => 'Per bulan, dibayarkan paling lambat tanggal 10',
                'tuition_includes' => [
                    ['text' => 'Delapan sampai dua belas sesi latihan terjadwal per bulan'],
                    ['text' => 'Pendampingan pelatih selama sesi latihan'],
                    ['text' => 'Pemakaian lapangan dan peralatan latihan akademi'],
                    ['text' => 'Informasi perkembangan dan kehadiran siswa kepada orang tua'],
                ],
                'payment_methods' => [
                    ['text' => 'Transfer ke rekening resmi akademi'],
                    ['text' => 'Pembayaran melalui QRIS yang tersedia di sekretariat'],
                    ['text' => 'Konfirmasi pembayaran kepada admin akademi'],
                ],
                'documents' => [],
                'homebase_image_path' => null,
                'status' => CmsPublicationStatus::Published,
                'published_at' => now(),
            ],
        );

        $adminRole = $this->role($tenant, 'admin', 'Super Admin');
        $permissions = Permission::query()->get()->keyBy('code');
        $adminRole->permissions()->sync($permissions->pluck('id')->all());

        $coachRole = $this->role($tenant, 'pelatih', 'Pelatih');
        $coachRole->permissions()->sync(collect(PermissionCatalog::coachBaseline())
            ->map(fn (string $code): ?string => $permissions->get($code)?->id)
            ->filter()
            ->all());

        $studentRole = $this->role($tenant, 'siswa', 'Siswa');
        $studentRole->permissions()->sync([]);

        $officialRole = $this->role($tenant, 'official', 'Official', false);
        $officialRole->permissions()->sync(Permission::query()
            ->whereIn('module', PermissionCatalog::coachDashboardModules())
            ->pluck('id')
            ->all());

        $admin = $this->account(
            tenant: $tenant,
            role: $adminRole,
            email: env('SSB_DEV_SECOND_ADMIN_EMAIL', 'admin@tunascakrawala.id'),
            password: env('SSB_DEV_SECOND_ADMIN_PASSWORD', 'password'),
            legacyEmails: [
                env('SSB_DEV_SECOND_ADMIN_LEGACY_EMAIL', 'demo-alt@ssb.test'),
            ],
        );

        Employee::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'user_id' => $admin->id,
            ],
            [
                'employee_number' => 'TCB-ADMIN-001',
                'full_name' => 'Fajar Nugraha',
                'employment_status' => 'active',
                'is_active' => true,
            ],
        );

        $coach = $this->account(
            tenant: $tenant,
            role: $coachRole,
            email: env('SSB_DEV_SECOND_COACH_EMAIL', 'andri.firmansyah@tunascakrawala.id'),
            password: env('SSB_DEV_SECOND_COACH_PASSWORD', 'password'),
            legacyEmails: ['budi.santoso@ssb.test'],
        );

        $employee = Employee::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'user_id' => $coach->id,
            ],
            [
                'employee_number' => 'TCB-COACH-001',
                'nik' => '3273011505880001',
                'full_name' => 'Andri Firmansyah',
                'phone' => '081298765432',
                'address' => 'Jl. Pahlawan No. 36, Cikutra, Kota Bandung',
                'birth_date' => '1988-05-15',
                'birth_place' => 'Bandung',
                'gender' => 'male',
                'religion' => 'islam',
                'join_date' => '2024-01-08',
                'employment_status' => 'active',
                'is_active' => true,
            ],
        );

        CoachProfile::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
            ],
            [
                'license_number' => 'PSSI-JBR-2024-0187',
            ],
        );

        $studentName = 'Rafi Alfarizi Nugraha';
        $studentBirthDate = '2013-04-17';
        $studentEmail = env('SSB_DEV_SECOND_STUDENT_EMAIL', 'rafi.nugraha@tunascakrawala.id');
        $student = $this->account(
            tenant: $tenant,
            role: $studentRole,
            email: $studentEmail,
            password: Carbon::parse($studentBirthDate)->format('dmy'),
            username: $this->username($tenant, $studentName, $studentEmail),
            legacyEmails: ['raka.aditya@ssb.test'],
        );

        Student::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'user_id' => $student->id,
            ],
            [
                'nik' => '3273011704130002',
                'nisn' => '0134567890',
                'name' => $studentName,
                'birth_date' => $studentBirthDate,
                'birth_place' => 'Bandung',
                'religion' => 'islam',
                'gender' => 'male',
                'address' => 'Jl. Pahlawan No. 42, Cikutra, Kota Bandung',
                'phone' => '081234567890',
                'join_date' => '2025-07-15',
                'registration_status' => 'accepted',
                'registration_submitted_at' => now(),
                'registration_reviewed_at' => now(),
                'registration_reviewed_by' => $admin->id,
                'registration_notes' => 'Data siswa demo untuk tenant SSB Tunas Cakrawala Bandung.',
                'player_status' => 'active',
            ],
        );

        $official = $this->account(
            tenant: $tenant,
            role: $officialRole,
            email: env('SSB_DEV_SECOND_OFFICIAL_EMAIL', 'official@tunascakrawala.id'),
            password: env('SSB_DEV_SECOND_OFFICIAL_PASSWORD', 'password'),
        );

        Employee::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'user_id' => $official->id,
            ],
            [
                'employee_number' => 'TCB-OFFICIAL-001',
                'nik' => '3273012107900003',
                'full_name' => 'Siti Rahmawati',
                'phone' => '081398765432',
                'address' => 'Jl. Anggrek No. 12, Coblong, Kota Bandung',
                'birth_date' => '1990-07-21',
                'birth_place' => 'Bandung',
                'gender' => 'female',
                'religion' => 'islam',
                'join_date' => '2024-03-04',
                'employment_status' => 'active',
                'is_active' => true,
            ],
        );
    }

    private function role(Tenant $tenant, string $code, string $name, bool $isSystem = true): Role
    {
        return Role::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'code' => $code,
            ],
            [
                'name' => $name,
                'is_system' => $isSystem,
            ],
        );
    }

    private function account(
        Tenant $tenant,
        Role $role,
        string $email,
        string $password,
        ?string $username = null,
        array $legacyEmails = [],
    ): User {
        $user = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('email', $email)
            ->first();

        foreach ($legacyEmails as $legacyEmail) {
            if ($user instanceof User) {
                break;
            }

            $user = User::query()
                ->where('tenant_id', $tenant->id)
                ->where('email', $legacyEmail)
                ->first();
        }

        $user ??= new User(['tenant_id' => $tenant->id]);
        $user->email = $email;
        $user->password = Hash::make($password);
        $user->is_active = true;

        if (filled($username) && blank($user->username)) {
            $user->username = $username;
        }

        $user->save();

        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function username(Tenant $tenant, string $name, string $email): string
    {
        $user = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('email', $email)
            ->first();

        return $user?->username ?? app(UsernameGenerator::class)->generate((string) $tenant->id, $name);
    }
}
