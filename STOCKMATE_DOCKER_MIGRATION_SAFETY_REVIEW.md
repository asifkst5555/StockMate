# StockMate Docker Migration — Plan Correction & Safety Review

**Date:** 2026-12-18  
**Execution Mode:** Strict Read-Only Inspection & Planning (zero containers stopped/modified, zero volumes/networks changed, zero source files modified)  
**Source Path:** `/Users/macminim4/Projects/Stock_Mate` (and symlink `/Users/macminim4/Projects/digital-inventory-with-pos`)  
**Target Path:** `/Users/macminim4/Projects/StockMate_Final`

---

## 1. Current State and Evidence

### Running Containers (Observed via `docker ps` & `docker inspect`)
| Container | Image & Immutable ID | Compose Project & Config | Bind Mounts & Mode | Network(s) & IP(s) | Host Ports |
|---|---|---|---|---|---|
| `digital_inventory_pos_app` | `stock_mate-app:latest` (`sha256:f3fb79465d7d4c0834be21733ab6f31bf173aef1ddc6130de2aff79280c3cd8e`) | `stock_mate` (`/Users/macminim4/Projects/Stock_Mate/docker-compose.local.yml`) | `/Users/macminim4/Projects/Stock_Mate` -> `/var/www/html` (`rw`) | `digital-inventory-with-pos_default` (`172.18.0.2`), `stock_mate_default` (`172.19.0.2`) | `127.0.0.1:8000->8000` |
| `digital_inventory_pos_mysql` | `mysql:8.0` (`sha256:7dcddc01f13bab2f15cde676d44d01f61fc9f99fe7785e86196dfc07d358ae2b`) | `digital-inventory-with-pos` (`/Users/macminim4/Projects/digital-inventory-with-pos/docker-compose.local.yml`) | Volume `digital-inventory-with-pos_digital_inventory_pos_mysql_data` -> `/var/lib/mysql` (`rw`) | `digital-inventory-with-pos_default` (`172.18.0.3`, alias `mysql`) | `127.0.0.1:3306->3306` |
| `digital_inventory_pos_shadow_runner` | `docker-shadow_runner:latest` (`sha256:7e07ff7e94c29a30e4943fe9dd108b99f9379a4cddbcf21a2bb0ef1fb961e4d2`) | `docker` (`/Users/macminim4/Projects/digital-inventory-with-pos/docker/docker-compose.shadow.yml`) | `digital-inventory-with-pos` -> `/var/www/html` (`ro`); `.secrets/ed25519_runner_verify.pub` -> `/run/secrets/ed25519_runner_verify_pub` (`ro`); `/tmp/stockmate_runner_{cache,sessions}` (`rw`) | `stockmate_shadow_net` (`internal: true`, `172.28.0.2`) | None |
| `digital_inventory_pos_shadow_mysql` | `mysql:8.0` (`sha256:7dcddc01f13bab2f15cde676d44d01f61fc9f99fe7785e86196dfc07d358ae2b`) | `docker` (`/Users/macminim4/Projects/digital-inventory-with-pos/docker/docker-compose.shadow.yml`) | `.secrets/shadow_db_password.secret` & `.secrets/shadow_root_password.secret` (`ro`); Volume `docker_stockmate_shadow_mysql_data` -> `/var/lib/mysql` (`rw`) | `stockmate_shadow_net` (`internal: true`, `172.28.0.3`, alias `mysql_shadow`) | None |

### Active Docker Volumes
1. `digital-inventory-with-pos_digital_inventory_pos_mysql_data` (Created `2026-11-22T18:50:56Z`) — **ACTIVE** on `digital_inventory_pos_mysql`. Contains 5 non-system databases:
   - `digital_inventory_pos`: `103` tables, `28.55 MB` (`583` users, `163` stores, `1100` products, `194` sales; `migrations` applied up through `2026_12_05_190000_add_store_foundation_to_warehouses_table`)
   - `digital_inventory_pos_test`: `21` tables, `0.33 MB`
   - `digital_inventory_pos_testing`: `110` tables, `4.97 MB`
   - `stockmate_staging_p2`: `103` tables, `19.00 MB`
   - `stockmate_test`: `110` tables, `4.66 MB`
2. `stock_mate_digital_inventory_pos_mysql_data` (Created `2026-11-29T07:40:30Z`) — **DETACHED/UNUSED** (not mounted by any container; leave untouched).
3. `docker_stockmate_shadow_mysql_data` (Created `2026-11-28T07:01:22Z`) — **ACTIVE** on `digital_inventory_pos_shadow_mysql`. Contains `digital_inventory_pos_shadow_test` (`0` tables, initialized with `shadow_tester` credentials).

### Symlink & Runtime Environment Dependencies
- `/Users/macminim4/Projects/digital-inventory-with-pos` -> `/Users/macminim4/Projects/Stock_Mate`
- `/Users/macminim4/Projects/Stock_Mate/public/storage` -> `../storage/app/public` *(not yet present in `StockMate_Final`)*
- `/Users/macminim4/Projects/Stock_Mate/.env` (`APP_ENV=local`, `APP_URL=http://127.0.0.1:8000`, `DB_CONNECTION=mysql`, `DB_HOST=mysql`, `DB_PORT=3306`, `DB_DATABASE="digital_inventory_pos"`, `DB_USERNAME="root"`, `FILESYSTEM_DISK=local`, `MEDIA_DISK=public`, `QUEUE_CONNECTION=sync`) *(not yet present in `StockMate_Final`)*
- `/Users/macminim4/Projects/Stock_Mate/.secrets/` (`0700` dir) and `/Users/macminim4/Projects/Stock_Mate/scripts/` *(not yet present in `StockMate_Final`)*

---

## 2. Corrected Runtime Data Inventory (`Stock_Mate` vs `StockMate_Final`)

Correction from previous plan: `public/uploads/sales/` was omitted from the earlier summary path list, and `storage/app/backups/` + `storage/app/private/` were checked only superficially. Below is the **complete verified inventory** cross-referenced against the live `digital_inventory_pos` database tables (`system_backups`, `store_backups`, `product_imports`, `media`):

| Directory / Path | `Stock_Mate` State | `StockMate_Final` State | DB / Runtime Evidence | Classification | Phase A Action |
|---|---|---|---|---|---|
| `storage/app/backups/` | `202` `.smb` files under `system/` (`8,985,246,114` B / `8.37 GiB`, Nov 26–29 2026) | Absent (`0` files) | `digital_inventory_pos.system_backups` has `28` rows: `3` `completed` rows (`id=1078, 1093, 1294`, totaling `191,736,063` B / `~183 MiB`) exist on disk; `25` are `0`-byte `failed`/`in_progress` rows. Remaining `~199` `.smb` files (`~8.79 GB`) have no DB row (orphaned PHPUnit/recovery test runs). | **Mixed:** `3` DB-referenced `.smb` files (`183 MiB`) = **Required DB-linked backup data**; remaining `~199` `.smb` files = **Test artifacts** | Copy the `3` DB-referenced `.smb` files (`system_backup_20261127_072832_*`, `073101_*`, `085638_*`) into `StockMate_Final/storage/app/backups/system/`. Retain remaining `~199` in `Stock_Mate` until final retirement. |
| `storage/app/private/` | `18,673` files (`2,051,190,006` B / `1.91 GiB`) across `1,455` top entries | `1` PDF (`25,648` B, from Phase 5 PHPUnit) | `digital_inventory_pos.store_backups` (`14` rows, `store_id=1`) maps to `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1/` (`4` files, `118,767` B on disk). `product_imports` has `2` failed historical rows (`42446254-.../`, `0` files on disk). `operational/restore_guard_state.json` (`463` B, `IDLE`) + `locks/system_restore.lock` (`107` B) = operational state. `tenant-1062/`, `tenant-1063/`, `pf-qa-tenant/`, `pg-qa-tenant/`, `rcpt-qa/` (`58` PDFs, `~1.7 MiB`) = local QA exports. `journals/` (`35` `.wal`, `1.37 GB`), `media/` (`16,927` test zips/jsonl, `419 MB`), `459` UUID dirs, `tenant_test_*`, `tenant_unified_*`, `tenant_hard_a_*`, `p0_tA_*` = PHPUnit test leftovers. | **Mixed:** `f58e82d5-.../`, `operational/`, `locks/`, and QA PDF dirs = **DB-linked / operational data** (`~1.8 MiB`); `journals/`, `media/`, UUID & `test_*` dirs = **Test artifacts** (`~1.91 GiB`) | Copy `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1/`, `operational/`, `locks/`, and QA export dirs (`tenant-1062`, `tenant-1063`, `pf-qa-tenant`, `pg-qa-tenant`, `rcpt-qa`) to `StockMate_Final/storage/app/private/`. |
| `storage/backups/` | `2` files (`1,423,183` B) in `phase_b_pre_backfill_20261124_180206/` (`digital_inventory_pos_20261124_180206.sql`, `barcode_demo.png`) | Absent (`0` files) | Pre-backfill local DB snapshot from Nov 24 2026. | **Valuable local backup** | Copy `storage/backups/` completely to `StockMate_Final/storage/backups/`. |
| `storage/app/public/` | `.gitignore` (`14` B) | `.gitignore` (`14` B) | Empty runtime public storage disk target. | **Required runtime mount dir** | Already matches; preserve directory. |
| `storage/app/mpdf/` | `68` files (`2,479,494` B) in `ttfontdata/` | `22` files (`814,067` B) in `ttfontdata/` | mPDF compiled font-metric cache (auto-generated at runtime, gitignored). | **Runtime cache (safe to sync)** | Sync `storage/app/mpdf/` from `Stock_Mate` to avoid cold font-cache regeneration. |
| `storage/fonts/` | `19` files (`106,346,721` B): `15` `.ufm`/`.json` + `4` `arial_unicode_ms_*.ttf` (`89,162,028` B) | `15` files (`17,184,693` B): missing the `4` `.ttf` files | `/storage/fonts/*.ttf` is gitignored; DomPDF/mPDF requires the `.ttf` binaries for Unicode PDF rendering. | **Required runtime font assets** | Copy the `4` `arial_unicode_ms_*.ttf` files to `StockMate_Final/storage/fonts/`. |
| `public/uploads/` | `5,003` files (`26,480,913` B) across `15` subdirectories | `468` files (`12,844,380` B) across `9` tracked subdirectories | Tracked assets (`feature_image`, `freshmart`, `northstar`, `partner_img`, `service_icon`, `step_image`, `testimonial_image`, `why_choose_image`) match 100%. Missing in `StockMate_Final`: `media/` (`2,307` files, `13.18 MB`), `product_barcode/` (`1,382` files, `273 KB`), `sales/` (`828` extra files, `141 KB`), `brand_image/` (`10` files, `1.3 KB` — referenced by `media` table rows `161..235`), `main_product/` (`5` files, `10.7 KB`), `user_image/` (`1` file, `20.7 KB` — User 2 `admin@stockmate.com`), `settings/` (`1` file, `16` B). | **Required user/DB & runtime media** | Copy `brand_image/`, `main_product/`, `media/`, `product_barcode/`, `sales/`, `settings/`, and `user_image/` from `Stock_Mate/public/uploads/` into `StockMate_Final/public/uploads/` (all gitignored). |
| `public/storage` | Symlink `-> ../storage/app/public` | Absent | Laravel `storage:link` target for `public` disk URLs (`/storage/...`). | **Required runtime symlink** | Create relative symlink `public/storage -> ../storage/app/public` inside `StockMate_Final`. |

