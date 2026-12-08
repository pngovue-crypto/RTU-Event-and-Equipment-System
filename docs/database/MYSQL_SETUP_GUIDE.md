# MySQL Setup Guide (XAMPP)

Verified locally on 2026-12-04: XAMPP MariaDB 10.4.32 at `127.0.0.1:3306` accepts the local `root` account with an empty password. The Laravel `.env` now selects `mysql` and `event_equipment_system`. The new database was empty before migration; no SQLite data was copied.

## Step 1: Start XAMPP

1. Open **XAMPP Control Panel**.
2. Click **Start** beside **Apache** (phpMyAdmin and the local Laravel site use it).
3. Click **Start** beside **MySQL**.
4. Confirm both show **Running**. Keep the MySQL port at `3306`.

## Step 2: Open phpMyAdmin

Open `http://localhost/phpmyadmin` in a browser.

## Step 3: Create the database

1. Select **Databases**.
2. In **Create database**, enter `event_equipment_system`.
3. Select collation `utf8mb4_unicode_ci`.
4. Click **Create**.

Do not drop or reuse an unrelated database. The XAMPP MySQL server was verified to have no database with this name before setup.

## Step 4: Configure Laravel `.env`

The current local XAMPP root password was verified as empty. The active `.env` contains:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=event_equipment_system
DB_USERNAME=root
DB_PASSWORD=
```

For this local XAMPP install, keep `DB_PASSWORD` empty. If you later set a MySQL root password, update `DB_PASSWORD` to match it; do not copy this local root setup to production.

## Step 5: Run the migrations

Open **Command Prompt (CMD)** and run:

```bat
cd /d C:\xampp1\htdocs\Event_and_Equipment_System
php artisan config:clear
php artisan migrate:status
php artisan migrate --no-interaction
```

`migrate` uses the migrations already in `database/migrations`; do not run `migrate:fresh` or `db:wipe`. The 16 migrations applied to this database are:

```text
0001_01_01_000000_create_users_table
0001_01_01_000001_create_cache_table
0001_01_01_000002_create_jobs_table
2026_11_22_074551_create_events_table
2026_11_22_074552_create_equipment_table
2026_11_22_074553_create_event_requests_table
2026_11_22_074554_create_equipment_requests_table
2026_12_03_103217_add_eventora_account_and_activity_fields
2026_12_03_103219_create_activity_logs_table
2026_12_03_104102_create_import_batches_and_errors_tables
2026_12_03_104250_add_equipment_operations_fields
2026_12_03_104251_create_equipment_categories_and_returns_tables
2026_12_03_105811_make_user_email_optional
2026_12_04_122425_add_database_roles_and_identifiers
2026_12_04_123529_extend_existing_import_history_for_account_results
2026_12_04_130000_allow_initial_admin_direct_login
```

## Step 6: Seed roles, permissions, and the initial Admin

Run the existing seeders explicitly:

```bat
php artisan db:seed --class=RoleSeeder --no-interaction
php artisan db:seed --class=AdminSeeder --no-interaction
```

`RoleSeeder` creates the three built-in roles and 14 permissions. `AdminSeeder` is idempotent and preserves the password of an existing Admin. On a new database it creates exactly one initial Admin:

```text
Username: Adm2026-01
Password: admin@123
```

The initial Admin can sign in directly; changing the password immediately is strongly recommended. Imported and reset accounts are still forced to change temporary passwords. Do not rerun this seeder against a populated database without first reviewing the existing Admin account.

## Step 7: Verify tables in phpMyAdmin

In phpMyAdmin, select `event_equipment_system`, open **Structure**, and confirm these 21 tables exist:

```text
activity_logs
cache
cache_locks
equipment
equipment_categories
equipment_requests
equipment_returns
event_requests
events
failed_jobs
import_batches
import_errors
job_batches
jobs
migrations
password_reset_tokens
permissions
role_permissions
roles
sessions
users
```

To list all names and column definitions from CMD:

```bat
C:\xampp1\mysql\bin\mysql.exe --protocol=TCP -h 127.0.0.1 -P 3306 -u root --skip-password -D event_equipment_system -e "SHOW TABLES;"
C:\xampp1\mysql\bin\mysql.exe --protocol=TCP -h 127.0.0.1 -P 3306 -u root --skip-password -D event_equipment_system -e "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION;"
C:\xampp1\mysql\bin\mysql.exe --protocol=TCP -h 127.0.0.1 -P 3306 -u root --skip-password -D event_equipment_system -e "SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;"
```

### Complete table inventory

Types below are the live MariaDB 10.4 types. Unless noted, `created_at` and `updated_at` are nullable `timestamp` columns. Unique keys are listed separately from primary keys.

| Table | Columns (type) | Primary key, foreign keys, unique constraints and relationships |
|---|---|---|
| `users` | `id bigint unsigned`; `account_id varchar(255) NULL`; `role varchar(255)`; `name varchar(255)`; `first_name`, `middle_name`, `last_name`, `department`, `position`, `user_type`, `course`, `year_level varchar(255) NULL`; `account_status varchar(255)`; `last_login_at`, `last_activity_at timestamp NULL`; `must_change_password tinyint(1)`; `temp_password_issued_at timestamp NULL`; `email varchar(255) NULL`; `email_verified_at timestamp NULL`; `password varchar(255)`; `remember_token varchar(100) NULL`; timestamps; `employee_id`, `username varchar(255) NULL`; `role_id bigint unsigned NULL`; `status varchar(255)`; `is_initial_admin tinyint(1)` | PK `id`. Unique: `account_id`, `email`, `employee_id`, `username`. FK `role_id -> roles.id`, `ON DELETE RESTRICT`. Indexed: `(role, account_status)`, `(department, user_type)`, `status`. A role has many users. |
| `roles` | `id bigint unsigned`; `role_name varchar(255)`; `slug varchar(255)`; `description varchar(255) NULL`; timestamps | PK `id`. Unique: `role_name`, `slug`. Has many users; many-to-many permissions via `role_permissions`. |
| `permissions` | `id bigint unsigned`; `permission_name varchar(255)`; `slug varchar(255)`; `description varchar(255) NULL`; timestamps | PK `id`. Unique: `permission_name`, `slug`. Many-to-many roles via `role_permissions`. |
| `role_permissions` | `id`, `role_id`, `permission_id bigint unsigned`; timestamps | PK `id`; unique pair `(role_id, permission_id)`. FKs to `roles.id` and `permissions.id`, both `ON DELETE CASCADE`. |
| `activity_logs` | `id bigint unsigned`; `user_id bigint unsigned NULL`; `user_name`, `role`, `action varchar(255)`; `description text NULL`; `related_type varchar(255) NULL`; `related_id bigint unsigned NULL`; `department varchar(255) NULL`; `ip_address varchar(45) NULL`; timestamps | PK `id`. FK `user_id -> users.id`, `ON DELETE SET NULL`. Indexed `(action, created_at)` and `(role, department, created_at)`. User has many activity logs. |
| `import_batches` | `id bigint unsigned`; `uploaded_by bigint unsigned NULL`; `filename`, `target_role`, `mode varchar(255)`; `total_rows`, `created_count`, `updated_count`, `invalid_count`, `skipped_count`, `successful_records`, `failed_records int unsigned`; timestamps | PK `id`. FK `uploaded_by -> users.id`, `ON DELETE SET NULL`. One batch has many import rows. |
| `import_errors` | `id bigint unsigned`; `import_batch_id bigint unsigned`; `sheet_name varchar(255)`; `row_number int unsigned`; `account_id varchar(255) NULL`; `errors text`; timestamps; `username varchar(255) NULL`; `status varchar(255)`; `error_message text NULL` | PK `id`. FK `import_batch_id -> import_batches.id`, `ON DELETE CASCADE`. Reused as account import row results; no duplicate `account_import_rows` table. |
| `password_reset_tokens` | `email varchar(255)`; `token varchar(255)`; `created_at timestamp NULL` | PK `email`. No FK, following Laravel's password broker schema. |
| `sessions` | `id varchar(255)`; `user_id bigint unsigned NULL`; `ip_address varchar(45) NULL`; `user_agent text NULL`; `payload longtext`; `last_activity int` | PK `id`; indexes on `user_id`, `last_activity`. No FK. |
| `cache` | `key varchar(255)`; `value mediumtext`; `expiration bigint` | PK `key`; index on `expiration`. |
| `cache_locks` | `key varchar(255)`; `owner varchar(255)`; `expiration bigint` | PK `key`; index on `expiration`. |
| `jobs` | `id bigint unsigned`; `queue varchar(255)`; `payload longtext`; `attempts smallint unsigned`; `reserved_at int unsigned NULL`; `available_at`, `created_at int unsigned` | PK `id`; index on `queue`. |
| `job_batches` | `id`, `name varchar(255)`; `total_jobs`, `pending_jobs`, `failed_jobs int`; `failed_job_ids longtext`; `options mediumtext NULL`; `cancelled_at int NULL`; `created_at int`; `finished_at int NULL` | PK `id`. |
| `failed_jobs` | `id bigint unsigned`; `uuid`, `connection`, `queue varchar(255)`; `payload`, `exception longtext`; `failed_at timestamp` | PK `id`; unique `uuid`; index `(connection, queue, failed_at)`. |
| `events` | `id bigint unsigned`; `title`, `slug`, `category`, `organizing_department`, `venue varchar(255)`; `description text`; `starts_at`, `ends_at datetime`; `image_path varchar(255) NULL`; `miso_approved`, `is_published tinyint(1)`; `approved_at timestamp NULL`; timestamps | PK `id`; unique `slug`; indexes `(miso_approved, is_published, starts_at)` and `(category, organizing_department)`. |
| `event_requests` | `id`, `user_id bigint unsigned`; `title`, `category`, `department`, `venue`, `status varchar(255)`; `description`, `remarks text` (`remarks` nullable); `starts_at`, `ends_at datetime`; `processed_by bigint unsigned NULL`; `processed_at timestamp NULL`; timestamps | PK `id`. FK `user_id -> users.id`, `ON DELETE CASCADE`; `processed_by -> users.id`, `ON DELETE SET NULL`. Index `(user_id, status, starts_at)`. |
| `equipment` | `id bigint unsigned`; `name`, `slug`, `category`, `availability_status`, `condition varchar(255)`; `description text`; `quantity`, `available_quantity`, `borrowed_quantity int unsigned`; `image_path varchar(255) NULL`; `is_public tinyint(1)`; timestamps | PK `id`; unique `slug`; index `(is_public, availability_status, category)`. Category remains a string; it does not FK to `equipment_categories`. |
| `equipment_categories` | `id bigint unsigned`; `name varchar(255)`; timestamps | PK `id`; unique `name`. |
| `equipment_requests` | `id`, `user_id`, `equipment_id bigint unsigned`; `quantity int unsigned`; `needed_on date`; `purpose text`; `status varchar(255)`; timestamps | PK `id`. FK `user_id -> users.id`, `ON DELETE CASCADE`; `equipment_id -> equipment.id`, `ON DELETE RESTRICT`. Index `(user_id, equipment_id, status)`. |
| `equipment_returns` | `id`, `equipment_request_id`, `equipment_id bigint unsigned`; `processed_by bigint unsigned NULL`; `quantity int unsigned`; `condition varchar(255) NULL`; `remarks text NULL`; `returned_at timestamp`; timestamps | PK `id`. FK request `ON DELETE CASCADE`; equipment `ON DELETE RESTRICT`; processor `users.id ON DELETE SET NULL`. |
| `migrations` | `id int unsigned`; `migration varchar(255)`; `batch int` | PK `id`; migration names are recorded by Laravel. |

## Step 8: Verify Laravel's active connection

Run:

```bat
php artisan config:clear
php artisan config:show database.default
php artisan tinker --execute="dump(DB::select('SELECT DATABASE() AS selected_database, CURRENT_USER() AS authenticated_user, VERSION() AS server_version'))"
```

The default must show `mysql`; the SQL result must show `event_equipment_system` and `root@localhost`. A TCP-open check alone is not sufficient. `php artisan db:show` may fail on this XAMPP MariaDB because its `performance_schema.session_status` table is unavailable; the direct Laravel PDO query above verifies the real connection.

After migrations are complete, run the requested cache commands:

```bat
php artisan cache:clear
php artisan config:cache
```

## Step 9: Test Admin, Staff, and Department User logins

1. Start the app from CMD: `php artisan serve --host=127.0.0.1 --port=8000`.
2. Open `http://127.0.0.1:8000/login`.
3. Sign in as `Adm2026-01` with the initial password `admin@123`, then immediately change it.
4. In Admin account management or **Account Imports**, create one MISO Staff account and one Department User account. Use their generated/imported usernames and temporary passwords, then test each at the same login page. Both will be prompted to change the temporary password.
5. Before running tests, clear the cached MySQL configuration so PHPUnit can use its isolated in-memory SQLite settings. Never run `RefreshDatabase` tests with the cached live MySQL config:

