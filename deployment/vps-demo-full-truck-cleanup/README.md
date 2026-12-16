# VPS follow-up: pagination fix and demo-link preview

The previous app-file copy completed and passed PHP syntax checks. Its demo-link preview failed only because the helper tried to load `includes/bootstrap.php` relative to `/tmp`. The corrected `cleanup.php` now looks for `/var/www/fleet-management/includes/bootstrap.php` (or `FLEETDESK_APP_ROOT`) and still does nothing unless run with the explicit `--apply` guard.

## Upload from Windows PowerShell

```powershell
scp "C:\xampp\htdocs\fleet-management\deployment\vps-demo-full-truck-cleanup\cleanup.php" sever@100.72.190.41:/tmp/vps-demo-full-truck-cleanup/cleanup.php
scp "C:\xampp\htdocs\fleet-management\deployment\vps-demo-full-truck-cleanup\app-update\index.php" sever@100.72.190.41:/tmp/fleetdesk-index.php
scp "C:\xampp\htdocs\fleet-management\deployment\vps-demo-full-truck-cleanup\app-update\assets\js\report-export.js" sever@100.72.190.41:/tmp/fleetdesk-report-export.js
```

Then connect:

```powershell
ssh sever@100.72.190.41
```

## Deploy the pagination fix

The live app files were already copied from the earlier package. This follow-up only updates the report script and its cache version. Review first; the index diff should only show `report-export.js?v=9` changing to `v=10`:

```bash
sudo diff -u /var/www/fleet-management/index.php /tmp/fleetdesk-index.php
sudo diff -u /var/www/fleet-management/assets/js/report-export.js /tmp/fleetdesk-report-export.js
```

If the index diff contains anything beyond the expected cache version update, do not replace the whole file. Merge just that script-version change. If the report-export diff contains unexpected changes, stop and compare before copying.

After reviewing, back up and install:

```bash
BACKUP="/var/www/fleet-management/deployment/backups/report-pagination-$(date +%Y%m%d-%H%M%S)"
sudo mkdir -p "$BACKUP"
sudo cp -p /var/www/fleet-management/index.php /var/www/fleet-management/assets/js/report-export.js "$BACKUP/"
sudo cp /tmp/fleetdesk-index.php /var/www/fleet-management/index.php
sudo cp /tmp/fleetdesk-report-export.js /var/www/fleet-management/assets/js/report-export.js
sudo php -l /var/www/fleet-management/index.php
```

The pagination update stops the shared report observer from reacting to its own toolbar/pager changes. This prevents report controls being repeatedly rebuilt. Reload the browser after deployment.

## Retry demo-link preview (read-only)

```bash
sudo php /tmp/vps-demo-full-truck-cleanup/cleanup.php --list
```

It should now list active Horse + Trailer links without changing data. Identify the demo using the Horse, Trailer, driver, notes, and attachment ID. Only after confirming the exact demo row, unlink it with:

```bash
sudo php /tmp/vps-demo-full-truck-cleanup/cleanup.php --apply --attachment-id=ID --confirm=REMOVE-DEMO-LINK
```

The guarded action closes only that link, preserves both asset records/history, logs an audit event, and refuses if an approved or in-progress trip uses the pair. No cleanup action has run so far.
