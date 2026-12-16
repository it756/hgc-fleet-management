# Certificate workbook refresh + exception review (VPS)

This combined package has two separate steps:

1. **Refresh imported certificate data** from the supplied workbook. This step replaces previous workbook imports and must be reviewed on the VPS before `--apply`.
2. **Install the exception review page and Review Queue controls** so a reviewer can correct expiry conflicts, link unmatched rows to exact existing assets, ask Fleet AI for analysis, or archive an exception with an “Are you sure?” confirmation. AI analysis opens in a modal with Play, Pause/Resume, and Stop speech controls. Actions display a busy state and block duplicate submissions.

The installed Ask Fleet AI endpoint is restricted to fleet-management topics. It can explain FleetDesk workflows and data as well as general fleet-management practices; unrelated questions are refused, and unrelated attachments are not to be analyzed.

The workbook is import-only. Nothing in this package writes to Google Sheets. Fleet AI offers recommendations only; it never approves or changes a record.

## Upload package

From PowerShell on the workstation:

```powershell
scp -r "C:\xampp\htdocs\fleet-management\deployment\vps-certificate-workbook-update" sever@100.72.190.41:/tmp/
```

## Step 1: dry-run certificate data against the VPS assets

```powershell
ssh -t sever@100.72.190.41 "sudo FLEET_APP_ROOT=/var/www/fleet-management php /tmp/vps-certificate-workbook-update/certificate-data-refresh/apply.php"
```

This does not change database data. It reports the VPS's own exact asset matches, invalid values, conflicting dates, and driver names. It saves detailed exception CSVs privately under the configured secure directory. Compare the counts with local results; VPS asset data can differ.

If the VPS dry-run mapping and counts are acceptable, perform the certificate import:

```powershell
ssh -t sever@100.72.190.41 "sudo FLEET_APP_ROOT=/var/www/fleet-management php /tmp/vps-certificate-workbook-update/certificate-data-refresh/apply.php --apply"
```

This makes a private pre-import backup first. It clears only prior `SHEET_IMPORT` source rows; old linked imported submissions are marked `SUPERSEDED` to preserve audit and amendment history. Manual certificate workflow rows and FleetDesk-authored values are kept. The app's certificate Sheet sync helper remains disabled.

## Step 2: install the exception review UI/API

```powershell
ssh -t sever@100.72.190.41 "sudo FLEET_APP_ROOT=/var/www/fleet-management php /tmp/vps-certificate-workbook-update/apply-review-update.php"
```

The deployment script backs up every overwritten app file to `/var/www/fleet-management/deployment/backups/` and installs the database table for reviewer decisions. It does not run the destructive certificate data refresh itself.

After deployment, sign in and open **Certificates → Certificate register → Open exception review**. The page requires `certificates.smart_fix` permission and uses the saved Fleet AI configuration for analysis. Corrected unmatched rows can only link to an exact existing asset of the selected type. If the asset is not in FleetDesk, archive the row or add the asset through the normal fleet workflow first, then return to review.

The Review Queue now has type and status filters. Ignored cases are marked `DISMISSED` and can be found again with the **Ignored** status filter, then restored to the open queue if needed. Role permissions `certificates.import_exceptions.ignore` and `reviews.dismiss` control who can archive certificate exceptions and ignore/restore Review Queue cases; users without those permissions can still review but do not see those action buttons.

## Decision behavior

- **Correct expiry** resolves a conflict to one reviewer-entered date, saves it to FleetDesk, creates the active certificate record, and preserves each workbook value in the import mirror.
- **Correct / link** uses an exact registration and selected Horse/Tanker/Flatbed type. Unambiguous valid dates are imported. Invalid dates can be corrected in the same form. Remaining date conflicts are kept in the review queue.
- **Ignore / archive** asks for confirmation, marks the values rejected for active import purposes, and removes that exception from pending review while retaining the source values and decision history.
- **Ask AI** can analyze one exception or the complete set of unresolved exceptions. Its advice cannot change database records.

## Private workbook payload

`certificate-data-refresh/data/certificate-import.json` contains registrations, driver names, and expiry observations. It is excluded by `.gitignore`; keep the VPS package in `/tmp` and remove it after the import if desired. The workbook itself is never edited.