*(Note: `storage/countries/` matches 100% in both repos: `countries.json` and `states.json`.)*

---

## 3. Corrected MySQL Backup & Restore-Verification Procedure

### Authentication Evidence (No Credentials Exposed)
- `mysql.user` in `digital_inventory_pos_mysql` shows `root@%` and `root@localhost` using `caching_sha2_password` (plus internal `mysql.*` system accounts).
- `Stock_Mate/.env` specifies `DB_CONNECTION=mysql`, `DB_HOST=mysql`, `DB_PORT=3306`, `DB_DATABASE="digital_inventory_pos"`, `DB_USERNAME="root"`.
- **Correction:** Never pass `-p<password>` on the host CLI (avoids exposing passwords in process listings, shell history, and logs). Inside `digital_inventory_pos_mysql`, `$MYSQL_ROOT_PASSWORD` is already present in the container environment and can be passed internally via `MYSQL_PWD="$MYSQL_ROOT_PASSWORD"`.

### Backup Command (All 5 User Databases + Verification)
```zsh
BACKUP_DIR="/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218"
BACKUP_SQL="$BACKUP_DIR/mysql_all_databases_pre_docker_migration.sql"

docker exec digital_inventory_pos_mysql sh -c \
  'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -uroot --all-databases --single-transaction --routines --triggers --events --hex-blob' \
  > "$BACKUP_SQL"

ls -lh "$BACKUP_SQL"
tail -n 5 "$BACKUP_SQL"
grep -E "^CREATE DATABASE" "$BACKUP_SQL"
shasum -a 256 "$BACKUP_SQL" | tee "$BACKUP_SQL.sha256"
```
- **Verification Criteria:**
  1. Non-empty SQL file (`> 40 MB` expected across the 5 schemas totaling `~57.5 MB` data+index).
  2. Tail contains `-- Dump completed on`.
  3. `CREATE DATABASE` lines include all 5 user databases (`digital_inventory_pos`, `digital_inventory_pos_test`, `digital_inventory_pos_testing`, `stockmate_staging_p2`, `stockmate_test`).
  4. `shasum -a 256 -c "$BACKUP_SQL.sha256"` passes.

### Safe Restore-Verification Procedure (Separate Disposable Container Only)
Does **not** touch `digital_inventory_pos_mysql` or any named volume:
```zsh
docker run -d --rm --name stockmate-backup-verify-mysql \
  -e MYSQL_ROOT_PASSWORD=verify_tmp \
  -p 127.0.0.1:13308:3306 mysql:8.0

for i in $(seq 1 30); do
  docker exec stockmate-backup-verify-mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqladmin ping -h 127.0.0.1 --silent' && break
  sleep 2
done

docker exec -i stockmate-backup-verify-mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot' < "$BACKUP_SQL"

docker exec stockmate-backup-verify-mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "
  SELECT table_schema, COUNT(*) AS tables
  FROM information_schema.tables
  WHERE table_schema NOT IN (\"information_schema\",\"mysql\",\"performance_schema\",\"sys\")
  GROUP BY table_schema ORDER BY table_schema;
  SELECT (SELECT COUNT(*) FROM digital_inventory_pos.users) AS users,
         (SELECT COUNT(*) FROM digital_inventory_pos.stores) AS stores,
         (SELECT COUNT(*) FROM digital_inventory_pos.products) AS products,
         (SELECT COUNT(*) FROM digital_inventory_pos.sales) AS sales;"'

docker rm -f stockmate-backup-verify-mysql
```
Expected verification counts: `digital_inventory_pos` (`103` tables; `583` users, `163` stores, `1100` products, `194` sales), `digital_inventory_pos_test` (`21`), `digital_inventory_pos_testing` (`110`), `stockmate_staging_p2` (`103`), `stockmate_test` (`110`).

---

## 4. Resolved Docker Compose Comparison

Observed directly via `docker compose -f <file> config`:

| Attribute | Current Running Stack (`Stock_Mate` + `digital-inventory-with-pos`) | Default `StockMate_Final` (Unmodified Compose) | `StockMate_Final` + Proposed Overrides |
|---|---|---|---|
| **Local Compose Project Name** | `app`: `stock_mate`; `mysql`: `digital-inventory-with-pos` | `stockmate_final` | `stockmate_final` (with external volume/network bindings) |
| **App Service / Container** | `app` / `digital_inventory_pos_app` | `app` / `digital_inventory_pos_app` | `app` / `digital_inventory_pos_app` |
| **App Image (`--no-build`)** | `stock_mate-app:latest` (`sha256:f3fb79465d7d...`) | Would resolve to `stockmate_final-app` (**MISSING** — `--no-build` would fail!) | Override `image: stock_mate-app:latest` reuses `sha256:f3fb79465d7d...` directly |
| **App Bind Mount** | `/Users/macminim4/Projects/Stock_Mate:/var/www/html` (`rw`) | `/Users/macminim4/Projects/StockMate_Final:/var/www/html` (`rw`) | `/Users/macminim4/Projects/StockMate_Final:/var/www/html` (`rw`) |
| **MySQL Service / Container** | `mysql` / `digital_inventory_pos_mysql` (`mysql:8.0`, `sha256:7dcddc01f13b...`) | `mysql` / `digital_inventory_pos_mysql` (`mysql:8.0`) | `mysql` / `digital_inventory_pos_mysql` (`mysql:8.0`, `sha256:7dcddc01f13b...`) |
| **MySQL Named Volume** | `digital-inventory-with-pos_digital_inventory_pos_mysql_data` | `stockmate_final_digital_inventory_pos_mysql_data` (**DANGER: new empty volume!**) | `external: true`, `name: digital-inventory-with-pos_digital_inventory_pos_mysql_data` |
| **Local Network** | `digital-inventory-with-pos_default` (`mysql` + `app`), `stock_mate_default` (`app`) | `stockmate_final_default` (**DANGER: breaks `verify_shadow_environment.sh:27`!**) | `external: true`, `name: digital-inventory-with-pos_default` |
| **Shadow Compose Project** | `docker` (`docker-compose.shadow.yml`) | `docker` (`docker-compose.shadow.yml`) | `docker` (`docker-compose.shadow.yml` + `docker-compose.shadow.override.yml`) |
| **Shadow Runner Image (`--no-build`)** | `docker-shadow_runner:latest` (`sha256:7e07ff7e94c2...`) | `docker-shadow_runner:latest` (`sha256:7e07ff7e94c2...`) | Explicitly pinned `image: docker-shadow_runner:latest` (`sha256:7e07ff7e94c2...`) |
| **Shadow Bind Mounts** | `digital-inventory-with-pos:/var/www/html:ro`, `/tmp/stockmate_runner_{cache,sessions}` | `StockMate_Final:/var/www/html:ro`, `/tmp/stockmate_runner_{cache,sessions}` | `StockMate_Final:/var/www/html:ro`, `/tmp/stockmate_runner_{cache,sessions}` |
| **Shadow Volume** | `docker_stockmate_shadow_mysql_data` | `docker_stockmate_shadow_mysql_data` (implicit by dir name `docker/`) | `external: true`, `name: docker_stockmate_shadow_mysql_data` |
| **Shadow Network** | `stockmate_shadow_net` (`internal: true`, `172.28.0.0/16`) | `stockmate_shadow_net` (`internal: true`, `172.28.0.0/16`) | `stockmate_shadow_net` (`internal: true`, `172.28.0.0/16`) |

---

## 5. Volume & Network Safety Assessment

### Conditions That Could Create a New Empty Database Volume or Wrong Network
1. **Project Name Derivation:** `docker compose` prefixes non-external volumes and networks with `<project_name>_`. Running `docker-compose.local.yml` from `StockMate_Final/` without an override generates `stockmate_final_digital_inventory_pos_mysql_data` (empty!) and `stockmate_final_default`.
2. **Missing `external: true` on Shadow Volume if `-p` Changes:** If `docker-compose.shadow.yml` were ever invoked with `-p <other>`, Compose would create `<other>_stockmate_shadow_mysql_data`. Pinning `external: true` + `name: docker_stockmate_shadow_mysql_data` in `docker/docker-compose.shadow.override.yml` eliminates this risk.
3. **Accidental `down -v`:** Any `docker compose down -v` would destroy named volumes. Never use `-v` or `--volumes`.
4. **Missing `image:` Field on `app`:** Without `image: stock_mate-app:latest` in `docker-compose.override.yml`, `--no-build` fails looking for `stockmate_final-app`, and omitting `--no-build` would rebuild a new image unnecessarily.

### Proposed Override Validation
**`/Users/macminim4/Projects/StockMate_Final/docker-compose.override.yml`** (already gitignored at `.gitignore:36`):
```yaml
services:
  app:
    image: stock_mate-app:latest

volumes:
  digital_inventory_pos_mysql_data:
    external: true
    name: digital-inventory-with-pos_digital_inventory_pos_mysql_data

networks:
  default:
    external: true
    name: digital-inventory-with-pos_default
```
**`/Users/macminim4/Projects/StockMate_Final/docker/docker-compose.shadow.override.yml`** (gitignored if added to `.gitignore` or passed explicitly with `-f`, or see note below):
```yaml
services:
  shadow_runner:
    image: docker-shadow_runner:latest

volumes:
  stockmate_shadow_mysql_data:
    external: true
    name: docker_stockmate_shadow_mysql_data
```
*(Note: `.gitignore:36` ignores root `docker-compose.override.yml`; passing `-f docker/docker-compose.shadow.yml -f docker/docker-compose.shadow.override.yml` or placing `docker-compose.shadow.override.yml` in `.git/info/exclude` keeps `git status` clean without modifying `.gitignore`.)*

---

## 6. Shadow Container Security Assessment

Verified directly against `Stock_Mate/.secrets/`, `docker/docker-compose.shadow.yml`, `scripts/verify_shadow_environment.sh`, and `docker inspect`:
- **Trusted Runner Image ID:** `docker-shadow_runner:latest` has ID `sha256:7e07ff7e94c29a30e4943fe9dd108b99f9379a4cddbcf21a2bb0ef1fb961e4d2`, which **matches `.secrets/trusted_shadow_runner.image_id` byte-for-byte (`IMAGE_ID_EXACT_MATCH=true`)**. Using `--no-build` + `image: docker-shadow_runner:latest` guarantees the image ID will not drift.
- **Ed25519 Signing & Verification Keys:** Host signs attestation tokens with `.secrets/ed25519_host_signing.priv` (`0400`, `129` B); `shadow_runner` verifies using mounted `/run/secrets/ed25519_runner_verify_pub` (`0444`, `64` B). Both must be copied with `cp -p` preserving exact permissions and `0700` `.secrets/` directory mode.
- **Shadow DB Secret Permissions:** `shadow_db_password.secret` (`0400`, `49` B) and `shadow_root_password.secret` (`0400`, `49` B) must remain `0400` and never enter Git.
- **Shadow MySQL Volume Identity:** `docker_stockmate_shadow_mysql_data` retains the exact `shadow_tester` & `root` password hashes initialized from those secret files; preserving both the volume and `.secrets/` keeps auth working seamlessly.
- **Runner Network Isolation:** `stockmate_shadow_net` (`internal: true`, `172.28.0.0/16`) attaches ONLY `digital_inventory_pos_shadow_runner` (`172.28.0.2`) and `digital_inventory_pos_shadow_mysql` (`172.28.0.3`). `digital_inventory_pos_mysql` is excluded from `stockmate_shadow_net`.
- **Required Env & Tmpfs:** `shadow_runner` runs as `1000:1000`, mounts `/var/www/html` `:ro`, mounts `/tmp/stockmate_runner_cache` and `/tmp/stockmate_runner_sessions` `:rw`, mounts `tmpfs` `/run/attestation` (`rw,noexec,nosuid,size=1m,uid=1000,gid=1000,mode=0700`), and sets `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=":memory:"`, `SHADOW_DB_HOST=mysql_shadow`, `SHADOW_DB_PORT=3306`, `SHADOW_DB_DATABASE=digital_inventory_pos_shadow_test`, `SHADOW_DB_USERNAME=shadow_tester`.
- **Attestation Verification:** Execute `/Users/macminim4/Projects/StockMate_Final/scripts/verify_shadow_environment.sh` after recreation to verify `digital_inventory_pos_mysql` health on `digital-inventory-with-pos_default`, strict `stockmate_shadow_net` isolation, `1000:1000` + `0700` tmpfs, pinned `image_id`, and atomic delivery of `/run/attestation/active.token`.

