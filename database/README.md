# Database scripts

- `migrations/` contains manual schema or catalog update scripts.
- `legacy/movies_seed.sql` is retained for reference and should be reviewed before running.
- Runtime schema setup remains in `config/database.php`; do not run a manual script against production without a backup and a schema review.
