# Sidebar menu search

Adds a searchable sidebar menu with live matching, automatic expansion of matching menu groups, a no-results message, Ctrl+K focus shortcut, and Escape to clear. The search only filters menu links already available to the signed-in user; it does not change permissions.

## Upload from Windows PowerShell

```powershell
scp -r "C:\xampp\htdocs\fleet-management\deployment\vps-sidebar-menu-search" sever@100.72.190.41:/tmp/
ssh sever@100.72.190.41
```

## Install on the VPS

At the VPS shell prompt:

```bash
sudo php /tmp/vps-sidebar-menu-search/apply.php
```

The installer checks the expected sidebar markup before editing, creates a timestamped backup of `index.php` and any existing search assets, copies the CSS/JS, and adds their links. It is safe to run again; it will not duplicate the markup or asset links.

After it reports success, refresh FleetDesk. If the browser still shows the old sidebar, use Ctrl+F5.
