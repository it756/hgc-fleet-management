# Sidebar search persistence

This package keeps the sidebar search query in the current browser tab while the user navigates between FleetDesk pages. The filter is restored after each page load, including the standalone certificate pages. The clear button and Escape key remove the saved query. No database changes are included.

Upload this folder to the VPS and run:

```sh
sudo FLEET_APP_ROOT=/var/www/fleet-management php /tmp/vps-sidebar-search-persistence/apply.php
```

The installer backs up each existing target file before replacing it.
