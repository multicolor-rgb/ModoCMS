# Backups and restore

## Creating a backup

In **Backups & Recovery** you can create:

- a **database snapshot** (SQLite file only), or
- a **full backup** containing `cms.sqlite`, `uploads/`, `themes/`, `plugins/`,
  `modoconfig.php`, `data/installed.lock` and the small key files from `data/`.

The full archive is built with `ZipArchive`; the database is snapshotted with
`VACUUM INTO`, so WAL changes are included. The archive is written to
`data/backups/`, which is blocked from HTTP access by the shipped `.htaccess`
and nginx rules.

Command line equivalents:

```bash
php tools/modo.php backup:create
php tools/modo.php backup:list
php tools/modo.php backup:prune
```

## Restoring

Restore is intentionally a CLI operation, because it replaces the live
database and application directories:

```bash
php tools/modo.php backup:restore modocms-full-backup-2026-12-12-120000.zip
```

Before replacing anything the command:

1. validates every archive path (no `..`, no absolute paths),
2. creates a fresh database snapshot of the current installation,
3. replaces `cms.sqlite` and the `uploads/`, `themes/` and `plugins/`
   directories, keeping the old copies until the swap succeeds,
4. copies `modoconfig.php`, `data/installed.lock` and the key files,
5. regenerates `sitemap.xml` and `robots.txt`.

Keep a copy of the current `modoconfig.php` outside the web root as well: the
restored configuration may point at a different domain or database.

## Retention

Backups older than `backup_retention_days` (default 30) are removed by the cron
job. Update backups kept by the updater are pruned to the five newest
directories. Treat every backup as sensitive: it contains personal data and
secrets.
