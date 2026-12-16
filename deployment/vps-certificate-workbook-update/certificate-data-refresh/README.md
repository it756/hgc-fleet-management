# Certificate workbook refresh

This one-time CLI importer replaces previous `SHEET_IMPORT` certificate data with the supplied `Certificate tracking (1).xlsx` values. It never writes to Google Sheets.

## Safety rules

- The importer defaults to **dry run**. It changes no database rows unless `--apply` is supplied.
- Before applying, it writes a JSON backup of existing imported mirror rows, linked imported certificates, and their history to the private `FLEET_SECURE_DIR/certificate-import-backups` directory (or the app's private `secure` directory).
- It deletes only old `origin='SHEET_IMPORT'` mirror rows. Their linked imported submissions are marked `SUPERSEDED` and detached from the old mirror so amendment, event, and replacement history remains intact. It preserves manual workflow certificate records and FleetDesk-authored mirror values.
- It matches exact normalized registrations and verifies the expected asset type. No fuzzy matching is done.
- Unmatched registrations, wrong-type sections, ambiguous matches, invalid expiry values, and conflicting dates are not used to create approved certificates. Private CSV review reports are written under `FLEET_SECURE_DIR/certificate-import-review`.
- Driver names are added to `drivers` only for exact registration and asset-type matches. No driver-to-asset assignments are created.
- Outbound certificate Sheet sync is disabled.

## Run on the local app first

From PowerShell:

```powershell
Set-Location C:\xampp\htdocs\fleet-management
C:\xampp\php\php.exe .\deployment\vps-certificate-data-refresh\apply.php
```

Review the preflight counts and private exception CSVs. To replace the local import data after review:

```powershell
C:\xampp\php\php.exe .\deployment\vps-certificate-data-refresh\apply.php --apply
```

## Prepare/apply on the VPS

The import JSON contains driver names, registrations, and certificate dates. Keep the deployment package out of the public web directory. Copy the whole folder to `/tmp`, then run it from the app root context:

```powershell
scp -r "C:\xampp\htdocs\fleet-management\deployment\vps-certificate-data-refresh" sever@YOUR_SERVER:/tmp/
ssh -t sever@YOUR_SERVER "sudo FLEET_APP_ROOT=/var/www/fleet-management php /tmp/vps-certificate-data-refresh/apply.php"
```

The first command on the VPS is a dry run. After reviewing its counts/review reports, run:

```powershell
ssh -t sever@YOUR_SERVER "sudo FLEET_APP_ROOT=/var/www/fleet-management php /tmp/vps-certificate-data-refresh/apply.php --apply"
```

The script uses the database configuration available to the app (`DB_DRIVER`, `DB_*`). It supports both MySQL and PostgreSQL schemas. Do not commit `data/certificate-import.json` to GitHub; `.gitignore` excludes it.

## Workbook handling

The package payload was extracted from the named workbook. The workbook itself is not modified. The payload includes source section and row numbers so each imported certificate remains traceable to its original worksheet cell.

## Local database audit

The local app database preflight produced: 325 populated register sections, 239 exact registration-and-type matches, 1,478 nonblank certificate cells retained in the import mirror, 1,002 unique unambiguous expiry records imported as approved, and 126 new driver names. The workbook had 9 asset/certificate groups with conflicting expiry dates and 86 registration rows that were unmatched or in the wrong asset-type section; these were not automatically approved or linked. The target VPS may have different assets, so review its own dry-run totals before applying.

The local private review files are stored in `secure/certificate-import-review`. Invalid text values are not guessed into dates; workbook cells are expiry observations only, not uploaded certificate documents.
