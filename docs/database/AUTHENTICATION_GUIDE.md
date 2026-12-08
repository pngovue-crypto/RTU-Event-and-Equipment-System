# Authentication Guide

## Login

The web guard uses Laravel's Eloquent user provider and session guard. Login searches the MySQL-backed `users.username` field (case-insensitive) and retains `account_id` as a compatibility login for existing accounts. Unknown usernames, incorrect passwords, and inactive accounts receive the same generic authentication error. Passwords are checked with Laravel's configured hasher; inactive `status` or legacy `account_status` values are rejected.

Successful login calls Laravel's session authentication and regenerates the session ID. Logout calls `Auth::logout()`, invalidates the session, and regenerates the CSRF token. Login attempts are limited to six per minute per normalized username and IP address. State-changing web forms use Laravel's `web` middleware and Blade `@csrf` tokens.

## First login

A successful login for an account with `must_change_password=true` redirects to the password-change form. Middleware also redirects direct requests to other protected pages until the password is changed. Imported and reset accounts retain this requirement. The configured initial Admin is deliberately exempt by the later `allow_initial_admin_direct_login` migration and may reach the Admin dashboard immediately; change the initial password as soon as possible. The password-change form validates the current password and requires a strong confirmed replacement password.

The initial Admin credentials for a new empty database are:

- Username: `Adm2026-01`
- Initial password: `admin@123`

The initial Admin is not forced through the change-password screen. Change this password after the first login. If `AdminSeeder` finds an existing administrator, it preserves that account's password; in that case, use the existing password instead of assuming the default.

## Password reset

The existing Laravel password broker continues to use `password_reset_tokens` and email notifications. Since account email is optional, email-based recovery is available only for accounts with a valid email address. Admins can issue a temporary password from account management; that action marks the account for a password change.

## MySQL setup

Create an empty database through phpMyAdmin, configure the MySQL `DB_*` values in `.env`, clear cached configuration, then run `php artisan migrate` and the role/Admin seeders. The active application now uses MySQL; a direct Laravel PDO query verified the `event_equipment_system` database. Login uses Laravel's active default connection and returns HTTP 503 if that connection is unavailable; it never falls back to SQLite. Do not run `migrate:fresh` on a database with records. Follow [MYSQL_SETUP_GUIDE.md](MYSQL_SETUP_GUIDE.md) for setup and verification commands.