---

## 7. Revised Phase A–C Procedure (With Exact Classified Commands)

> [!IMPORTANT]
> **Do not execute any command below until explicit user approval is given.** Every command is labeled `[READ-ONLY]`, `[FILE-CHANGING]`, or `[CONTAINER-CHANGING]`.

### Pre-Migration Backup & Container Snapshot
1. **`[READ-ONLY -> BACKUP FILE]`** Capture container inspection JSON before any change:
   ```zsh
   docker inspect digital_inventory_pos_app digital_inventory_pos_mysql digital_inventory_pos_shadow_runner digital_inventory_pos_shadow_mysql \
     > /Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/docker_inspect_pre_migration.json
   ```
   *Purpose:* Preserves exact pre-migration container metadata for rollback verification.
2. **`[READ-ONLY -> BACKUP FILE]`** Capture full MySQL logical dump without CLI password exposure:
   ```zsh
   BACKUP_SQL="/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/mysql_all_databases_pre_docker_migration.sql"
   docker exec digital_inventory_pos_mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -uroot --all-databases --single-transaction --routines --triggers --events --hex-blob' > "$BACKUP_SQL"
   shasum -a 256 "$BACKUP_SQL" > "$BACKUP_SQL.sha256"
   ```
   *Purpose:* Backs up all 5 user databases + routines/triggers into `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/` with SHA-256 checksum.
3. **`[CONTAINER-CHANGING (DISPOSABLE ONLY)]`** Run the Section 3 disposable `stockmate-backup-verify-mysql` restore verification and immediately remove the disposable container (`docker rm -f stockmate-backup-verify-mysql`).
   *Purpose:* Proves the SQL dump is restorable before touching any running container.

### Phase A — Prepare `StockMate_Final` Runtime Parity (Running Containers Untouched)
4. **`[FILE-CHANGING]`** Copy runtime secrets, env, scripts, fonts, backups, and user uploads from `Stock_Mate` to `StockMate_Final` (all gitignored paths; excludes `~8.79 GB` orphaned `.smb` files and `~1.91 GB` `storage/app/private` test artifacts):
   ```zsh
   SM="/Users/macminim4/Projects/Stock_Mate"
   SF="/Users/macminim4/Projects/StockMate_Final"

   cp -p "$SM/.env" "$SF/.env"
   cp -pR "$SM/.secrets" "$SF/.secrets"
   cp -pR "$SM/scripts" "$SF/scripts"

   # Required runtime fonts (.ttf) & mPDF font cache
   cp -p "$SM/storage/fonts/"*.ttf "$SF/storage/fonts/"
   mkdir -p "$SF/storage/app/mpdf"
   cp -pR "$SM/storage/app/mpdf/." "$SF/storage/app/mpdf/"

   # Pre-backfill DB backup & DB-referenced system/store backups + operational state
   cp -pR "$SM/storage/backups" "$SF/storage/backups"
   mkdir -p "$SF/storage/app/backups/system"
   for uid in \
     system_backup_20261127_072832_7c6b6e85-e629-4df5-92b8-bdf31c1dfab2.smb \
     system_backup_20261127_073101_ebdeb664-b27a-496e-85de-912fb890466c.smb \
     system_backup_20261127_085638_b723cdba-d207-46c6-89ef-9ebf05ac081e.smb; do
     cp -p "$SM/storage/app/backups/system/$uid" "$SF/storage/app/backups/system/$uid"
   done
   cp -pR "$SM/storage/app/private/f58e82d5-2dd0-460a-be33-2a6b8cda9ad1" "$SF/storage/app/private/"
   cp -pR "$SM/storage/app/private/operational" "$SF/storage/app/private/"
   cp -pR "$SM/storage/app/private/locks" "$SF/storage/app/private/"
   for qa in tenant-1062 tenant-1063 pf-qa-tenant pg-qa-tenant rcpt-qa; do
     cp -pR "$SM/storage/app/private/$qa" "$SF/storage/app/private/"
   done

   # Runtime user/DB uploads (gitignored subdirs only)
   for udir in brand_image main_product media product_barcode sales settings user_image; do
     mkdir -p "$SF/public/uploads/$udir"
     cp -pR "$SM/public/uploads/$udir/." "$SF/public/uploads/$udir/"
   done

   # Laravel public/storage symlink
   ln -sfn ../storage/app/public "$SF/public/storage"
   ```
   *Purpose:* Makes `StockMate_Final` independently runtime-capable with all DB-linked uploads, fonts, secrets, and operational files.
5. **`[FILE-CHANGING]`** Write gitignored `/Users/macminim4/Projects/StockMate_Final/docker-compose.override.yml` and `/Users/macminim4/Projects/StockMate_Final/docker/docker-compose.shadow.override.yml` (and add `docker/docker-compose.shadow.override.yml` to `.git/info/exclude`).
   *Purpose:* Pins existing images (`stock_mate-app:latest`, `docker-shadow_runner:latest`), existing external volumes, and `digital-inventory-with-pos_default`.
6. **`[READ-ONLY]`** Verify permissions & Git cleanliness:
   ```zsh
   ls -la /Users/macminim4/Projects/StockMate_Final/.secrets
   git -C /Users/macminim4/Projects/StockMate_Final status --short
   docker compose -f /Users/macminim4/Projects/StockMate_Final/docker-compose.local.yml -f /Users/macminim4/Projects/StockMate_Final/docker-compose.override.yml config
   docker compose -f /Users/macminim4/Projects/StockMate_Final/docker/docker-compose.shadow.yml -f /Users/macminim4/Projects/StockMate_Final/docker/docker-compose.shadow.override.yml config
   ```
   *Purpose:* Confirms `.secrets` modes (`0700`/`0400`/`0444`), zero secrets tracked in Git, and exact resolved Compose mounts/volumes/networks.

### Phase B — Migrate Local `app` & `mysql` Containers
7. **`[CONTAINER-CHANGING]`** Stop and remove `digital_inventory_pos_app` and `digital_inventory_pos_mysql` containers ONLY (never `-v`):
   ```zsh
   docker stop digital_inventory_pos_app digital_inventory_pos_mysql
   docker rm digital_inventory_pos_app digital_inventory_pos_mysql
   ```
   *Purpose:* Releases container names/ports while leaving `digital-inventory-with-pos_digital_inventory_pos_mysql_data` untouched.
8. **`[CONTAINER-CHANGING]`** Recreate `app` and `mysql` from `StockMate_Final`:
   ```zsh
   cd /Users/macminim4/Projects/StockMate_Final
   docker compose -f docker-compose.local.yml -f docker-compose.override.yml up -d --no-build
   ```
   *Purpose:* Starts `digital_inventory_pos_mysql` on existing volume `digital-inventory-with-pos_digital_inventory_pos_mysql_data` and `digital_inventory_pos_app` bind-mounted to `StockMate_Final`.
9. **`[READ-ONLY]`** Validate `app` + `mysql` parity:
   ```zsh
   docker inspect digital_inventory_pos_app --format '{{json .Mounts}} {{json .NetworkSettings.Networks}}'
   docker inspect digital_inventory_pos_mysql --format '{{json .Mounts}}'
   docker exec digital_inventory_pos_mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "SELECT (SELECT COUNT(*) FROM digital_inventory_pos.users) AS users, (SELECT COUNT(*) FROM digital_inventory_pos.products) AS products, (SELECT COUNT(*) FROM digital_inventory_pos.sales) AS sales;"'
   curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8000/login
   ```
   *Purpose:* Confirms `StockMate_Final` mount, existing DB row counts, and HTTP `200` on `/login`. *(Do not run `php artisan migrate` automatically unless approved; D17 migration `2026_12_07_000001_make_item_tax_type_nullable.php` remains pending in `digital_inventory_pos` until explicitly run.)*

### Phase C — Migrate Shadow Containers (`shadow_runner` + `shadow_mysql`)
10. **`[CONTAINER-CHANGING]`** Stop and remove `digital_inventory_pos_shadow_runner` and `digital_inventory_pos_shadow_mysql` ONLY (never `-v`):
    ```zsh
    docker stop digital_inventory_pos_shadow_runner digital_inventory_pos_shadow_mysql
    docker rm digital_inventory_pos_shadow_runner digital_inventory_pos_shadow_mysql
    ```
    *Purpose:* Releases shadow container names while preserving `docker_stockmate_shadow_mysql_data` and `stockmate_shadow_net`.
11. **`[CONTAINER-CHANGING]`** Recreate shadow stack from `StockMate_Final`:
    ```zsh
    cd /Users/macminim4/Projects/StockMate_Final
    docker compose -f docker/docker-compose.shadow.yml -f docker/docker-compose.shadow.override.yml up -d --no-build
    ```
    *Purpose:* Binds `StockMate_Final` (`:ro`) and `StockMate_Final/.secrets/*` while reusing `docker-shadow_runner:latest` (`sha256:7e07ff7e94c2...`) and `docker_stockmate_shadow_mysql_data`.
12. **`[READ-ONLY / ATTESTATION CHECK]`** Run `/Users/macminim4/Projects/StockMate_Final/scripts/verify_shadow_environment.sh` and inspect shadow mounts:
    ```zsh
    /Users/macminim4/Projects/StockMate_Final/scripts/verify_shadow_environment.sh
    docker inspect digital_inventory_pos_shadow_runner --format '{{.Image}} {{json .Mounts}}'
    docker inspect digital_inventory_pos_shadow_mysql --format '{{json .Mounts}}'
    ```
    *Purpose:* Certifies network isolation, image ID match, and Ed25519 token delivery.

---

## 8. Detailed Rollback Procedure

Because `Stock_Mate`, `/Users/macminim4/Projects/digital-inventory-with-pos`, `digital-inventory-with-pos_digital_inventory_pos_mysql_data`, `docker_stockmate_shadow_mysql_data`, `stock_mate-app:latest` (`sha256:f3fb79465d7d...`), and `docker-shadow_runner:latest` (`sha256:7e07ff7e94c2...`) remain intact throughout Phases A–C:

