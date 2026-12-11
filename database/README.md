# Database scripts

For hosting setup and live-site verification, see the
[InfinityFree production deployment checklist](../DEPLOYMENT_INFINITYFREE.md).

- `migrations/` contains manual schema or catalog update scripts.
- `legacy/movies_seed.sql` is retained for reference and should be reviewed before running.
- Runtime schema setup remains in `config/database.php`; do not run a manual script against production without a backup and a schema review.

## InfinityFree connection settings

The application uses one MySQLi connection from `db.php` / `config/database.php`.
Set `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` in the hosting environment when
available. Otherwise, copy `config/database.local.example.php` to
`config/database.local.php`, fill in the exact values shown in the InfinityFree
Control Panel, and upload that private file separately. It is excluded from Git
and denied over HTTP by `config/.htaccess`. Do not commit or share the populated
file. Keep the local XAMPP defaults for local requests only.

Use the MySQL hostname, database name, and username exactly as displayed in the
hosting panel (including any account prefixes); do not substitute `localhost`
unless the panel explicitly lists it. The default port is `3306`. The hosting
account must have MySQLi enabled and permission to use the selected database.

Password-reset email uses `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION`,
`SMTP_USERNAME`, `SMTP_PASSWORD`, `SMTP_FROM_EMAIL`, and `SMTP_FROM_NAME`.
These can also be set as `smtp_host`, `smtp_port`, `smtp_encryption`,
`smtp_username`, `smtp_password`, `smtp_from_email`, and `smtp_from_name` in
the same ignored local config. The hosting provider and SMTP service must allow
outbound connections on the configured port. The phone-verification page has
no SMS delivery integration configured; an SMS provider is required for phone
OTP delivery.
