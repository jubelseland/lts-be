# Platform Application Logs

## Purpose

The Platform panel provides a read-only view of Laravel application logs at `/platform/application-logs`. It reads the existing Laravel Daily channel files from `storage/logs`; it does not copy logs into PostgreSQL or introduce another service.

The default `stack` channel uses the `daily` channel. API, Platform, Tenant, PWA, authentication, payment, queue, and scheduled-job code that uses Laravel's default logger writes to the same channel. A separately configured channel or a process that does not share the application log volume is outside this viewer's scope.

## Storage and Docker

The repository's original Compose file defined PostgreSQL only. An optional `application` profile now builds the existing Docker runtime and mounts the named volume `liga-top-skor-application-logs` at `/var/www/html/storage/logs`. The Dockerfile also declares that directory as a volume. Recreating or restarting the application container preserves files in the named volume; `docker compose down -v` or manual volume removal deletes it.

To run the repository Compose application profile in a development environment:

```sh
docker compose --profile application up -d --build application
```

The profile requires a configured `.env` file and the PostgreSQL service in this Compose project. The application port binds to loopback by default (`127.0.0.1:8080`).

To inspect the volume while the application is down, use `docker volume inspect liga-top-skor-application-logs` to find its mount path. With Docker's default data root, files are under `/var/lib/docker/volumes/liga-top-skor-application-logs/_data`. The volume can also be mounted read-only in a temporary utility container.

The staging workflow calls an external VPS deployment script that is not present in this repository. No production deployment or staging-script change was made. Before production use, that script must mount this same persistent volume for every Laravel process that should appear in the viewer, including separately run queue workers. This keeps VPS-side access available while the application process is down.

## Retention and disk use

Configure these environment values:

```dotenv
LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DAILY_DAYS=30
LOG_MAX_DISK_MB=1024
```

Daily rotation retains the configured number of days (30 by default). Laravel's existing scheduler is configured to run `application-logs:prune` daily at 03:30. The command removes expired Laravel daily files and then removes the oldest archived files if the configured disk ceiling is exceeded. It always keeps the current day's active file; therefore the ceiling is a cleanup target, not a hard filesystem quota. The Compose Docker JSON logs are separately bounded to three files of 10 MB each.

Run cleanup manually with:

```sh
php artisan application-logs:prune
```

The size cleanup schedule depends on the deployment already invoking Laravel's scheduler. Daily-channel retention remains configured at the Monolog channel as well.

## Viewer behavior and security

- Shows timestamp, level, channel/source, and a sanitized summary for all eight standard log levels.
- Supports text search, level, date range, and pagination. It streams daily files and reads only details on demand; scan work is proportional to the selected date range and matching files.
- Detail reads are limited to canonical Laravel daily filenames inside the configured log directory and the retention window. Detail output is capped at 256 KiB.
- Copy Log copies the displayed sanitized detail. The page does not expose file paths, arbitrary file reads, delete actions, or write endpoints.
- Log messages, structured context, exceptions, and stack traces are sanitized before the default daily logger writes them. The viewer sanitizes content again, including older files. The default stack channel ignores handler exceptions so a disk logging failure does not propagate through normal default-channel logging calls.
- This is best-effort secret redaction based on sensitive field names and common credential patterns, not a guarantee against every secret embedded in arbitrary free text. Do not deliberately log credentials.

## Access control

The page is registered only in the Platform panel. Every active `PlatformUser` can access the read-only viewer; inactive accounts are denied. No additional permission flag or CLI grant command is required. This does not alter Tenant or LTS authorization.

## Verification

- Focused feature tests cover active/inactive Platform access, search, level/date filters, safe details, pagination, path and retention boundaries, redaction, and cleanup.
- `docker compose --profile application config --quiet` validates Compose configuration.
- A disposable Docker named-volume check wrote a file in one container and read it after that container exited from a second container.
- Production persistence remains unverified until the external staging/production deployment script mounts the named volume. No deployment was performed.
