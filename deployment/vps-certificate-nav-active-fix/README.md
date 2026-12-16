# Certificate menu active-state fix

This package makes the active sidebar item match the selected certificate view: Asset Certificate, Certificates, Certificate approvals, or Certificate settings. It does not change the database.

Upload this folder to the VPS and run:

```sh
sudo FLEET_APP_ROOT=/var/www/fleet-management php /tmp/vps-certificate-nav-active-fix/apply.php
```

The installer backs up each existing file first.
