# Personal data and retention

Modo CMS stores as little personal data as possible, but some features still
process IP addresses and form submissions. This page describes what is stored
and how to keep it under control.

## IP addresses

IP addresses are never stored in plaintext. Analytical visits, form submissions
and the cookie-consent log store an HMAC-SHA-256 hash produced by
`Core\Privacy::hashIp()`.

The HMAC key is a random salt generated on first use and stored in
`data/privacy-salt-YYYY-MM-DD.key`. The salt rotates every day, so hashes from
different days cannot be linked. The file is readable only by the web server
user and is protected from HTTP access by the `data/.htaccess` rules.

Old salt files are removed by the cron job after seven days.

## Retention

The scheduler deletes old personal data automatically:

| Data | Setting | Default |
|---|---|---|
| Form submissions (`modo_form_submissions`) | `form_retention_days` | 90 days |
| Cookie-consent log (`cookie_consent_log`) | `consent_retention_days` | 365 days |
| Analytics visits (`visits`) | `analytics_retention_days` | 365 days |
| Audit log (`audit_log`) | `audit_retention_days` | 365 days |
| Login attempts (`login_attempts`) | `login_attempts_retention_days` | 30 days |

Set a value to `0` to keep that data indefinitely, which is not recommended.
Run `php tools/cron.php` (or configure the HTTP cron token) at least once a day.

## Backups

Full backups include the database, uploads, themes, plugins, `modoconfig.php`
and the small key files from `data/`. Treat every backup as sensitive: it may
contain personal data and secrets. Store backups outside the web root and use
the retention setting `backup_retention_days` (default 30 days).

## Deleting data

- Delete a user in **Users**; their content authorship is detached, not deleted.
- Empty the trash in **Content → Trash** to remove documents and revisions.
- Use **Backups → Delete** to remove old archives.
- Clearing all visits is available on the analytics dashboard.
