# Naviafri Vehicle Location History update

This package adds a separate FleetDesk report for searching retained Naviafri GPS positions by vehicle, FleetDesk asset, or reported driver, with start/end date filters, readable movement details, map links, and pagination.

History uses the existing `tracking_snapshots` table. FleetDesk currently retains these snapshots for up to 30 days. The report requires the existing `page.tracking` access permission.

On the VPS, upload this folder to `/tmp/vps-naviafri-location-history-update`, then run:

```sh
sudo FLEET_APP_ROOT=/var/www/fleet-management php /tmp/vps-naviafri-location-history-update/apply.php
```

The installer creates a timestamped backup under `deployment/backups/` before updating the app.
