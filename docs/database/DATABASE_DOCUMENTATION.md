# Database Documentation

## Connection setup

The active `.env` now uses XAMPP MariaDB at `127.0.0.1:3306`, database `event_equipment_system`, user `root`, and an empty local password. Laravel was verified using a direct PDO query and reports MySQL/MariaDB 10.4.32. All 16 migrations have been applied; the database contains 21 tables. The prior SQLite database remains untouched, and its records were not copied.

For a fresh local setup, create the database in phpMyAdmin and use these `.env` values:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=event_equipment_system
DB_USERNAME=root
DB_PASSWORD=
```

Set `DB_PASSWORD` to the password configured for the local MySQL user. Then run `php artisan config:clear`, `php artisan migrate`, and `php artisan db:seed`. Do not run `migrate:fresh` against a database containing data.

## Tables

### `users`

Stores credentials, account identifiers, legacy profile fields, and the assigned role.

- `id`: existing primary key; preserved.
- `employee_id`: nullable unique institutional or employee identifier. Existing values are backfilled from `account_id`.
- `username`: nullable unique login name. Existing values are backfilled from `account_id`.
- `password`: Laravel password hash; plaintext is never written to this column.
- `role_id`: nullable foreign key to `roles.id`, restricted from deletion while assigned.
- `status`: canonical `active` or `inactive` login status.
- `is_initial_admin`: marks the protected initial administrator.
- `account_id`, `role`, and `account_status`: retained legacy columns for current application compatibility.
- `name`, `first_name`, `middle_name`, `last_name`, `email`, `email_verified_at`, and `remember_token`: Laravel identity and recovery/profile fields. Email is nullable.
- `department`, `position`, `user_type`, `course`, and `year_level`: existing event-system profile attributes.
- `last_login_at`, `last_activity_at`, `must_change_password`, and `temp_password_issued_at`: existing account security/activity fields.
- `created_at`, `updated_at`: Laravel timestamps.

### `roles`

- `id`: primary key.
- `role_name`: unique display name (`Admin`, `MISO Staff`, `Department User`).
- `slug`: unique stable authorization identifier (`admin`, `staff`, `department_user`).
- `description`, `created_at`, `updated_at`.

### `permissions`

- `id`: primary key.
- `permission_name`: unique permission label/key.
- `slug`: unique permission identifier used by middleware.
- `description`, `created_at`, `updated_at`.

### `role_permissions`

- `id`: primary key.
- `role_id`: foreign key to roles; cascades when a role is deleted.
- `permission_id`: foreign key to permissions; cascades when a permission is deleted.
- `created_at`, `updated_at`.
- Unique pair `(role_id, permission_id)` prevents duplicate grants.

### `activity_logs`

Existing audit table; account events use `action` as the activity name and `description` for details.

- `id`, nullable `user_id` (set null if the actor is deleted), `user_name`, `role`, `action`, nullable `description`, nullable `related_type`/`related_id`, nullable `department`/`ip_address`, and timestamps.

### Existing import history tables

The project already has `import_batches` and `import_errors`; these are reused rather than creating duplicate `account_import_logs` and `account_import_rows` tables.

- `import_batches`: uploader (`uploaded_by`, set null when deleted), filename, target/mode, total rows, created/updated/invalid/skipped counts, and the added `successful_records`/`failed_records` counts.
- `import_errors`: each import row's sheet and row number, legacy `account_id`/`errors`, and added `username`, `status`, and `error_message`. The account importer records successful, skipped, and failed rows here.

### `password_reset_tokens`

Laravel's existing password broker table: email primary key, reset token, and nullable creation timestamp. Existing password reset routes continue to use Laravel's broker.

### Existing event-system tables

- `events`: `id`, `title`, unique `slug`, `description`, `category`, `organizing_department`, `venue`, `starts_at`, `ends_at`, nullable `image_path`, `miso_approved` (false by default), `is_published` (false by default), nullable `approved_at`, timestamps. Indexed for category/department and public schedule.
- `event_requests`: `id`, required `user_id`, `title`, `description`, `category`, `department`, `venue`, `starts_at`, `ends_at`, `status` (pending by default), nullable `remarks`, nullable `processed_by`, nullable `processed_at`, timestamps. Requester deletion cascades; processor deletion sets null. Indexed by user/status/start date.
- `equipment`: `id`, `name`, unique `slug`, `description`, `category`, `availability_status` (available by default), `quantity` (0 by default), nullable `image_path`, `is_public` (true by default), `available_quantity` (0 by default), `borrowed_quantity` (0 by default), `condition` (Good by default), timestamps. Indexed for the public catalog.
- `equipment_categories`: `id`, unique `name`, timestamps. The existing equipment `category` remains a string for compatibility.
- `equipment_requests`: `id`, required `user_id` and `equipment_id`, `quantity` (1 by default), `needed_on`, `purpose`, `status` (pending by default), timestamps. Requester deletion cascades; equipment deletion is restricted. Indexed by user/equipment/status.
- `equipment_returns`: `id`, required `equipment_request_id`, `equipment_id`, `quantity`, and `returned_at`; nullable `processed_by`, `condition`, and `remarks`; timestamps. Request deletion cascades; equipment deletion is restricted; processor deletion sets null.

### Laravel infrastructure tables

- `sessions`: `id` primary key, nullable `user_id`, `ip_address`, `user_agent`, `payload`, and indexed `last_activity`.
- `cache`: `key` primary key, `value`, and `expiration`; `cache_locks`: `key` primary key, `owner`, and `expiration`.
- `jobs`: `id`, `queue`, `payload`, `attempts`, nullable `reserved_at`, `available_at`, and `created_at`.
- `job_batches`: string `id` primary key, `name`, total/pending/failed job counts, `failed_job_ids`, `options`, nullable `cancelled_at`, `created_at`, and `finished_at`.
- `failed_jobs`: `id`, unique `uuid`, `connection`, `queue`, `payload`, `exception`, and `failed_at`.
- `migrations`: `id`, migration filename, and migration batch number; Laravel uses it to track applied migrations.

## Migrations and seeders

- `0001_01_01_000000_create_users_table`: Laravel users, password reset tokens, and sessions.
- `2026_11_22_074551` through `074554`: events, equipment, and their request tables.
- `2026_12_03_103217_add_eventora_account_and_activity_fields`: legacy account/profile fields.
- `2026_12_03_103219_create_activity_logs_table`: existing activity history.
- `2026_12_03_104102_create_import_batches_and_errors_tables`: existing import history.
- `2026_12_03_104250` and `104251`: equipment operations, categories, and returns.
- `2026_12_03_105811_make_user_email_optional`: nullable email.
- `2026_12_04_122425_add_database_roles_and_identifiers`: adds roles, permissions, pivot, account identifiers/status, and backfills existing users without replacing passwords or IDs.
- `2026_12_04_123529_extend_existing_import_history_for_account_results`: adds import outcome details and backfills old counters.
- `2026_12_04_130000_allow_initial_admin_direct_login`: keeps the initial Admin's `must_change_password` false; temporary account password-change flags are not altered.
- `RoleSeeder`: creates the three built-in roles and default permissions. It restores the built-in permission sets if rerun.
- `AdminSeeder`: creates `Adm2026-01` with initial password `admin@123` only if no existing Admin is found. If an Admin exists, the password is preserved. The initial Admin is marked protected and can sign in without a forced first-login password change, in line with the later migration.
- `DatabaseSeeder`: calls `RoleSeeder` and then `AdminSeeder`.

The new migrations are additive; they do not drop existing tables, reset IDs, or overwrite existing hashes. The target MySQL database was verified empty before these migrations ran. Migration rollback after the new fields have been populated can remove newly entered identifiers and permission assignments, so export data before manually rolling these migrations back. See [MYSQL_SETUP_GUIDE.md](MYSQL_SETUP_GUIDE.md) for the exact XAMPP commands and the live schema inventory.
