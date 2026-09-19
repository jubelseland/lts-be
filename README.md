# SIMS-SSB Backend

Backend Laravel + Filament untuk **Sistem Informasi Manajemen Sekolah Sepak Bola**. Repo ini starter kit panel admin (Filament). API untuk PWA (pelatih, orang tua, siswa) memakai arsitektur **Service-Repository**, bukan pola Eloquent di folder demo.

Kalau Anda (atau AI) meniru `app/Filament/Resources/Shop`, `Blog`, atau `HR` untuk endpoint API, itu salah.

## Urutan baca (wajib)

1. [docs/PRD_SIMS-SSB.md](docs/PRD_SIMS-SSB.md) — apa yang dibangun, role, batasan
2. [docs/ERD_SIMS-SSB.md](docs/ERD_SIMS-SSB.md) — nama tabel/kolom; jangan menebak skema
3. [docs/API_CONTRACT_SIMS-SSB.md](docs/API_CONTRACT_SIMS-SSB.md) — envelope, status, daftar endpoint
4. [docs/architecture.md](docs/architecture.md) — pola kode API vs Filament starter
5. [CONTRIBUTING.md](CONTRIBUTING.md) — branch, PR, test

Aturan untuk AI: [.cursor/rules/sims-ssb.mdc](.cursor/rules/sims-ssb.mdc) (selalu diterapkan). Jangan timpa `AGENTS.md` (Laravel Boost).

## Dua lapisan, dua aturan

| Lapisan | Fungsi | Pola |
|---|---|---|
| Filament `/admin` | Pengelola SaaS (platform) | Sekarang masih demo Shop/HR/Blog. **Bukan** operasional lapangan SSB. |
| Filament `/app/{slug}` | Admin masing-masing SSB | Panel id `ssb`. Tenant = `Tenant`. CRUD native Filament; Service hanya untuk logic berat (tagihan dan pembayaran). |
| API (`/api/v1`) | Kontrak untuk PWA | Service-Repository. Template: `POST /api/v1/auth/login`. Controller tidak boleh query Eloquent. Skema hanya dari ERD. |

Kode Shop / Blog / HR / `Team` adalah sisa demo Filament. Jangan dijadikan sumber nama kolom, role, tenant, atau response JSON.

## Setup lokal

App dan Redis di **Laragon**. PostgreSQL di **Docker** (port host `5434`).

```bash
docker compose up -d
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan serve
```

Koneksi database (sudah di `.env.example`): `DB_HOST=127.0.0.1`, `DB_PORT=5434`, `DB_DATABASE=ssb`.

Seeder saat ini mengisi data **demo Filament** plus satu tenant `ssb-demo`. Jangan anggap itu data produksi.

Akun seed:

- Email: `admin@filamentphp.com`
- Password: `demo.Filament@2021!`

Panel:

- Pengelola SaaS / demo: [http://127.0.0.1:8000/admin](http://127.0.0.1:8000/admin)
- Admin SSB (tenant `ssb-demo`): [http://127.0.0.1:8000/app/ssb-demo](http://127.0.0.1:8000/app/ssb-demo)

## Untuk AI / coding assistant

- Sumber kebenaran skema: `docs/ERD_SIMS-SSB.md`, bukan migrasi Shop/HR.
- Sumber kebenaran API: `docs/API_CONTRACT_SIMS-SSB.md`. Jangan invent endpoint atau format response.
- Template kode API: `app/Http/Controllers/Api/V1/AuthController.php` (Service-Repository + `ApiResponse`). Modul baru meniru file itu.
- Skill Laravel Boost boleh dipakai untuk syntax Laravel/Filament. Untuk **arsitektur API SIMS**, aturan di `.cursor/rules/sims-ssb.mdc` menang atas “ikuti pola file sibling di Filament demo”.
