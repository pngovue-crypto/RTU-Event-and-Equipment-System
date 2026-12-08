# Excel Account Import Guide

## Prepare a workbook

Use the Admin **Account Imports** page to download the `.xlsx` template. The first worksheet must contain these column headers:

```text
employee_id | username | password | role
```

Accepted role values are `MISO Staff` and `Department User` (the equivalent slugs `staff` and `department_user` are accepted). Admin roles are always rejected. The workbook may contain up to 5,000 data rows and must be at most 10 MB. `.xlsx` and `.xls` files are accepted.

Employee IDs may contain letters, numbers, dots, underscores, and hyphens, up to 64 characters. Usernames use the same characters and must be 3-64 characters. Passwords must be 8-128 characters. Format identifier/password cells as text in Excel if they contain leading zeroes or special characters.

## Preview and confirm

1. Sign in as an Admin and open **Account Imports**.
2. Upload the workbook. The server validates required headers, each row, accepted roles, in-file duplicates, and IDs already in the database.
3. Review the row numbers, identifiers, assigned roles, and validation status. Passwords are never rendered in the preview or stored in the session. The source workbook is encrypted in private local storage while awaiting confirmation.
4. Check the confirmation box and submit. The server re-reads and revalidates the encrypted workbook, then inserts valid accounts and row results in one database transaction.
5. Open **Import History** to review successful, skipped, and failed rows, including Excel row numbers and reasons.

Existing accounts are never updated by this importer. Duplicate usernames or employee IDs are skipped and recorded. Other invalid rows are marked failed. Each created account receives a Laravel password hash and `must_change_password=true`; the user must change it before accessing protected pages. Successful imports are audited in `activity_logs`.

The account-import history reuses `import_batches` and `import_errors` to retain previous application history. The older mapped-sheet importer remains available separately for existing workflows.
