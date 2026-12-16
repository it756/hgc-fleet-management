# Checklist page and content-aware sidebar search update

The sidebar search now indexes menu titles and the main page headings, section names, and common task labels across the FleetDesk pages. For example, “assignment” finds Fleet operations and can show the matching heading “Current driver assignments.” Search is local in the browser, so it is immediate and does not make a request for every keystroke or require a background worker.

Upload this folder to the server, then run:

```sh
sudo FLEET_APP_ROOT=/var/www/fleet-management php /tmp/vps-checklist-menu-enhancement/apply.php
```

The installer backs up each existing target before replacing it. No database changes are included.
