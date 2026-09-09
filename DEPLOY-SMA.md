# ProjeQtOr tester-env deployment notes

## Quick start

From this directory (baseline: official projeqtorV13.0.2.zip,
SHA-256 `afdc3da3…196dfb3`, commit-equivalent pinned by zip hash):

```bash
./tester-env deploy   # build source image, start app+db, init schema if needed
./tester-env seed     # idempotent: Apollo Website Refresh project + activity
./tester-env verify   # HTTP 200 + 1 project + 1 activity
./tester-env reset    # compose down -v + remove tool/parametersLocation.php
./tester-env status   # compose ps + URL
./tester-env logs     # last 100 lines (app+db)
```

## Build

- Base image: `php:8.3-apache` (see `Dockerfile`), built from editable source.
- PHP extensions: `gd` (freetype+jpeg), `mbstring`, `pdo_mysql`, `xml`, `zip`;
  `docker/php.ini` copied to `projeqtor.ini`; `rewrite` module enabled.
- DB: `mariadb:11.4` with `--innodb-default-row-format=dynamic` (ProjeQtOr
  needs DYNAMIC row format for wide indexes).
- Compose overlay: `docker-compose.tester-env.yml` (corpus convention).
  Image name `${IMAGE_TAG:-tester-env-projeqtor:dev}`; `RUN_ID` only scopes
  container/volume names, never the image name.

## Credentials / ports

- URL: `http://localhost:8093/` (override with `PORT=...`).
- App login: `admin` / `admin` (ProjeQtOr default after fresh install).
- DB root password: `tester-env-root` (override with `DB_ROOT_PASSWORD=...`).

## Seed profile

`./tester-env seed` inserts idempotently (guarded by `NOT EXISTS`):

- Project `Apollo Website Refresh` (deterministic tester-env project,
  first `Project`-scope type found, color `#545381`).
- Activity `Confirm homepage copy` under that project
  (deterministic tester-env activity).
- `verify` asserts exactly 1 + 1 rows. Fresh install yields 347 tables.

## Reset behavior

`./tester-env reset` runs `compose down -v` (removes only this stack's
app-files/db-data volumes) and deletes the generated
`tool/parametersLocation.php`. It never touches `chromium-ls*` containers
or the `alevern/chromium-browser` image. Re-deploy then re-seed to return
to the verified state.

## Deploy-time generated config

`install()` (first `deploy`) posts the `configCheck.php` form against
MariaDB (`db:3306`, root password above), writes
`tool/parametersLocation.php` pointing at
`/var/www/html/files/config/parameters.php`, then runs `db/maintenance.php`
via CLI to create the full schema (`DATABASE UPDATE COMPLETED`). The file is
git-ignored, as is runtime `files/` content (see `.gitignore`).

## Browser-smoke notes

Prior `browser-checker` verdict: PASS. Login as admin/admin works; seeded
project `Apollo Website Refresh` and activity `Confirm homepage copy` are
visible in the UI; creating Ticket #1 persists. No browser check was run as
part of the rename; this file only records the earlier evidence.
