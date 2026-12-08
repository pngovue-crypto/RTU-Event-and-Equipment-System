# Authorization Guide

## Enforcement

Protected browser routes use Laravel's `auth` middleware, database-backed `role` middleware, and where appropriate the `permission` middleware. Authorization is enforced on the server for direct URL and form submissions; navigation visibility is not the security boundary. The aliases are registered in `bootstrap/app.php`.

A user's canonical role is `users.role_id -> roles.id`; permissions are resolved through `role_permissions`. The legacy `users.role` string remains for compatibility with existing application code and audit records. Role and permission changes are recorded in `activity_logs`.

## Built-in access

- **Admin**: administrative dashboard, account management, import preview/confirmation/history, reporting, activity logs, and role permission management. The initial Admin is protected from deactivation and demotion. Account creation and spreadsheet imports cannot create another Admin. The Admin role permission set is fixed to prevent accidental lockout.
- **MISO Staff**: staff dashboard and only the operations permitted by its database grants, including event review and equipment management by default. It cannot reach Admin routes or account import/management routes.
- **Department User**: department dashboard, event/equipment request submission, and its own request listings. Existing dashboard queries scope records to the authenticated user's ID. It cannot reach Admin or staff operations.

The Admin settings page is a read-only overview of application name, environment, timezone, locale, session lifetime, and secure-cookie status. The project has no persistent settings store, so it does not change `.env` or database configuration.

The permission editor can adjust non-admin roles only within each role's built-in allowlist. It rejects attempts to grant administrative permissions to staff or department users. Route groups still check roles, and sensitive sections additionally check their permission slugs.

## Adding protected routes

Put new web routes inside `auth` and `password.change.required` groups as appropriate. Add the least-privilege role and permission middleware to the route itself. For APIs, use API authentication middleware and call the same policy/gate or permission checks; this project currently defines no API routes. Never accept a role or permission claim from request data as proof of authorization.