1. **`[CONTAINER-CHANGING]`** Stop and remove the 4 migrated containers (never `-v`):
   ```zsh
   docker stop digital_inventory_pos_app digital_inventory_pos_mysql digital_inventory_pos_shadow_runner digital_inventory_pos_shadow_mysql
   docker rm digital_inventory_pos_app digital_inventory_pos_mysql digital_inventory_pos_shadow_runner digital_inventory_pos_shadow_mysql
   ```
2. **`[CONTAINER-CHANGING]`** Recreate `digital_inventory_pos_mysql` from `/Users/macminim4/Projects/digital-inventory-with-pos/docker-compose.local.yml` (project `digital-inventory-with-pos`, volume `digital-inventory-with-pos_digital_inventory_pos_mysql_data`, network `digital-inventory-with-pos_default`):
   ```zsh
   cd /Users/macminim4/Projects/digital-inventory-with-pos
   docker compose -f docker-compose.local.yml up -d --no-build mysql
   ```
3. **`[CONTAINER-CHANGING]`** Recreate `digital_inventory_pos_app` from `/Users/macminim4/Projects/Stock_Mate/docker-compose.local.yml` (project `stock_mate`, image `stock_mate-app:latest`, bind mount `/Users/macminim4/Projects/Stock_Mate:/var/www/html:rw`) and attach it to `digital-inventory-with-pos_default`:
   ```zsh
   cd /Users/macminim4/Projects/Stock_Mate
   docker compose -f docker-compose.local.yml up -d --no-build --no-deps app
   docker network connect digital-inventory-with-pos_default digital_inventory_pos_app
   ```
4. **`[CONTAINER-CHANGING]`** Recreate shadow containers from `/Users/macminim4/Projects/digital-inventory-with-pos/docker/docker-compose.shadow.yml` (project `docker`, image `docker-shadow_runner:latest`, volume `docker_stockmate_shadow_mysql_data`, network `stockmate_shadow_net`):
   ```zsh
   cd /Users/macminim4/Projects/digital-inventory-with-pos
   docker compose -f docker/docker-compose.shadow.yml up -d --no-build
   ```
5. **`[READ-ONLY]`** Compare `docker inspect` output against `docker_inspect_pre_migration.json` and run `/Users/macminim4/Projects/Stock_Mate/scripts/verify_shadow_environment.sh`. *(If DB data ever needed restoration, restore from `mysql_all_databases_pre_docker_migration.sql` into `digital_inventory_pos_mysql`.)*

---

## 9. Unresolved Risks & Approval Checklist

Before approving container-changing execution (Phases A–C), please review and decide on these exact items:

- [ ] **1. Orphaned `Stock_Mate` Test Artifacts (`~8.79 GB` `.smb` + `~1.91 GB` `storage/app/private`):** Confirm you agree with copying only the `3` DB-referenced `.smb` backups (`~183 MiB`) and DB-referenced/QA `private/` entries (`~1.8 MiB`) to `StockMate_Final` during Phase A, leaving the `~10.7 GB` of unreferenced test files in `Stock_Mate` until final retirement.
- [ ] **2. Detached Volume `stock_mate_digital_inventory_pos_mysql_data` (Created `2026-11-29`):** Confirm it should remain untouched (not mounted by any running container) during this migration.
- [ ] **3. Pending D17 Migration in `digital_inventory_pos` (`2026_12_07_000001_make_item_tax_type_nullable.php`):** `digital_inventory_pos` is currently at `2026_12_05_190000`. Confirm whether to keep the DB schema untouched after Phase B (`migrate` NOT run automatically) or run `php artisan migrate` after Phase B verification.
- [ ] **4. Shadow Runner `docker-compose.shadow.override.yml` Placement:** Confirm placing `docker/docker-compose.shadow.override.yml` in `.git/info/exclude` (so `git status` stays clean without modifying tracked `.gitignore`).
- [ ] **5. `Stock_Mate` & `digital-inventory-with-pos` Retention Gate:** Confirm both will remain **retained** throughout Phases A–C and only removed in a separate approved Phase D after you verify the migrated `StockMate_Final` containers.


---

## 10. Phase A Execution Results (Completed 2026-12-18 — Containers Untouched)

Phase A file preparation was executed under strict read-only container/DB guarantees:

1. **Pre-Copy Checks & External Backup Integrity (`PASS`):**
   - Free disk space: `40 GiB` available on `/System/Volumes/Data`.
   - External backup `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218`: `BACKUP_INTEGRITY_OK` (`6,186` files verified via `SHA256SUMS.txt`).
   - Pre-migration read-only MySQL logical dump captured: `mysql_all_databases_pre_docker_migration.sql` (`29 MB`, SHA-256 `45aa335e524fc6956f7ec34d3765a8bd543625afeb681476ec980da6e17f75ef`, `-- Dump completed on 2026-12-18 15:51:38`, includes `mysql`, `digital_inventory_pos`, `digital_inventory_pos_test`, `digital_inventory_pos_testing`, `stockmate_staging_p2`, `stockmate_test`).
   - Pre-migration container metadata saved: `docker_inspect_pre_migration.json` (`44 KB`).

2. **Verified Runtime Copy & SHA-256 Verification (`PASS`):**
   - **Copied new files:** `4,662` files (`299,757,106` bytes / `285.87 MiB`), each verified byte-for-byte via SHA-256 against `/Users/macminim4/Projects/Stock_Mate`:
     - `.env` (`1,266` B, SHA-256 match)
     - `.secrets/` (`0700` dir, `5` files with exact `0400`/`0444` modes, all SHA-256 matched)
     - `scripts/` (`3` executable `.sh` files)
     - `storage/fonts/*.ttf` (`4` `arial_unicode_ms_*.ttf` files, `~85 MiB`)
     - `storage/app/mpdf/` (`45` new cache files copied, `22` identical skipped, `1` existing differing auto-generated cache file `storage/app/mpdf/ttfontdata/freeserif.mtx.json` preserved without overwrite)
     - `storage/backups/` (`2` files in `phase_b_pre_backfill_20261124_180206/`)
     - `storage/app/backups/system/` (`3` DB-referenced `.smb` files: `20261127_072832`, `073101`, `085638`)
     - `storage/app/private/`: `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1/` (`4` files), `operational/` (`1`), `locks/` (`1`), and QA PDF export directories (`tenant-1062` `14`, `tenant-1063` `32` new + `1` existing identical, `pf-qa-tenant` `1`, `pg-qa-tenant` `7`, `rcpt-qa` `3`)
     - `public/uploads/`: `brand_image` (`10`), `main_product` (`5`), `media` (`2,307`), `product_barcode` (`1,382`), `sales` (`830` total = `828` new + `2` existing identical), `settings` (`1`), `user_image` (`1`)
   - **Symlink created:** `StockMate_Final/public/storage -> ../storage/app/public`.
   - **Large unreferenced test artifacts excluded:** `~199` unreferenced `.smb` files (`~8.79 GB`) and `journals/`/`media/`/`test_*`/UUID dirs in `Stock_Mate/storage/app/private` (`~1.91 GB`) were not copied, and `Stock_Mate` was left completely unmodified.

3. **Compose Overrides & Git Hygiene (`PASS`):**
   - Created gitignored `/Users/macminim4/Projects/StockMate_Final/docker-compose.override.yml`.
   - Created `/Users/macminim4/Projects/StockMate_Final/docker/docker-compose.shadow.override.yml` and added it to `.git/info/exclude` (`.gitignore` untouched).
   - `docker compose ... config` validated exact external volumes (`digital-inventory-with-pos_digital_inventory_pos_mysql_data`, `docker_stockmate_shadow_mysql_data`), external network (`digital-inventory-with-pos_default`), `stockmate_shadow_net` (`internal: true`), and pinned images (`stock_mate-app:latest`, `docker-shadow_runner:latest`).
   - `git status --short` confirmed zero secrets, `.env`, overrides, uploads, or runtime storage files exposed to Git.
   - All 4 running Docker containers remain completely untouched (`Up`).

**Next Gate:** Awaiting explicit user approval for **Phase B** (disposable restore check + `app`/`mysql` container migration) and **Phase C** (`shadow_runner`/`shadow_mysql` migration).


---

## 11. Pre-Phase B Safety Gate Results (Completed 2026-12-18)

### 1. Phase A Failed Tool Call Investigation
- **Exact Failed Call:** `edit_file` on `/Users/macminim4/Projects/StockMate_Final/STOCKMATE_DOCKER_MIGRATION_SAFETY_REVIEW.md` when appending Section 10.
- **Exit / Error Output:** `Encountered error in tool execution: target content not found in the file; the Target must exactly match existing file text, including whitespace` (atomic pre-edit match failure; `0` bytes modified).
- **Shell Commands:** Every shell command executed in Phase A (`phase_a_preflight.py`, `shasum -a 256 -c SHA256SUMS.txt`, `phase_a_copy.py`, `.git/info/exclude` update, `docker inspect` + `mysqldump` + `shasum`, post-copy SHA-256 verification, and `docker compose ... config`) exited with code `0`.
- **Impact Assessment:** Zero impact on copied files, permissions, checksums, Compose overrides, or Docker state.
- **Retry Needed?** No — Section 10 was cleanly appended immediately afterward via `write_file` (`Append: true`), and all `4,662` copied files + `.secrets` + `.env` passed SHA-256 verification.

### 2. MySQL Backup Integrity (`PASS`)
- **File:** `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/mysql_all_databases_pre_docker_migration.sql`
- **Size:** `29 MB` (non-empty, footer `-- Dump completed on 2026-12-18 15:51:38`)
- **SHA-256 Verification (`shasum -a 256 -c`):** **PASS** (`45aa335e524fc6956f7ec34d3765a8bd543625afeb681476ec980da6e17f75ef`)
- **Included Application Databases (`CREATE DATABASE`):** `mysql`, `digital_inventory_pos`, `digital_inventory_pos_test`, `digital_inventory_pos_testing`, `stockmate_staging_p2`, `stockmate_test`.

### 3. Isolated Disposable Restore Verification (`PASS`)
- **Disposable Container:** `stockmate-prephaseb-restore-verify` (`mysql:8.0`, `Ports={}` — zero host ports exposed, zero passwords on CLI via `MYSQL_ALLOW_EMPTY_PASSWORD=yes` and single-session piped `mysql -uroot`)
- **Disposable Volume:** `stockmate_prephaseb_restore_tmp_vol` (completely isolated from all existing volumes)
- **Restored Schema & Row Counts:**
  - `digital_inventory_pos`: `103` tables (`583` users, `163` stores, `1100` products, `194` sales, `159` migrations — exact match to live DB)
  - `digital_inventory_pos_test`: `21` tables
  - `digital_inventory_pos_testing`: `110` tables
  - `stockmate_staging_p2`: `103` tables
  - `stockmate_test`: `110` tables
- **Disposable Cleanup:** `stockmate-prephaseb-restore-verify` and `stockmate_prephaseb_restore_tmp_vol` removed cleanly (`docker rm -f`, `docker volume rm`) after verification.

