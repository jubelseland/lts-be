# Queue worker staging

Queue worker (`liga-topskor-queue-staging`) dikelola otomatis oleh deployment script di VPS, `/srv/platform/scripts/deploy/liga-topskor-staging.sh`. Worker mengikuti image backend (tag SHA yang sama) di setiap deployment.

GitHub Actions hanya memanggil script tersebut dengan SHA commit; lifecycle worker tidak diatur di workflow. **Rilis normal tidak memerlukan langkah manual.**

Command di bawah hanya untuk troubleshooting dan maintenance. Selama worker mati, job tetap tersimpan di tabel `jobs` dan diproses setelah worker hidup lagi. Push notifikasi yang lebih tua dari 60 menit tidak dikirim.

## Persiapan sesi

```bash
cd /srv/platform/applications/staging/liga-topskor
dc() { docker compose --project-name liga-topskor-staging --env-file .deploy.env "$@"; }
dc config --quiet
```

Samakan opsi `dc` (`-f`, `--env-file`) dengan yang dipakai deployment script. Peringatan "variable is not set" dari `config` berarti opsinya belum sama.

## Periksa worker

```bash
docker ps -a --filter name=liga-topskor-queue-staging --format 'table {{.Names}}\t{{.State}}\t{{.Status}}\t{{.Image}}'
docker inspect liga-topskor-queue-staging --format 'signal={{.Config.StopSignal}} grace={{.Config.StopTimeout}} cmd={{json .Config.Cmd}}'
```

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

## Maintenance: stop dengan aman

Jangan lakukan saat deployment sedang berjalan. Deployment berikutnya mengelola worker lagi.

```bash
docker stop --signal SIGTERM -t 630 liga-topskor-queue-staging
docker inspect liga-topskor-queue-staging --format 'exit={{.State.ExitCode}}'
```

`exit=0` berarti job berjalan sudah selesai. `exit=137` berarti worker dimatikan paksa; periksa `queue:failed`. Perintah ini bisa menunggu hampir 10 menit jika sedang ada import. Jangan kurangi `-t`.

Pakai `--signal SIGTERM` secara eksplisit. Image aplikasi mewarisi `STOPSIGNAL SIGWINCH` dari Apache, dan `queue:work` mengabaikan sinyal itu.

## Troubleshooting: recreate manual

Pakai hanya jika worker mati atau image-nya tidak sama dengan backend. Jangan `docker start` container lama jika image-nya sudah usang.

Cari path lock milik deployment script, lalu isi `DEPLOY_LOCK`:

```bash
grep -nE 'flock|LOCK' /srv/platform/scripts/deploy/liga-topskor-staging.sh
```

```bash
(
  set -euo pipefail
  DEPLOY_LOCK=            # isi dengan path lock dari deployment script
  exec 9>>"${DEPLOY_LOCK:?path lock belum diisi}"
  flock -n 9 || { echo 'Deployment masih berjalan. Worker tidak diaktifkan.' >&2; exit 1; }

  health="$(docker inspect -f '{{.State.Health.Status}}' liga-topskor-staging)"
  [ "$health" = healthy ] || { echo "Backend belum healthy: $health" >&2; exit 1; }

  dc up -d --no-deps --force-recreate queue
)
```

Jika deployment script tidak memakai `flock`, sesuaikan dua baris lock dengan mekanisme yang dipakainya.

## Syarat konfigurasi Compose di server

Worker dan scheduler harus berhenti dengan `SIGTERM`. Tanpa ini, langkah stop worker saat deployment menunggu sampai grace period habis lalu mematikannya paksa.

```yaml
services:
  scheduler:
    stop_signal: SIGTERM
  queue:
    stop_signal: SIGTERM
    stop_grace_period: 630s
```

- `command` service `queue` harus langsung menjalankan `php artisan queue:work ...`. Jika dibungkus `sh -c`, awali dengan `exec` agar PHP menjadi PID 1 dan menerima sinyal.
- Pertahankan `DB_QUEUE_RETRY_AFTER=660` (harus lebih besar dari timeout import 600 detik).
- Jangan ubah `STOPSIGNAL` di Dockerfile. Apache pada `app` memang memakai `SIGWINCH`.

## Jika deploy gagal atau dibatalkan di tengah jalan

Membatalkan run GitHub tidak menjamin script di VPS ikut berhenti. Periksa dulu sebelum menjalankan ulang:

```bash
pgrep -af liga-topskor-staging.sh
docker ps -a --filter name=liga-topskor --format 'table {{.Names}}\t{{.Status}}\t{{.Image}}'
docker exec liga-topskor-staging php artisan migrate:status | tail -n 15
```

Jika script sudah tidak berjalan tetapi worker masih mati atau memakai image berbeda, gunakan recreate manual di atas.

Saat menjalankan ulang deploy job, pastikan SHA-nya adalah commit `dev` terbaru. Run lama akan men-deploy image lama.
