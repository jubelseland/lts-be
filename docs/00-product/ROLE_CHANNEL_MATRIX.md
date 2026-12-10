# Role & Channel Matrix — Liga Top Skor

**Snapshot implementasi:** 24 Oktober 2026. Acuan utama: `ActorContextResolver`, `ApiAccess`, `AuthService`, `PermissionCatalog`, dan route API pada source repo.

| Aktor | Sumber identitas | Panel Platform | Panel tenant | PWA/API |
|---|---|---:|---:|---|
| Superadmin | `platform_users` | Ya | Tidak | Tidak |
| Admin | `users` + role `admin` | Tidak | Semua modul | Endpoint shared dan path Employee mengizinkan admin; aksi tetap memeriksa actor/permission |
| Pelatih | `users` + role `pelatih` + Employee/CoachProfile | Tidak | Baseline permission, ditambah sesuai role | Coach |
| Pegawai/official | `users` + Employee + role custom | Tidak | Sesuai permission | Employee |
| Siswa | `users` + Student + role `siswa` | Tidak | Tidak | Student |
| Wali | `student_guardians` | Tidak | Tidak | Tidak |

## Role dan permission

Role sistem `admin`, `pelatih`, dan `siswa` dilindungi dari penghapusan. Permission didefinisikan di `database/seeders/PermissionCatalog.php`. Admin mendapat seluruh katalog; baseline pelatih berasal dari `coachBaseline()`; role custom hanya mendapat permission yang ditetapkan. Satu User boleh punya banyak role, dengan permission efektif sebagai gabungan. Setiap resource tetap menjalankan batas tenant, assignment, atau ownership.

## Pemilihan actor PWA

`ActorContextResolver` menghasilkan:

- `student` jika User mempunyai Student;
- `coach` jika mempunyai CoachProfile dan role `pelatih`;
- `employee` jika mempunyai Employee dalam tenant yang sama serta role `admin` atau role custom.

Satu konteks dapat dipilih otomatis. Jika ada lebih dari satu, request domain harus membawa `active_actor` pada body/query atau header `X-Active-Actor`. Nilai yang diizinkan: `student`, `coach`, `employee`. `AuthSessionResource` mengembalikan `roles`, `permissions`, `actor_contexts`, `active_actor`, dan profil terkait. Role admin tidak membuat menu PWA Admin tersendiri. Middleware mengizinkan path Employee lewat pengecualian berbasis path; controller tetap memeriksa identitas Employee atau permission pada aksi terkait. `GET /auth/me` dan `POST /auth/logout` tidak mendapat pengecualian admin, sedangkan `GET /pwa/me` mendapatkannya.

## Login dan batas kanal

API login password mencari email, username, atau NISN Student terhubung. Passkey punya endpoint login/register sendiri. Sanctum bearer token dipakai setelah autentikasi. Panel Platform dan tenant memakai mekanisme login web Filament. Tidak ada login Guardian dan tidak ada REST public registration. Detail route ada di [PWA API Contract](../02-contract/PWA_API_CONTRACT_BY_ROLE_AND_MENU.md).
## Cakupan aksi per aktor

| Domain | Student | Coach | Employee/official | Admin tenant |
|---|---|---|---|---|
| Profil sendiri | Student terhubung | CoachProfile sendiri | Employee sendiri | Panel tenant; `pwa/me` shared |
| Sesi latihan | Jadwal dan sesi tim/turnamen relevan | Sesi assignment; check-in, buka/tutup absensi siswa | Operasional sesi bila permission terkait | Panel dan aksi Employee yang lolos identitas/permission |
| Absensi | Scan QR atau GPS/selfie untuk sesi sendiri | GPS/selfie per sesi; melihat/memperbarui absensi siswa dalam scope | GPS/selfie harian; aksi sesi bila permission | Override/pengelolaan melalui panel |
| Izin | Ajukan dan lihat izin sendiri | Review izin siswa tim; izin diri sebagai Employee | Izin diri; review bila permission | Review melalui panel atau aksi Employee yang diizinkan |
| Cedera | Laporkan dan lihat milik sendiri | Review siswa tim | Review bila permission | Review melalui panel atau aksi Employee yang diizinkan |
| Tagihan | Lihat tagihan sendiri, ajukan pembayaran | Tidak ada menu tagihan pribadi Coach | Tidak ada menu tagihan pribadi Employee | Mengelola tagihan/pembayaran melalui panel |
| Marketplace buyer | Katalog, cart, favorit, order sendiri | Fungsi buyer yang sama | Tergantung actor buyer yang diterima controller | Route shared lolos middleware, tetapi katalog dan checkout sama-sama memanggil pemeriksaan buyer Student/Coach |

`api-access:allow-admin` dipasang pada route shared. `EnsureApiAccess` juga mengizinkan admin pada path `pwa/employee/*` walau group Employee tidak menulis parameter itu secara eksplisit. Login admin dapat berhasil, tetapi `auth/me` dan `auth/logout` masih ditolak oleh middleware untuk role admin; `pwa/me` dapat dipakai untuk mengambil sesi. Ini adalah ketidakkonsistenan route yang perlu diketahui integrator.

Hak web dan hak PWA tidak identik. Kode permission dari role menentukan aksi panel dan sebagian aksi operasional Employee; konteks actor menentukan profil domain yang boleh dipakai. Tenant dan kepemilikan record tetap divalidasi setelah route lolos middleware.
