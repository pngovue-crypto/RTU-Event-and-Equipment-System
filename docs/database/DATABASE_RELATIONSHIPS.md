# Database Relationships

```mermaid
erDiagram
    ROLES ||--o{ USERS : assigns
    ROLES ||--o{ ROLE_PERMISSIONS : grants
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : includes
    USERS ||--o{ ACTIVITY_LOGS : generates
    USERS ||--o{ IMPORT_BATCHES : uploads
    IMPORT_BATCHES ||--o{ IMPORT_ERRORS : records
    USERS ||--o{ EVENT_REQUESTS : submits
    USERS ||--o{ EQUIPMENT_REQUESTS : submits
    EQUIPMENT ||--o{ EQUIPMENT_REQUESTS : requested_for
    EQUIPMENT_REQUESTS ||--o{ EQUIPMENT_RETURNS : returned_as
    USERS ||--o{ EQUIPMENT_RETURNS : processes
```

## Account access

Each user has one `role_id`. A role can be assigned to many users. Roles and permissions are many-to-many through `role_permissions`, whose composite unique index prevents duplicate grants. Deleting a role assigned to a user is restricted; deleting an unassigned role cascades its pivot rows. The built-in Admin role is fixed by the role-management UI.

## Audit and imports

An activity log may outlive its actor: `activity_logs.user_id` becomes null when its user is deleted. Import batches similarly retain history if the uploader is deleted. Import result rows belong to one batch and cascade with that batch. The current schema retains `import_batches` and `import_errors` as the account-import log and row-result tables to preserve older imports.

## Requests and equipment

Event and equipment requests reference their requesting user. Equipment requests also reference the equipment item. Return records reference the equipment request and equipment, and optionally the staff user who processed the return. Existing event and equipment foreign keys are preserved by the RBAC migrations.

## Password recovery

`password_reset_tokens` is keyed by email and is used by Laravel's password broker. It has no direct foreign key to `users`, matching Laravel's standard reset-token structure and allowing token expiry/deletion to remain broker-managed.