### 4. Final Pre-Phase B Readiness Assessment (`READY FOR PHASE B APPROVAL`)
- All `4` existing StockMate containers (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`, `digital_inventory_pos_shadow_runner`, `digital_inventory_pos_shadow_mysql`) remain running (`Up`).
- Existing `3` named volumes (`digital-inventory-with-pos_digital_inventory_pos_mysql_data`, `docker_stockmate_shadow_mysql_data`, `stock_mate_digital_inventory_pos_mysql_data`) and `3` networks (`digital-inventory-with-pos_default`, `stock_mate_default`, `stockmate_shadow_net`) remain completely untouched.
- `StockMate_Final` runtime files, `.env`, `.secrets/` (`0700`/`0400`/`0444`), and `public/storage -> ../storage/app/public` remain intact; Compose overrides resolve to exact existing volume, network, and image names.
- `Stock_Mate` and `digital-inventory-with-pos` remain untouched; zero GitHub/production/database changes occurred.

**STOPPED HERE:** Ready for explicit user approval to execute **Phase B** (migrating `digital_inventory_pos_app` and `digital_inventory_pos_mysql` to `StockMate_Final` without running Laravel migrations).


---

## 12. Phase B Execution & Verification Results (Completed 2026-12-18)

Phase B migrated ONLY `digital_inventory_pos_app` and `digital_inventory_pos_mysql` to `/Users/macminim4/Projects/StockMate_Final` in strict controlled order (`mysql` healthy first, then `app`). Shadow containers, named volumes, networks, `Stock_Mate`, `digital-inventory-with-pos`, and the active database schema remained untouched.

### 1. Exact Actions & Final Container Configuration
1. **Stopped & Removed Only App + MySQL Containers (No `-v`):** `digital_inventory_pos_app`, `digital_inventory_pos_mysql`.
2. **Started `mysql` First & Verified Health:** `docker compose -f docker-compose.local.yml -f docker-compose.override.yml up -d --no-build mysql` -> became `healthy` on attempt 4.
3. **Started `app`:** `docker compose -f docker-compose.local.yml -f docker-compose.override.yml up -d --no-build app`.

| Container | New Container ID | Image ID | Status & Ports | Bind Mount / Named Volume | Network & IP |
|---|---|---|---|---|---|
| `digital_inventory_pos_mysql` | `96ed374854ae2643e3b91efb9df98e8f896e121c447c3b6f87e90a545398c7b3` | `sha256:7dcddc01f13bab2f15cde676d44d01f61fc9f99fe7785e86196dfc07d358ae2b` (`mysql:8.0`) | `Up (healthy)`, `127.0.0.1:3306->3306/tcp` | Volume: `digital-inventory-with-pos_digital_inventory_pos_mysql_data` -> `/var/lib/mysql` (`rw`) | `digital-inventory-with-pos_default` (`172.18.0.2`, aliases: `digital_inventory_pos_mysql`, `mysql`) |
| `digital_inventory_pos_app` | `5910a2fbebf14e9440d2bf1b895d554db24064788b91ca4d2bde8b79fe81305c` | `sha256:f3fb79465d7d4c0834be21733ab6f31bf173aef1ddc6130de2aff79280c3cd8e` (`stock_mate-app:latest`) | `Up`, `127.0.0.1:8000->8000/tcp` | Bind: `/Users/macminim4/Projects/StockMate_Final` -> `/var/www/html` (`rw`) | `digital-inventory-with-pos_default` (`172.18.0.3`, aliases: `digital_inventory_pos_app`, `app`) |
| `digital_inventory_pos_shadow_runner` *(untouched)* | `5af531004d98...` | `sha256:7e07ff7e94c29a30e4943fe9dd108b99f9379a4cddbcf21a2bb0ef1fb961e4d2` (`docker-shadow_runner:latest`) | `Up` | Untouched (`digital-inventory-with-pos` `:ro`) | `stockmate_shadow_net` (`internal: true`) |
| `digital_inventory_pos_shadow_mysql` *(untouched)* | `fb18338626d5...` | `mysql:8.0` | `Up` (`3306/tcp`) | Untouched (`docker_stockmate_shadow_mysql_data`) | `stockmate_shadow_net` (`internal: true`) |

- **Volumes Verified Unchanged (Only Original 3 Exist):** `digital-inventory-with-pos_digital_inventory_pos_mysql_data`, `docker_stockmate_shadow_mysql_data`, `stock_mate_digital_inventory_pos_mysql_data` (no new empty volume created).
- **Networks Verified Unchanged:** `digital-inventory-with-pos_default`, `stock_mate_default`, `stockmate_shadow_net`.

### 2. Post-Migration Verification Results
- **HTTP Endpoints (`http://127.0.0.1:8000`):**
  - `/` -> `HTTP 302` (redirects to `/login`)
  - `/login` -> `HTTP 200`
  - `/manifest.json` -> `HTTP 200`
  - `/mix-manifest.json` -> `HTTP 200`
  - `/js/chunks/admin-app.610d3c2b.js` -> `HTTP 200`
  - `/uploads/user_image/46/avatar_2_0d263a2d-3b78-4479-b800-6be1c70afac2.png` -> `HTTP 200`
  - `/api/languages` -> `HTTP 200`
  - `/api/front-setting` -> `HTTP 200`
- **Database Connection & 5 Existing Schemas (`PASS`):**
  - From inside `digital_inventory_pos_app`: `DB_NAME=digital_inventory_pos HOST=mysql`
  - All `5` schemas intact with exact counts: `digital_inventory_pos` (`103` tables; `583` users, `163` stores, `1100` products, `194` sales, `159` migrations), `digital_inventory_pos_test` (`21`), `digital_inventory_pos_testing` (`110`), `stockmate_staging_p2` (`103`), `stockmate_test` (`110`).
- **Runtime Files Inside `digital_inventory_pos_app` (`PASS`):**
  - `public/storage` symlink (`true`), `storage/fonts/*.ttf` (`true`), `storage/app/private/f58e82d5-2dd0-460a-be33-2a6b8cda9ad1/backups` (`true`), `storage/app/backups/system/...072832...smb` (`true`), `storage/backups/phase_b_pre_backfill_20261124_180206/digital_inventory_pos_20261124_180206.sql` (`true`), `public/uploads/media` (`true`).
- **Authenticated Read-Only POS / Core API Checks (`owner@freshmart.demo`, UID `547`, ephemeral Sanctum token deleted immediately after):**
  - `GET /api/config` -> `HTTP 200`
  - `GET /api/product-categories?page[size]=3` -> `HTTP 200`
  - `GET /api/holds` -> `HTTP 200`
  - `GET /api/customers?page[size]=3` -> `HTTP 200`
  - `GET /api/sales?page[size]=3` -> `HTTP 200`
  - `GET /api/brands?page[size]=3` -> `HTTP 200`
  - `GET /api/units?page[size]=3` -> `HTTP 200`
  - `GET /api/products?page[size]=3` -> `HTTP 422` (`Unknown column 'products.is_active' in 'where clause'`) — expected because Rule #6 forbade running migrations (`2026_12_04_040000_add_status_to_products_table` is `Pending`).
  - `GET /api/warehouses?page[size]=3` -> `HTTP 422` (`Unknown column 'display_name' in 'field list'`) — expected because `WarehouseAPIController` queries `store:id,name,display_name` added by `2026_12_05_180000_add_profile_fields_to_stores_table` (`Pending` per Rule #6).
  - Read-only `php artisan migrate:status` confirmed `8` pending migrations in `digital_inventory_pos`: `2026_12_02_220500`, `2026_12_04_030000`, `2026_12_04_040000`, `2026_12_04_050000`, `2026_12_04_180000`, `2026_12_04_180100`, `2026_12_05_180000`, and `2026_12_07_000001_make_item_tax_type_nullable`.
  - *(Note: An earlier shell loop in this phase transiently shadowed zsh `$path` before being re-run cleanly as `$url_path`, with zero container/file side effects.)*
- **Shadow Environment Verification (`PASS`):**
  - `/Users/macminim4/Projects/Stock_Mate/scripts/verify_shadow_environment.sh` passed all 7 checks (live MySQL healthy at `172.18.0.2`, shadow runner isolated on `stockmate_shadow_net`, live MySQL excluded from shadow network, `internal: true`, `1000:1000` + `0700`, pinned image ID matched, Ed25519 attestation token delivered).
- **Rollback Status:** Rollback was **not** needed; `Stock_Mate`, `digital-inventory-with-pos`, `docker_inspect_pre_migration.json`, `mysql_all_databases_pre_docker_migration.sql`, and all volumes remain 100% intact for immediate rollback if ever required.

**Stopped after Phase B.** Awaiting separate explicit user approval before executing **Phase C** (migrating `digital_inventory_pos_shadow_runner` and `digital_inventory_pos_shadow_mysql` to `StockMate_Final`) or running pending local migrations on `digital_inventory_pos`.


---

## 13. Read-Only Migration Impact Audit (8 Pending Migrations — 2026-12-18)

**Execution Mode:** Strictly Read-Only (`php artisan migrate` NOT run; zero schema/record/code/container modifications).

### 1. Root Cause of the Two Phase B HTTP 422 API Failures

| Failing Endpoint | Exact SQL Error Observed | Exact Code Source | Resolving Pending Migration | Confirmed Sufficient? |
|---|---|---|---|---|
| `GET /api/products` | `Unknown column 'products.is_active' in 'where clause'` | `app/Http/Controllers/API/ProductAPIController.php:60-64` (`$q->where('products.is_active', true)->orWhereNull('products.is_active')`); `Product.php:129-132,187-190,276-279`; `MainProductAPIController.php:233-234` (`pack_size`, `pack_size_unit`) | `2026_12_04_030000_add_pack_size_to_products_table.php` **followed by** `2026_12_04_040000_add_status_to_products_table.php` | **Yes** (`040000` depends on `pack_size_unit` from `030000` via `->after('pack_size_unit')`) |
| `GET /api/warehouses` | `Unknown column 'display_name' in 'field list'` | `app/Http/Controllers/API/WarehouseAPIController.php:41` (`Warehouse::query()->with('store:id,name,display_name')`, plus lines `70,136,157,164,168,173,317`), `Warehouse.php:142`, `Store.php:16,46`, `StoreRepository.php:133,241`, `DocumentDataService.php:176` | `2026_12_05_180000_add_profile_fields_to_stores_table.php` | **Yes** — `display_name` is queried on the eager-loaded `stores` table (`store:id,name,display_name`), **not** on `warehouses`. Adding `stores.display_name` directly fixes all `WarehouseAPIController` and `Store` queries. |

### 2. Detailed Inspection of All 8 Pending Migrations (Timestamp Execution Order)

Live database `digital_inventory_pos` (`InnoDB`, `utf8mb4_unicode_ci`) was verified read-only prior to planning:

| # | Migration | `up()` Schema / Data Operations | `down()` Operations | Live DB Pre-Check | Safety & Rollback Notes |
|---:|---|---|---|---|---|
| 1 | `2026_12_02_220500_create_phase_4b1_reporting_and_import_tables` | `hasTable`-guarded `CREATE TABLE` for `report_templates`, `report_schedules`, `export_jobs`, `import_jobs`, `import_job_errors`, `import_job_records`; FKs to `users(id)`, `stores(id)`, `report_templates(id)`, `import_jobs(id)` | Drops all `6` tables in reverse FK order | None of the `6` tables exist; `users` & `stores` are `InnoDB` | Safe additive creation; `down()` drops any data created in those `6` new tables |
| 2 | `2026_12_04_030000_add_pack_size_to_products_table` | `hasColumn`-guarded `ALTER TABLE products` adding `pack_size decimal(12,3) NULL AFTER purchase_unit` and `pack_size_unit varchar(32) NULL AFTER pack_size` | `hasColumn`-guarded `dropColumn(['pack_size_unit', 'pack_size'])` | `products` has `purchase_unit`, lacks `pack_size` & `pack_size_unit` | Safe additive nullable columns; **prerequisite** for #3 |
| 3 | `2026_12_04_040000_add_status_to_products_table` | `hasColumn`-guarded `ALTER TABLE products` adding `is_active tinyint(1) NOT NULL DEFAULT 1 AFTER pack_size_unit` and `archived_at timestamp NULL AFTER is_active` | `hasColumn`-guarded `dropColumn(['archived_at', 'is_active'])` | `products` (`1,100` rows) lacks both columns | Safe additive; existing `1,100` rows default to `is_active=1`, `archived_at=NULL`. Fixes `/api/products` |
| 4 | `2026_12_04_050000_ensure_bangla_language_exists` | Inserts `বাংলা (Bangla)` (`iso_code='bn'`, `is_default=0`, `status=1`) into `languages` if `bn` is missing | Empty no-op (`// Non-destructive rollback`) | `languages` has `8` rows (`en,cn,fr,gr,sp,tr,ar,vi`); `bn` absent | Non-destructive; `down()` intentionally leaves `bn` row in `languages` |
| 5 | `2026_12_04_180000_upgrade_system_notifications_for_global_center` | Adds `8` columns (`tenant_id`, `store_id`, `category` default `'system'`, `event_type`, `priority` default `'normal'`, `entity_type`, `entity_id`, `dedupe_key`) and `2` composite indexes (`idx_sys_notif_tenant_user_read_created`, `idx_sys_notif_user_cat_created`) on `system_notifications` | Drops both indexes + `8` columns | `system_notifications` (`0` rows) lacks all `8` columns and both index names | Safe on clean DB; index creation has no `hasIndex` guard (must run once) |
| 6 | `2026_12_04_180100_create_notification_preferences_table` | `CREATE TABLE notification_preferences` (`uniq_notif_pref_user_cat`, FK `user_id -> users(id) ON DELETE CASCADE`) | `Schema::dropIfExists('notification_preferences')` | `notification_preferences` does not exist | Safe additive creation (no `hasTable` guard, runs once cleanly) |
| 7 | `2026_12_05_180000_add_profile_fields_to_stores_table` | Adds `23` store profile columns (`display_name`, `logo_path`, contact, address, tax IDs, `currency_id`, invoice headers/toggles `default 1`, `default_print_format='a4'`) to `stores` | Drops all `23` columns | `stores` (`163` rows) currently has only `id,name,tenant_id,user_id,status,created_at,updated_at` | Safe additive across `163` rows (no `hasColumn` guards, verified clean). Fixes `/api/warehouses` & `Store` profile |
| 8 | `2026_12_07_000001_make_item_tax_type_nullable` | Uses `doctrine/dbal` (`$table->integer('tax_type')->nullable()->change()`) on `hold_items`, `sale_items`, `quotation_items` | Reverts `tax_type` to `nullable(false)->change()` (`NOT NULL`) on all `3` tables | `hold_items` (`0` rows), `sale_items` (`635` rows, all `tax_type=1`, `0` NULLs), `quotation_items` (`0` rows); no FK/index on `tax_type` | `up()` preserves all `635` existing rows untouched. **Rollback limitation:** `down()` fails if any `NULL` `tax_type` row is inserted after migration |

### 3. Code / Schema Alignment Summary
- `HoldItem`, `SaleItem`, `QuotationItem` validation rules already allow `'tax_type' => 'nullable|numeric'`, and `HoldRepository`, `SaleRepository`, and `QuotationRepository` handle `tax_type = null` as zero tax (`NullTaxItemPersistenceTest` verified).
- `Product`, `MainProductAPIController`, `ProductAPIController`, `Store`, `StoreRepository`, `Warehouse`, `WarehouseAPIController`, `SystemNotification`, `NotificationPreference`, `ImportJob*`, `ReportTemplate`, `ReportSchedule`, and `ExportJob` all match the schema produced once these `8` migrations run in timestamp order (`1` -> `8`).

### 4. Recommended Migration Execution Plan (Awaiting Approval)

1. **Pre-Checks (`[READ-ONLY]`):**
   - Confirm `digital_inventory_pos_mysql` is `healthy` and `digital_inventory_pos_app` is mounted to `/Users/macminim4/Projects/StockMate_Final`.
   - Confirm `php artisan migrate:status` shows exact same `8` `Pending` migrations.
2. **Pre-Migration Backup (`[READ-ONLY -> BACKUP FILE]`):**
   - Capture fresh `mysqldump --all-databases --single-transaction --routines --triggers --events --hex-blob` inside `digital_inventory_pos_mysql` (via `MYSQL_PWD="$MYSQL_ROOT_PASSWORD"`) to `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/mysql_all_databases_pre_pending_migrations.sql` + `.sha256` before running `migrate`.
3. **Controlled Execution (`[DB-CHANGING]` — only when approved):**
   - Run `docker exec digital_inventory_pos_app php artisan migrate --force` (executes `1` -> `8` in exact timestamp dependency order).
4. **Post-Migration Verification (`[READ-ONLY]`):**
   - Verify `php artisan migrate:status` shows `0` pending migrations (`167` total applied).
   - Verify `DESCRIBE products`, `DESCRIBE stores`, `DESCRIBE system_notifications`, `DESCRIBE hold_items/sale_items/quotation_items`, `languages` (`bn` present), and `sale_items` count remains `635` with all `tax_type = 1`.
   - Re-run authenticated HTTP checks as `owner@freshmart.demo` (`UID=547`, ephemeral token cleaned up): confirm `GET /api/products?page[size]=3` and `GET /api/warehouses?page[size]=3` now return **`HTTP 200`** (alongside `/api/config`, `/api/product-categories`, `/api/holds`, `/api/customers`, `/api/sales`).
5. **Rollback Options & Limitations:**
   - **Clean instant rollback (if no null-tax items or new tables' data need retention):** `php artisan migrate:rollback --step=8 --force` (note: `2026_12_04_050000` leaves `bn` in `languages`; `2026_12_07_000001` `down()` fails if `NULL` `tax_type` rows exist).
   - **Guaranteed full rollback:** Restore `mysql_all_databases_pre_pending_migrations.sql` into `digital_inventory_pos_mysql`.

**Stopped here.** Awaiting explicit user approval before running `php artisan migrate` or Phase C.


---

## 14. Controlled Two-Stage Migration Procedure (Prepared 2026-12-18 — Not Yet Executed)

**Execution Mode:** Strictly Read-Only Preparation (zero migrations run, zero DB/code/container modifications).

### 1. Pre-Check Verification Summary
- **Database State Unchanged:** `migrations=159`, `users=583`, `stores=163`, `products=1100`, `sales=194`, `sale_items=635` (`0` NULLs), `hold_items=0`, `quotation_items=0`, `system_notifications=0`, `languages=8`, `jobs=0`.
- **Active Workers / Processes:** `digital_inventory_pos_app` runs ONLY `php artisan serve` (`4` workers, `QUEUE_CONNECTION=sync`); zero `queue:work`, `schedule:work`, or cron processes are active. `MySQL SHOW PROCESSLIST` shows only idle `event_scheduler`.
- **Migration 5 Indexes (`system_notifications`):** `SHOW INDEX` reconfirmed neither `idx_sys_notif_tenant_user_read_created` nor `idx_sys_notif_user_cat_created` exists.
- **Migration 7 Complete 23-Column Specification (`stores`):**
  - Nullable `varchar`/`text`/`bigint`: `display_name` (`255`), `logo_path` (`500`), `description` (`text`), `phone` (`50`), `alt_phone` (`50`), `email` (`255`), `website` (`255`), `address_line` (`500`), `holding_number` (`100`), `area` (`255`), `city` (`100`), `postal_code` (`30`), `country` (`100`), `business_registration_number` (`100`), `bin_vat_number` (`100`), `tin_number` (`100`), `currency_id` (`bigint unsigned`), `invoice_header_text` (`text`), `invoice_footer_text` (`text`).
  - Defaulted non-null: `show_logo` (`tinyint(1) default 1`), `show_address` (`tinyint(1) default 1`), `show_contact` (`tinyint(1) default 1`), `default_print_format` (`varchar(10) default 'a4'`).
- **Migration 8 (`2026_12_07_000001_make_item_tax_type_nullable.php`):** Uses `doctrine/dbal` `3.10.2` (verified installed in container `vendor/`) to `ALTER` `hold_items.tax_type`, `sale_items.tax_type`, and `quotation_items.tax_type` from `int NOT NULL` to `int NULL` (`DEFAULT NULL`). *(Note: `php artisan migrate --pretend` emits only `information_schema.tables` introspection queries due to `Schema::hasColumn` / DBAL metadata inspection; actual MySQL 8 DDL execution was verified in Phase 5 disposable MySQL 8 testing.)*
- **Backup Disk Space:** `40 GiB` free on `/System/Volumes/Data` (`/Users/macminim4/Backups`).
- **`--path` Independence (Stage A Migrations 1–7):** Each of migrations `1`–`7` can run individually via `php artisan migrate --path=database/migrations/<file>.php --force`. Migration `3` (`2026_12_04_040000`) **depends on** Migration `2` (`2026_12_04_030000`) (`->after('pack_size_unit')`), so they must execute in exact order `1 -> 2 -> 3 -> 4 -> 5 -> 6 -> 7`.

---

### 2. Pre-Stage A Fresh Backup & Maintenance Mode Commands

1. **Capture fresh pre-Stage A SQL dump & verify SHA-256 (`[READ-ONLY -> BACKUP FILE]`):**
   ```zsh
   BACKUP_SQL="/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/mysql_all_databases_pre_stage_a.sql"
   docker exec digital_inventory_pos_mysql sh -c \
     'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -uroot --all-databases --single-transaction --routines --triggers --events --hex-blob' \
     > "$BACKUP_SQL"
   shasum -a 256 "$BACKUP_SQL" | tee "$BACKUP_SQL.sha256"
   ls -lh "$BACKUP_SQL"
   tail -n 3 "$BACKUP_SQL"
   grep -E "^CREATE DATABASE" "$BACKUP_SQL"
   ```
2. **Enable Laravel maintenance mode (`[RUNTIME STATE CHANGE]`):**
   ```zsh
   docker exec digital_inventory_pos_app php artisan down --retry=60
   curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8000/login   # expect 503
   ```

---

### 3. Stage A — Individual Execution of Migrations 1–7 (Requires Explicit Approval)

Run strictly in dependency order, verifying each row in `migrations` before proceeding, and stopping immediately on any non-zero exit code:

```zsh
set -euo pipefail
MIGRATIONS_STAGE_A=(
  "2026_12_02_220500_create_phase_4b1_reporting_and_import_tables"
  "2026_12_04_030000_add_pack_size_to_products_table"
  "2026_12_04_040000_add_status_to_products_table"
  "2026_12_04_050000_ensure_bangla_language_exists"
  "2026_12_04_180000_upgrade_system_notifications_for_global_center"
  "2026_12_04_180100_create_notification_preferences_table"
  "2026_12_05_180000_add_profile_fields_to_stores_table"
)

for m in "${MIGRATIONS_STAGE_A[@]}"; do
  echo "=== Running $m ==="
  docker exec digital_inventory_pos_app php artisan migrate --path="database/migrations/${m}.php" --force
  docker exec digital_inventory_pos_mysql sh -c \
    "MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" mysql -uroot -D digital_inventory_pos -Nse \"SELECT COUNT(*) FROM migrations WHERE migration='${m}';\"" \
    | grep -qx "1" || { echo "FATAL: $m not recorded in migrations table!"; exit 1; }
  echo "Verified recorded: $m"
done
```

#### Stage A Verification Criteria (Before Exiting Maintenance Mode & Before Stage B)
1. `php artisan migrate:status` shows `166` `Ran` and ONLY `2026_12_07_000001_make_item_tax_type_nullable` `Pending`.
2. Schema & data checks (`digital_inventory_pos`):
   - `SHOW TABLES` confirms `report_templates`, `report_schedules`, `export_jobs`, `import_jobs`, `import_job_errors`, `import_job_records`, `notification_preferences` exist.
   - `DESCRIBE products` confirms `pack_size`, `pack_size_unit`, `is_active` (`tinyint(1) default 1`), `archived_at`; `SELECT COUNT(*), SUM(is_active=1) FROM products` confirms `1100 / 1100`.
   - `SELECT * FROM languages WHERE iso_code='bn'` confirms `বাংলা (Bangla)` inserted (`9` total rows).
   - `DESCRIBE system_notifications` and `SHOW INDEX FROM system_notifications` confirm `8` added columns and both composite indexes.
   - `DESCRIBE stores` confirms all `23` profile columns and defaults across `163` intact store rows.
3. Exit maintenance mode (`docker exec digital_inventory_pos_app php artisan up`) and verify HTTP `200` on `/login`, then re-run authenticated read-only POS API checks (`owner@freshmart.demo`, UID `547`, ephemeral Sanctum token deleted after):
   - Confirm `GET /api/products?page[size]=3` -> **`HTTP 200`**
   - Confirm `GET /api/warehouses?page[size]=3` -> **`HTTP 200`**
   - Confirm `/api/config`, `/api/product-categories`, `/api/holds`, `/api/customers`, `/api/sales`, `/api/brands`, `/api/units` -> **`HTTP 200`**

---

### 4. Stage B — Migration 8 (`2026_12_07_000001_make_item_tax_type_nullable`) (Requires Separate Approval After Stage A)

Do **not** execute automatically after Stage A. Only after Stage A is verified and separate Stage B approval is granted:

1. **Pre-Stage B Check (`[READ-ONLY]`):** Confirm `0` `NULL` rows currently in `hold_items`, `sale_items` (`635` rows), `quotation_items`.
2. **Maintenance Mode & Execution (`[DB-CHANGING]`):**
   ```zsh
   docker exec digital_inventory_pos_app php artisan down --retry=60
   docker exec digital_inventory_pos_app php artisan migrate \
     --path="database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php" --force
   docker exec digital_inventory_pos_app php artisan up
   ```
3. **Stage B Verification Criteria:**
   - `php artisan migrate:status` shows `0` pending (`167` `Ran`).
   - `SHOW COLUMNS FROM {hold_items,sale_items,quotation_items} WHERE Field='tax_type'` -> `int`, `Null: YES`, `Default: NULL`.
   - `SELECT COUNT(*), SUM(tax_type=1) FROM sale_items` -> `635 / 635` preserved unchanged.

---

### 5. Recovery & Rollback Procedure & Limitations

- **Immediate Failure Recovery (During Stage A or Stage B):**
  1. Keep application in maintenance mode (`php artisan down`).
  2. Capture exact MySQL/Laravel error output.
  3. Restore from `mysql_all_databases_pre_stage_a.sql` (verified by `shasum -a 256 -c "$BACKUP_SQL.sha256"`):
     ```zsh
     docker exec -i digital_inventory_pos_mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot' \
       < /Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/mysql_all_databases_pre_stage_a.sql
     ```
  4. Verify `migrations=159` and `users=583, stores=163, products=1100, sales=194, sale_items=635`, then run `php artisan up`.
- **Rollback Limitations:**
  - `2026_12_04_050000_ensure_bangla_language_exists`: `down()` is a non-destructive no-op (keeps `'bn'` row in `languages`).
  - `2026_12_02_220500` & `2026_12_04_180100`: `down()` drops the newly created tables (`report_*`, `export_jobs`, `import_jobs*`, `notification_preferences`), discarding any rows added post-migration.
  - `2026_12_04_040000` & `2026_12_05_180000`: rolling back `products.is_active` or `stores.display_name` will immediately re-trigger HTTP `422` on `/api/products` and `/api/warehouses` under `StockMate_Final` code.
  - `2026_12_07_000001_make_item_tax_type_nullable` (Stage B): `down()` reverts `tax_type` to `NOT NULL` and **will fail** if any row with `tax_type IS NULL` exists in `hold_items`, `sale_items`, or `quotation_items`.

**STOPPED HERE:** Awaiting explicit approval to run **Backup + Stage A (Migrations 1–7)**. Stage B remains gated for separate approval afterward.


---

### 6. Stage A Actual Execution Results (Completed 2026-12-18 — Stage B Still Pending)

1. **Fresh Pre-Stage A Backup (`PASS`):**
   - File: `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/mysql_all_databases_pre_stage_a.sql` (`29 MB`, `-- Dump completed on ...`)
   - SHA-256 (`shasum -a 256 -c`): **`OK`** (`edc3f663cf91578bcfcdc1b1df77baf55631dbed0d13e2a29b3ed09051f0b7bd`)
   - Confirmed all `5` application databases + `mysql` present in dump.

2. **Maintenance Mode & Sequential Execution of Migrations 1–7 (`PASS`):**
   - `php artisan down --retry=60` -> `/login` verified **`HTTP 503`**.
   - Executed individually via `--path` with `migrations` row verification (`1` row each) after every step:
     1. `2026_12_02_220500_create_phase_4b1_reporting_and_import_tables` -> `403ms DONE` (`Batch 21`, verified)
     2. `2026_12_04_030000_add_pack_size_to_products_table` -> `17ms DONE` (`Batch 22`, verified)
     3. `2026_12_04_040000_add_status_to_products_table` -> `23ms DONE` (`Batch 23`, verified)
     4. `2026_12_04_050000_ensure_bangla_language_exists` -> `3ms DONE` (`Batch 24`, verified)
     5. `2026_12_04_180000_upgrade_system_notifications_for_global_center` -> `63ms DONE` (`Batch 25`, verified)
     6. `2026_12_04_180100_create_notification_preferences_table` -> `39ms DONE` (`Batch 26`, verified)
     7. `2026_12_05_180000_add_profile_fields_to_stores_table` -> `17ms DONE` (`Batch 27`, verified)
   - `php artisan migrate:status`: `166` `Ran`; ONLY `2026_12_07_000001_make_item_tax_type_nullable` remains **`Pending`**.

3. **Post-Stage A Schema, Data & Regression Verification (`PASS`):**
   - New tables present: `export_jobs`, `import_job_errors`, `import_job_records`, `import_jobs`, `notification_preferences`, `report_schedules`, `report_templates`.
   - `products`: `pack_size` (`decimal(12,3)`), `pack_size_unit` (`varchar(32)`), `is_active` (`tinyint(1) NOT NULL DEFAULT 1`), `archived_at` (`timestamp NULL`); `1100 / 1100` products active.
   - `stores`: all `23` profile columns added (`show_logo=1`, `show_address=1`, `show_contact=1`, `default_print_format='a4'`); `163` existing stores intact.
   - `system_notifications`: all `8` columns and both composite indexes (`idx_sys_notif_tenant_user_read_created`, `idx_sys_notif_user_cat_created`) verified.
   - `languages`: `9` rows including `id=9` (`bn`, `বাংলা (Bangla)`).
   - `sale_items.tax_type`: unchanged (`int NO NULL`), `635` rows intact (`users=583`, `sales=194`).
   - Focused PHPUnit regression (after `php artisan up` removed `storage/framework/down` which had initially triggered maintenance-mode `422` in HTTP Feature tests): **`7/7` suites, `34` tests, `191` assertions `PASS`** (`DatabaseIsolationGuardTest`, `ProductCategoryManagementTest`, `StoreProfileManagementTest`, `Phase1WarehouseFoundationTest`, `Phase2WarehouseApiTest`, `Phase8UniversalReportExportTest`, `PosRedesignPhaseBBackendTest`).
   - `php artisan up` restored live traffic -> `/login` (`HTTP 200`), `/api/languages` (`HTTP 200`), and authenticated (`owner@freshmart.demo`, ephemeral token deleted after):
     - **`GET /api/products?page[size]=3` -> `HTTP 200` (`items=3`)**
     - **`GET /api/warehouses?page[size]=3` -> `HTTP 200` (`items=2`)**
     - `GET /api/config`, `/api/product-categories`, `/api/holds`, `/api/customers`, `/api/sales`, `/api/brands`, `/api/units` -> **`HTTP 200`**.

**Stopped after Stage A.** Stage B (`2026_12_07_000001_make_item_tax_type_nullable`) and Phase C (shadow container migration) remain unexecuted pending separate explicit approval.


---

### 7. Stage A Non-Zero Command Investigation (Read-Only Post-Stage-A Audit)

- **Exact Failing Command (sanitized):**
  ```zsh
  php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result "tests/Feature/ProductCategoryManagementTest.php"
  ```
  *(Executed inside a `set -euo pipefail` shell loop immediately after Stage A migrations while `php artisan down --retry=60` / `storage/framework/down` was intentionally active, and before reaching `php artisan up`.)*
- **Exit Code:** `1` (`set -euo pipefail` aborted the loop before running the remaining Feature suites or `php artisan up`).
- **Observed Error Output:**
  - `FAILURES! Tests: 3, Assertions: 6, Failures: 3.`
  - `Expected response status code [200] but received 422.` (tests 1 & 2) and `Expected response status code [404] but received 422.` (test 3).
  - Diagnostic follow-up on `PosRedesignPhaseBBackendTest.php` while still in maintenance mode printed the exact JSON payload: `{"success":false,"message":"Service Unavailable"}` (HTTP `422` returned by Laravel's exception handler wrapping `PreventRequestsDuringMaintenance` `503`).
- **Root Cause Classification:** **Test-execution timing / configuration issue** (`storage/framework/down` maintenance mode was active during HTTP `getJson()` Feature tests) — **NOT** an application bug or schema problem.
- **Impact:** Zero impact on database schema, business records, migrations, or runtime files. `DatabaseIsolationGuardTest` (`17/17`) and all Stage A schema/record verifications had already passed, and once `php artisan up` removed `storage/framework/down`, all `8` PHPUnit suites (`36` tests, `205` assertions) passed `100%`.

---

### 8. Post-Stage-A Read-Only Verification Results (Completed 2026-12-18)

1. **Maintenance Mode (`PASS`):** `storage/framework/down` absent (`MAINTENANCE_MODE=OFF`), `GET /login` -> `HTTP 200`.
2. **Migration Tracking (`PASS`):** `php artisan migrate:status` shows **`166` `Ran`** (`batches 21–27` verified in `migrations`, IDs `166–172`) and **`1` `Pending`** (`2026_12_07_000001_make_item_tax_type_nullable` NOT executed).
3. **Created Tables, Columns & Indexes (`PASS`):**
   - `7` new tables verified: `export_jobs`, `import_job_errors`, `import_job_records`, `import_jobs`, `notification_preferences`, `report_schedules`, `report_templates`.
   - `products`: `4` new columns (`pack_size`, `pack_size_unit`, `is_active`, `archived_at`); `stores`: `23` new columns; `system_notifications`: `8` new columns + `2` composite indexes (`idx_sys_notif_tenant_user_read_created`, `idx_sys_notif_user_cat_created`); `hold_items`/`sale_items`/`quotation_items.tax_type` remain `int NO NULL`.
4. **Business Record Counts Intact (`PASS`):** `users=583`, `stores=163`, `products=1100`, `sales=194`, `sale_items=635`, `hold_items=0`, `quotation_items=0`, `languages=9` (`bn` present).
5. **Focused Regression Suites (`PASS`):**
   - **PHPUnit (`8/8` suites, `36` tests, `205` assertions):** `DatabaseIsolationGuardTest` (`17`), `NullTaxItemPersistenceTest` (`2`), `ProductCategoryManagementTest` (`3`), `StoreProfileManagementTest` (`3`), `Phase1WarehouseFoundationTest` (`3`), `Phase2WarehouseApiTest` (`1`), `Phase8UniversalReportExportTest` (`3`), `PosRedesignPhaseBBackendTest` (`4`).
   - **POS Jest (`13/13` suites, `63` tests):** all `13` D12–D17 and POS suites passed (`3.194 s`).
6. **Live HTTP API Checks (`PASS`, `owner@freshmart.demo` ephemeral token cleaned up):**
   - `/login`, `/api/languages`, `/api/config`, `/api/products?page[size]=5`, `/api/warehouses?page[size]=5`, `/api/sales?page[size]=5`, `/api/holds`, `/api/customers?page[size]=5`, `/api/product-categories?page[size]=5`, `/api/brands?page[size]=5`, `/api/units?page[size]=5`, `/api/main-products?page[size]=5` — **all returned `HTTP 200`**.
7. **Backup & Environment Integrity (`PASS`):**
   - `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/mysql_all_databases_pre_stage_a.sql` (`29 MB`) verified via `shasum -a 256 -c` (`OK`).
   - All `4` Docker containers (`app`, `mysql`, `shadow_runner`, `shadow_mysql`), all `3` volumes, `Stock_Mate`, `digital-inventory-with-pos`, Git remote/HEAD (`23dc1e1`), and production remain unchanged.

---

### 9. Separate Stage B Execution Recommendation (`2026_12_07_000001_make_item_tax_type_nullable`)

**Assessment:** **READY FOR SEPARATE APPROVAL.** Stage A stability and pre-Stage B item counts (`hold_items=0`, `sale_items=635` with `0` NULLs, `quotation_items=0`, `doctrine/dbal 3.10.2` installed) are verified clean.

1. **Pre-Stage B Backup (`[READ-ONLY -> BACKUP FILE]`):**
   Capture a fresh post-Stage-A / pre-Stage-B SQL dump (`mysql_all_databases_pre_stage_b.sql` + `.sha256`) before altering `tax_type`.
2. **Maintenance Mode & Controlled Execution (`[DB-CHANGING]`):**
   ```zsh
   docker exec digital_inventory_pos_app php artisan down --retry=60
   curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8000/login   # expect 503
   docker exec digital_inventory_pos_app php artisan migrate \
     --path="database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php" --force
   ```
3. **Post-Stage B Verification (While Down, Then After `php artisan up`):**
   - Confirm `php artisan migrate:status` shows `167` `Ran`, `0` `Pending`.
   - Confirm `SHOW COLUMNS FROM {hold_items,sale_items,quotation_items} WHERE Field='tax_type'` shows `int`, `Null: YES`, `Default: NULL`.
   - Confirm `sale_items` remains `635` rows with `635` `tax_type=1`.
   - Run `docker exec digital_inventory_pos_app php artisan up`, verify `/login` `HTTP 200`, re-run PHPUnit `NullTaxItemPersistenceTest` + `ProductCategoryManagementTest` + `PosRedesignPhaseBBackendTest` and live POS API read-only checks.
4. **Rollback Note:** `migrate:rollback --step=1` succeeds cleanly only if zero `NULL` `tax_type` rows have been written into `hold_items`, `sale_items`, or `quotation_items`; otherwise recover from `mysql_all_databases_pre_stage_b.sql`.

**STOPPED HERE:** Awaiting your explicit approval to execute **Stage B** (and separately **Phase C** shadow container migration when ready).


---

## 15. Stage B Execution & Verification Results (`2026_12_07_000001_make_item_tax_type_nullable`)

Executed under explicit **Stage B ONLY** approval inside `/Users/macminim4/Projects/StockMate_Final`.

### 1. Pre-Stage B Backup & Integrity (`PASS`)

- **Backup path:** `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/mysql_all_databases_pre_stage_b.sql`
- **Checksum file:** `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/mysql_all_databases_pre_stage_b.sql.sha256`
- **Size:** `29M` (readable, non-empty, `-- Dump completed on` footer present)
- **SHA-256:** `0e67a1a7f2e911b35e541e986e5bdec03724747ed0fc6927231ce6bdc42e1f8e` (`shasum -a 256 -c` -> `OK`)
- **Included databases (`6` schemas, all `5` application DBs + `mysql`):** `mysql`, `digital_inventory_pos`, `digital_inventory_pos_test`, `digital_inventory_pos_testing`, `stockmate_staging_p2`, `stockmate_test`

### 2. Controlled Migration Execution & Schema Verification (`PASS`)

1. **Maintenance Mode Enabled:** `docker exec digital_inventory_pos_app php artisan down --retry=60` -> `GET http://127.0.0.1:8000/login` returned `HTTP 503`.
2. **Exact Migration Command:**
   ```zsh
   docker exec digital_inventory_pos_app php artisan migrate --path="database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php" --force
   ```
   - **Exit Code:** `0`
   - **Output:** `2026_12_07_000001_make_item_tax_type_nullable .................... 89ms DONE`
3. **Migration Status (Verified While Down):**
   - **`167` `Ran`**, **`0` `Pending`**
   - `2026_12_07_000001_make_item_tax_type_nullable ..................... [28] Ran`
4. **Schema Verification (`SHOW COLUMNS`):**
   - `hold_items.tax_type`: `Type = int`, `Null = YES`, `Default = NULL`
   - `sale_items.tax_type`: `Type = int`, `Null = YES`, `Default = NULL`
   - `quotation_items.tax_type`: `Type = int`, `Null = YES`, `Default = NULL`
5. **Before / After Business Row Counts & `tax_type` NULL Counts:**

| Table / Metric | Before Stage B | After Stage B (While Down) | Delta |
|---|---:|---:|---:|
| `users` | `583` | `583` | `0` |
| `stores` | `163` | `163` | `0` |
| `products` | `1100` | `1100` | `0` |
| `sales` | `194` | `194` | `0` |
| `sale_items` | `635` | `635` | `0` |
| `hold_items` | `0` | `0` | `0` |
| `quotation_items` | `0` | `0` | `0` |
| `hold_items` (`tax_type IS NULL`) | `0` | `0` | `0` |
| `sale_items` (`tax_type IS NULL`) | `0` | `0` | `0` |
| `quotation_items` (`tax_type IS NULL`) | `0` | `0` | `0` |

6. **Availability Restored:** `docker exec digital_inventory_pos_app php artisan up` -> `storage/framework/down` absent (`DOWN_FILE=ABSENT`), `GET http://127.0.0.1:8000/login` returned `HTTP 200`.

### 3. Regression Test Results (Run After `php artisan up`)

- **PHPUnit (`8/8` suites passed — `36` tests, `205` assertions, `0` failures, `0` skipped):**
  - `tests/Feature/NullTaxItemPersistenceTest.php`: `2` tests, `14` assertions (`0.12s`)
  - `tests/Unit/DatabaseIsolationGuardTest.php`: `17` tests, `30` assertions (`0.18s`)
  - `tests/Feature/ProductCategoryManagementTest.php`: `3` tests, `24` assertions (`0.16s`)
  - `tests/Feature/StoreProfileManagementTest.php`: `3` tests, `25` assertions (`0.17s`)
  - `tests/Feature/Phase1WarehouseFoundationTest.php`: `3` tests, `23` assertions (`0.10s`)
  - `tests/Feature/Phase2WarehouseApiTest.php`: `1` test, `11` assertions (`0.07s`)
  - `tests/Feature/Phase8UniversalReportExportTest.php`: `3` tests, `38` assertions (`0.16s`)
  - `tests/Feature/PosRedesignPhaseBBackendTest.php`: `4` tests, `40` assertions (`0.19s`)
- **POS / D12–D17 Jest (`13/13` suites passed — `63` tests, `63` passed, `0` failed, `0` snapshots, `3.182 s`):**
  - All `13` suites passed: `prepareCartArrayNullTax.test.js`, `sharedMethodNullTax.test.js`, `posD17RoundingModalHold.test.js`, `posRedesignPhaseD2.test.js`, `posRedesignPhaseD2_2.test.js`, `posRedesignPhaseD2_3.test.js`, `posRedesignPhaseD2_9.test.js`, `multiPricePhase3PosCart.test.js`, `hishnaMultiWarehousePos.test.js`, `posSettingsPhaseC.test.js`, `phaseC1Batch4Checkout.test.js`, `receiptVariationDisplay.test.js`, `thermalReceipt80mm.test.js`.
  - **Console Warnings (Non-failing):** React dev `console.error` ref-forwarding warning on `PosMainPage` in `posRedesignPhaseD2*.test.js` and `@formatjs/intl` `MISSING_TRANSLATION` warning for `amount.title` in `thermalReceipt80mm.test.js`. Zero test failures.

### 4. Authenticated Live HTTP API Verification (`PASS`)

Executed against `http://127.0.0.1:8000` using an ephemeral Sanctum token for authorized account `owner@freshmart.demo` (token count `before=19`, `after=19` after immediate cleanup; no tokens or credentials recorded):

| Endpoint | HTTP Status |
|---|---:|
| `/login` | `200` |
| `/api/languages` | `200` |
| `/api/config` | `200` |
| `/api/products` | `200` |
| `/api/warehouses` | `200` |
| `/api/sales` | `200` |
| `/api/holds` | `200` |
| `/api/customers` | `200` |
| `/api/product-categories` | `200` |
| `/api/brands` | `200` |
| `/api/units` | `200` |
| `/api/main-products` | `200` |

### 5. Scope & Boundary Confirmation (`PASS`)

- **Phase C / Shadow Environment:** Untouched (`digital_inventory_pos_shadow_mysql` `fb18338626d5` and `digital_inventory_pos_shadow_runner` `5af531004d98` remain running unchanged; `Stock_Mate` and `digital-inventory-with-pos` symlink remain intact).
- **GitHub & Production:** Untouched (`HEAD` remains `23dc1e1`; no commits, pushes, merges, tags, or production changes performed).
- **No Unapproved Side Effects:** Only `2026_12_07_000001_make_item_tax_type_nullable` executed (`167 Ran`, `0 Pending`), zero test data inserted into active MySQL business tables.

**STOPPED HERE:** Stage B complete and verified. Awaiting your separate explicit approval before Phase C (shadow container migration), GitHub synchronization, or Production deployment.