```bat
php artisan config:clear
php artisan test --compact
php artisan config:cache
php artisan config:show database.default
```

The final `config:show` must again report `mysql`. The suite covers Admin, Staff, and Department User login redirects and verifies a 503 response when the MySQL test connection is unavailable. PHPUnit uses `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:` from `phpunit.xml`; tests do not touch the live MySQL records.

## Step 10: Back up and restore

Create a dated SQL backup before changing schema or moving records:

```bat
cd /d C:\xampp1\htdocs\Event_and_Equipment_System
C:\xampp1\mysql\bin\mysqldump.exe --protocol=TCP -h 127.0.0.1 -P 3306 -u root --skip-password --single-transaction --routines --triggers event_equipment_system > storage\app\event_equipment_system-2026-12-04.sql
```

Restore only into a new or confirmed-empty database. On an existing populated database, table creation may fail or inserts may conflict; never run it against a database whose contents must be preserved:

```bat
C:\xampp1\mysql\bin\mysql.exe --protocol=TCP -h 127.0.0.1 -P 3306 -u root --skip-password event_equipment_system < storage\app\event_equipment_system-2026-12-04.sql
```

The previous SQLite database remains unchanged and is not copied by these setup steps. To back up the existing SQLite file, first stop the Laravel development server and any process that could write to it, then run:

```bat
cd /d C:\xampp1\htdocs\Event_and_Equipment_System
copy /b database\database.sqlite storage\app\database-sqlite-2026-12-04.sqlite.backup
certutil -hashfile storage\app\database-sqlite-2026-12-04.sqlite.backup SHA256
```

Keep that backup separate from the MySQL dump. Migrating SQLite records is a separate data-migration project: inspect the SQLite backup, map IDs/foreign keys and roles, account for the MySQL initial Admin's existing ID, plan duplicate handling, test an import against a disposable copy, verify row counts and relationships, and approve a transactional import/rollback plan before moving any records. No SQLite records have been migrated by this implementation.
