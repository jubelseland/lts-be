# Queue worker staging (dikelola manual)

GitHub Actions hanya men-deploy `app` dan `scheduler`. Queue worker (`liga-topskor-queue-staging`) dihentikan dan dibuat ulang lewat terminal VPS.

Urutan setiap rilis: **stop worker → push/merge ke `dev` → tunggu run GitHub Actions hijau → recreate worker.** Selama worker mati, job tetap tersimpan di tabel `jobs` dan diproses setelah worker hidup lagi. Push notifikasi yang lebih tua dari 60 menit tidak dikirim.

## Persiapan sesi

```bash
cd /srv/platform/applications/staging/liga-topskor
dc() { docker compose --project-name liga-topskor-staging --env-file .deploy.env "$@"; }
dc --profile queue-worker config --quiet
```

Samakan opsi `dc` (`-f`, `--env-file`) dengan yang dipakai `/srv/platform/scripts/deploy/liga-topskor-staging.sh`. Peringatan "variable is not set" dari `config` berarti opsinya belum sama.

## Periksa worker

```bash
docker ps -a --filter name=liga-topskor-queue-staging --format 'table {{.Names}}\t{{.State}}\t{{.Status}}\t{{.Image}}'
docker inspect liga-topskor-queue-staging --format 'signal={{.Config.StopSignal}} grace={{.Config.StopTimeout}} cmd={{json .Config.Cmd}}'
```

## Stop dengan aman

```bash
docker stop --signal SIGTERM -t 630 liga-topskor-queue-staging
docker inspect liga-topskor-queue-staging --format 'exit={{.State.ExitCode}}'
```

`exit=0` berarti job berjalan sudah selesai. `exit=137` berarti worker dimatikan paksa; periksa `queue:failed`. Perintah ini bisa menunggu hampir 10 menit jika sedang ada import. Jangan kurangi `-t`.

Pakai `--signal SIGTERM` secara eksplisit. Image aplikasi mewarisi `STOPSIGNAL SIGWINCH` dari Apache, dan `queue:work` mengabaikan sinyal itu.

## Recreate setelah deploy berhasil

Jangan `docker start` container lama, karena container itu masih memakai image lama.

Cari path lock milik deploy script, lalu isi `DEPLOY_LOCK`:

```bash
grep -nE 'flock|LOCK' /srv/platform/scripts/deploy/liga-topskor-staging.sh
```

```bash
(
  set -euo pipefail
  DEPLOY_LOCK=            # isi dengan path lock dari deploy script
  exec 9>>"${DEPLOY_LOCK:?path lock belum diisi}"
  flock -n 9 || { echo 'Deployment masih berjalan. Worker tidak diaktifkan.' >&2; exit 1; }

  health="$(docker inspect -f '{{.State.Health.Status}}' liga-topskor-staging)"
  [ "$health" = healthy ] || { echo "Backend belum healthy: $health" >&2; exit 1; }

  dc --profile queue-worker up -d --no-deps --force-recreate queue
)
```

Jika deploy script tidak memakai `flock`, sesuaikan dua baris lock dengan mekanisme yang dipakainya.

## Pastikan worker sama dengan backend

```bash
for container in liga-topskor-staging liga-topskor-scheduler-staging liga-topskor-queue-staging; do
  docker inspect "$container" --format '{{.Name}} {{.State.Status}} {{.Config.Image}}'
done

docker exec liga-topskor-queue-staging php artisan config:show queue.connections.database.retry_after
docker exec liga-topskor-queue-staging php artisan config:show services.firebase.project_id
```

Ketiga container harus memakai tag SHA yang sama. `retry_after` harus `660`, dan project ID Firebase harus sama dengan backend.

## Pantau

```bash
docker logs -f --tail 200 liga-topskor-queue-staging
docker exec liga-topskor-staging php artisan queue:monitor database:default
docker exec liga-topskor-staging php artisan queue:failed
```

Setelah penyebabnya diperbaiki, ulangi job gagal satu per satu dengan `php artisan queue:retry <uuid>`. Jangan jalankan `queue:clear` atau `queue:flush`; keduanya menghapus data.

## Konfigurasi Compose di server

Tambahkan ke service yang sudah ada di Compose file VPS. Jangan ganti definisi lainnya.

```yaml
services:
  scheduler:
    stop_signal: SIGTERM
  queue:
    profiles: ["queue-worker"]
    stop_signal: SIGTERM
    stop_grace_period: 630s
```

- `command` service `queue` harus langsung menjalankan `php artisan queue:work ...`. Jika dibungkus `sh -c`, awali dengan `exec` agar PHP menjadi PID 1 dan menerima sinyal.
- Pertahankan `DB_QUEUE_RETRY_AFTER=660` (harus lebih besar dari timeout import 600 detik).
- `.env` dan `.deploy.env` tidak boleh berisi `COMPOSE_PROFILES=queue-worker`.
- Jangan ubah `STOPSIGNAL` di Dockerfile. Apache pada `app` memang memakai `SIGWINCH`.

## Patch deploy script VPS (sekali saja)

Skrip tidak ada di repository, jadi terapkan langsung pada skrip aslinya setelah membuat salinan cadangan.

1. Hapus blok `STOP QUEUE WORKER BEFORE MIGRATION`.
2. Hapus semua langkah start, tunggu, dan verifikasi queue, termasuk di dalam rollback.
3. Tambahkan fungsi berikut. Panggil setelah deployment lock diperoleh dan **sebelum** trap rollback aktif, lalu panggil sekali lagi tepat sebelum `DATABASE MIGRATION`.
4. Pada aktivasi image dan rollback, sebut service secara eksplisit: `up -d --no-deps app scheduler`. Tanpa `--profile` dan tanpa `queue`.
5. Lock, verifikasi OCI, inisialisasi storage, migration, health check, dan rollback tetap.

```bash
assert_queue_worker_stopped() {
    local active
    active="$(docker ps --quiet \
        --filter 'name=^/liga-topskor-queue-staging$' \
        --filter status=running --filter status=restarting --filter status=paused)" || exit 1

    if [ -n "$active" ]; then
        echo 'ERROR: queue worker LTS masih berjalan. Deploy dihentikan sebelum migration.' >&2
        echo 'Jalankan: docker stop --signal SIGTERM -t 630 liga-topskor-queue-staging' >&2
        echo 'Setelah itu jalankan ulang deploy job.' >&2
        exit 1
    fi
}
```

## Jika deploy gagal atau dibatalkan di tengah jalan

Membatalkan run GitHub tidak menjamin skrip di VPS ikut berhenti. Periksa dulu sebelum menjalankan ulang:

```bash
pgrep -af liga-topskor-staging.sh
docker ps -a --filter name=liga-topskor --format 'table {{.Names}}\t{{.Status}}\t{{.Image}}'
docker exec liga-topskor-staging php artisan migrate:status | tail -n 15
```

Saat menjalankan ulang deploy job, pastikan SHA-nya adalah commit `dev` terbaru. Run lama akan men-deploy image lama.
