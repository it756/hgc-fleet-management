# Naviafri live fleet sync

This package adds a one-minute server-side Naviafri sync, exact vehicle identifier matching, a live tracking table with position-to-map details, and a review queue for unmatched or conflicting records. It never changes FleetDesk asset records. Exact, type-compatible matches may be attached to tracking objects; ambiguous, unmatched, type-conflicting, or already-linked devices remain unassigned until a reviewer decides.

## Deploy

Copy this folder to `/tmp/vps-naviafri-live-sync` on the VPS, then run:

```sh
sudo FLEET_APP_ROOT=/var/www/fleet-management php /tmp/vps-naviafri-live-sync/apply.php
```

The script backs up changed files, installs the review table for the configured MySQL or PostgreSQL driver, and adds a one-minute cron job running as `www-data`. The saved Naviafri settings are read from FleetDesk's encrypted secure storage; credentials are not copied into this package.

After deployment, open **Tracking & Yards**. Click a vehicle ID or coordinate in the Position column to open its map, telemetry details, and movement history. The page also lists recent GPS movement snapshots across the fleet. The view includes provider-reported driver, mileage, model, VIN, sensor and GPS fields when present. Review queued cases on the same page. A reviewer may link a tracker to a selected asset or ignore the case. Ignoring does not delete the source record.

## Safeguards

- Only an exact normalized registration/identifier match is eligible for automatic attachment.
- API vehicle type must agree with the FleetDesk asset type for automatic attachment.
- Conflicting or unmatched records are not attached automatically.
- User actions affect tracker mapping only; they do not create, edit, or archive assets.
- The worker stores current position snapshots and prunes snapshots older than 30 days.
- Review API and sync-now action require a signed-in user with `tracking.settings` permission.

Check sync status in **Tracking & Yards**. Cron log: `/var/log/fleetdesk-naviafri-sync.log`.

The tracking page includes a 30-day movement log based on collected GPS snapshots. Vehicle IDs open a map and the retained movement detail list. Naviafri's trip, stops, mileage/fuel reports are separate API report calls and are not included in this deployment package.
