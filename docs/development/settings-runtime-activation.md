# Settings local activation review

The effective Herd checkout for `http://pixera.test` is the Pixera workspace on `richa`, originally at `7677785`. Laravel reported uncached configuration and routes. The Vite dev asset endpoint responded on loopback port 5173, and a production manifest was rebuilt.

Read-only PostgreSQL verification confirmed `127.0.0.1:5432`, database `pixera`, schema `public`, with `transaction_read_only=on`. The migration ledger already contains `2026_12_04_104442_create_standalone_settings_tables` and `2026_12_05_172949_add_attendance_preferences_to_agency_settings`. This target differs from the historical `storix` record. The investigation counted one agency phone containing an at-sign and printed no values. The application maps Contact phone directly to the agency's stored phone. The prior Settings and agency registration validators accepted arbitrary short strings.

## Approval sequence

1. Confirm Herd and the Laravel connection still resolve to this checkout and database. Verify the four Settings tables, the three attendance preference columns and the Settings ledger entries. Recheck migration status against the effective connection, especially if deploying the source to another environment.
2. Quiesce writes for a consistent recovery point. Use the owner-approved PostgreSQL backup role and private authentication configuration. Back up the database and private storage together. Verify the dump checksum and its table of contents, rehearse restoration into a separate empty scratch database, and capture private baseline counts and stable-ID fingerprints for users, agencies, memberships, roles, invitations, and assignment pivots.

   ```sh
   umask 077
   pg_dump --host=127.0.0.1 --port=5432 --username="$PIXERA_BACKUP_ROLE" \
     --dbname=pixera --format=custom --file="$backup_dir/pixera-before-settings.dump"
   pg_restore --list "$backup_dir/pixera-before-settings.dump" > "$backup_dir/pixera-before-settings.toc"
   shasum -a 256 "$backup_dir/pixera-before-settings.dump" > "$backup_dir/pixera-before-settings.dump.sha256"
   ```

3. No new Settings migration is required for this verified ledger. If either prerequisite is absent in another target, separately review the exact incremental file and its dependencies before applying it. Do not apply a broad pending migration batch as part of Settings activation.
4. After separate authorization set `PIXERA_SETTINGS_CONFIGURATION_ENABLED=true` for this target. Identity runtime and administration are already enabled. Workforce is currently off. The Studio working-hours and office-label controls share the existing Workforce gate and require separate Workforce approval. Keep unavailable integrations and PostgreSQL test approval gated. Verify route registration, do an authenticated acceptance pass with appropriate scoped permissions and compare existing record counts and identifiers against the baseline.
5. If activation fails, disable the Settings flag and refresh the runtime's effective configuration and routes. Preserve data and private files for diagnosis. The Settings migrations refuse automatic destructive rollback. Prefer an approved forward fix. Rehearse any restore against an isolated target and separately approve live cutover with a plan to preserve intervening writes.

No backup, live migration, flag change or data correction occurred in this task.
