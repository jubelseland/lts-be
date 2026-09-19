# Contributing Guide — SIMS-SSB Backend

Baca [README.md](README.md) dulu. Repo ini starter Filament; kode API baru wajib mengikuti `docs/architecture.md`, bukan folder Shop/Blog/HR.

## Sebelum mulai

1. Baca `docs/architecture.md` (API = Service-Repository) dan `docs/ERD_SIMS-SSB.md`.
2. `composer install`, copy `.env.example` ke `.env`, `php artisan key:generate`.
3. `docker compose up -d` lalu `php artisan migrate`. Seeder existing adalah data demo Filament, bukan dummy SIMS.

## Branch

Dari `main`:

- `feature/nama-fitur` — mis. `feature/skill-assessment-api`
- `fix/nama-bug`
- `chore/nama-tugas`

## Commit (Conventional Commits)

```
feat: tambah endpoint generate tagihan bulanan
fix: perbaiki validasi tanggal lahir siswa
chore: update dependency larastan
docs: update architecture.md soal repository pattern
```

## Sebelum pull request

```bash
composer pint           # Laravel Pint
composer test:phpstan   # PHPStan/Larastan
composer test:pest      # Pest
```

`composer test` menjalankan Pest lalu PHPStan.

## Checklist PR

- [ ] `composer pint`, `composer test:phpstan`, `composer test:pest` lolos
- [ ] Endpoint API baru memakai Service-Repository — tidak ada Eloquent di Controller
- [ ] Tidak meniru model/tabel Shop, Blog, HR, atau `Team` untuk domain SIMS
- [ ] Response mengikuti `docs/API_CONTRACT_SIMS-SSB.md`; endpoint baru/berubah sudah di-update di file itu
- [ ] Skema mengikuti `docs/ERD_SIMS-SSB.md`
- [ ] Ada test happy path + 1 skenario gagal (validasi/akses)

## Review

Minimal 1 approval sebelum merge ke `main`. Perubahan pembayaran atau data sensitif perlu review ekstra.
