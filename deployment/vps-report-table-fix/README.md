# Report tables and Asset Links spacing update

This update fixes the shared report pager observer, keeps the rows-per-page menu as a native select so its options are not clipped by the card, and adds horizontal spacing around Asset Links summary cards.

## Upload from Windows PowerShell

```powershell
scp -r "C:\xampp\htdocs\fleet-management\deployment\vps-report-table-fix" sever@100.72.190.41:/tmp/
ssh sever@100.72.190.41
```

## Review the live file differences

```bash
sudo diff -u /var/www/fleet-management/assets/js/report-export.js /tmp/vps-report-table-fix/assets //js/report-export.js
sudo diff -uvar/www/fleet-management/assets/js/asset-links.js /tmp/vps-report-table-fix/assets/js/asset-links.js
```

If there are production-specific changes in either file, merge them before replacing. Back up the current JavaScript files and PHP entry file:

```bash
BACKUP="/var/www/fleet-management/deployment/backups/report-tables-$(date +%Y%m%d-%H%M%S)"
sudo mkdir -p "$BACKUP/assets/js"
sudo cp -p /var/www/fleet-management/assets/js/report-export.js /var/www/fleet-management/assets/js/asset-links.js "$BACKUP/assets/js/"
sudo cp -p /var/www/fleet-management/index.php "$BACKUP/"
```

Install the two JavaScript files and update only their cache versions in `index.php`:

```bash
sudo cp /tmp/vps-report-table-fix/assets/js/report-export.js /var/www/fleet-management/assets/js/report-export.js
sudo cp /tmp/vps-report-table-fix/assets/js/asset-links.js /var/www/fleet-management/assets/js/asset-links.js
sudo php -r '$p="/var/www/fleet-management/index.php"; $s=file_get_contents($p); $s=preg_replace("~assets/js/report-export[.]js[?]v=[0-9]+~", "assets/js/report-export.js?v=12", $s, 1, $a); $s=preg_replace("~assets/js/asset-links[.]js[?]v=[0-9]+~", "assets/js/asset-links.js?v=2", $s, 1, $b); if($a!==1||$b!==1){fwrite(STDERR,"Expected script tags were not found; index.php was not changed.\n"); exit(1);} if(file_put_contents($p,$s)===false) exit(1); echo "Script cache versions updated.\n";'
sudo php -l /var/www/fleet-management/index.php
```

The PHP command changes only the two script cache version strings, preserving other production-specific `index.php` content. Reload Asset Links after deployment. The cards will be inset, and the page-size selector will use the native browser dropdown so the card cannot clip its options. The shared report pager fix applies across report tables.
