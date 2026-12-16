# Fleet operations pages and asset-link pagination

This package separates Drivers (including the create-driver modal), Locations & yards (including the create-location modal), Driver assignment history, and Location history from the Fleet operations page. It also adds pagination and page-size selectors to the active-link, pending-link-request, and unlinked-trailer tables on Asset links. No database changes are included.

Upload this folder to the VPS and run:

```sh
sudo FLEET_APP_ROOT=/var/www/fleet-management php /tmp/vps-fleet-operations-pages-update/apply.php
```

The installer backs up existing target files before replacing them.
