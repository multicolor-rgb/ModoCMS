# Upgrading from 3.9.x to 4.0.x

## Before the update

1. **Back up the database and the application directory.** The updater creates
   its own database snapshot, but a full copy is the safest rollback.
2. **Make the application tree writable by the web server user.** The 3.9
   updater checks only some directories; the 4.0 package also writes
   `assets/` and `api/`:

   ```bash
   chmod -R u+w assets api core admin languages themes plugins data
   ```

3. If you customised files inside a bundled theme or plugin, copy them to a
   separate theme/plugin first. The updater replaces files shipped in the
   package, including the built-in themes and plugins.

## Running the update

Open **Settings → System → Updates** and install the newest release. The
updater downloads the ZIP, verifies its SHA-256 when GitHub provides it,
creates a file backup and a database snapshot, then copies the package.

The first request after the update runs the schema migration:

- `PRAGMA user_version` changes from `0` to `3`,
- new columns are added to `pages` and `page_revisions`,
- legacy local publication dates are converted to UTC.

If the update fails, do not retry blindly: restore the database snapshot and
the application directory from your own backup. In 3.9 the rollback report can
say `rolled_back: false` even when most files were restored.

## After the update

4.0.1 automatically renames the old installer and test directory on the first
web request:

- `install.php` → `install.php.disabled`,
- `tests/` → `tests.disabled`.

The shipped `.htaccess` and nginx rules also deny `/tests/` and `*.disabled`.
If the files are still active, remove or rename them manually. Keep
`install.php.disabled` only if you may need to reinstall; otherwise delete it.

## API tokens

Tokens stored as SHA-256 hashes work unchanged. Plaintext tokens created
before 3.0.9 are no longer accepted (this was a security fix); generate a new
token in **My Profile → REST API Access**.
