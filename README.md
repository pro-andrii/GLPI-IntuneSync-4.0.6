# Intune Sync for GLPI — v0.4.6

Synchronize corporate Microsoft Intune devices with GLPI Computers and Phones, match assigned users, and review ownership conflicts.

**Author:** Andrii Proshchenko  
**Version:** 0.4.6  
**License:** GPL-3.0-or-later

This README describes the original v0.4.6 code. Its metadata declares GLPI 10.0.0–12.x and PHP 8.1+ compatibility. Compatibility changes are included, but the original package does not establish full live GLPI 10/12 and Microsoft Graph integration validation.

## Features

### Corporate device import

- Import corporate-owned devices where Intune reports `managedDeviceOwnerType=company`.
- Map Windows devices to GLPI **Computers**.
- Map Android, iOS and iPadOS devices to GLPI **Phones**.
- Skip personal devices, missing/unknown ownership and unsupported operating systems.
- Require an assigned-user UPN before importing or synchronizing a device.
- When the primary UPN is empty, synchronization can use the Intune assigned-users relationship if it returns exactly one user.
- Create new assets in root Entity `0`, without a Location.

### Asset matching and preservation

- Match by a previously saved Intune managed-device ID first.
- Otherwise, match by a unique valid serial number among nondeleted GLPI assets of the corresponding type.
- Do not match assets by name.
- Skip ambiguous serial matches and refuse to link an asset already linked to another Intune record.
- Ignore empty and common placeholder serial values.
- Preserve existing Entity, Location, nonempty name and serial.
- Populate the name and serial when creating an asset; fill an empty name on an existing linked asset.

### Assigned-user matching

- Normalize the Intune UPN by trimming spaces and converting it to lowercase.
- Search GLPI user logins and email addresses.
- Assign a user automatically only when the match is unique and the asset is currently unassigned.
- Preserve a different existing assigned user and flag the conflict for administrator review.
- Exclude users in the GLPI trash from matching.
- Explain ambiguous matches on the device review page.
- Show a warning if the asset is still assigned to a deleted GLPI user.
- Inactive but nondeleted GLPI users remain eligible for matching.

### Ownership conflict review

- Display the GLPI user, stored Intune UPN, matching result and synchronization status.
- **Resync now:** fetch current Intune device data and re-evaluate the link.
- **Keep GLPI user:** retain the current user and remember the decision for that Intune UPN/current GLPI user combination.
- **Assign Intune user:** assign the uniquely matched GLPI user.
- Apply Keep/Assign decisions locally using the stored UPN, without requiring a Graph request.
- Support resetting a stored ownership override through the reset action.
- Add a `[conflict] ` prefix for unresolved conflicts.
- Track ownership of the prefix and remove it only when the plugin recorded that it added it.
- Record conflict transitions, manual resyncs, resolutions, resets and successful bulk actions in the plugin events table.

### Dashboard, preview and bulk actions

- Dashboard with asset link, type, Location, Intune UPN, GLPI user, status and last-sync timestamp.
- Filters for conflicts, synchronized records, ambiguous UPN matches and missing user matches.
- Search by asset name, UPN or assigned-user display name.
- Dashboard loads up to 500 linked records, ordered by conflict and last synchronization; filtering applies within that loaded set.
- Read-only Import Preview scans Graph inventory, shows summary counts and displays the first 500 records.
- Preview distinguishes new, linked, existing-match, ambiguous-serial and skipped records.
- Select up to 100 displayed assets for bulk Resync, Keep GLPI users or Assign Intune users.
- Review and confirm bulk actions before execution.
- Recheck eligibility and stored state; refuse a bulk confirmation if the reviewed state changed.
- Display per-device results.

Import Preview uses the device's primary UPN directly; it does not perform the assigned-user fallback used by synchronization.

### Microsoft Graph and credentials

- Microsoft Graph application authentication using Tenant ID, Client ID and Client Secret.
- Read managed devices through the Microsoft Graph v1.0 API.
- Paginate device inventory.
- Retry timeouts and HTTP 429/500/502/503/504 responses, with up to three attempts.
- Respect numeric Retry-After values up to 30 seconds.
- Skip a forbidden optional assigned-user fallback with a logged warning.
- Encrypt the saved client secret with PHP sodium.
- Store the encryption key at `GLPI_CONFIG_DIR/intunesync.key`.
- Keep the existing secret when the settings form is saved with a blank secret field.
- Do not modify Intune devices.

### Automatic synchronization

- Register GLPI automatic action `PluginIntunesyncCron / Sync`.
- Use CLI/external execution with a six-hour interval: `21600` seconds.
- Keep automatic synchronization disabled by default.
- Allow manual synchronization while the automatic-sync setting is disabled.
- Do not start synchronization during installation.

## Requirements

| Component | Requirement |
| --- | --- |
| GLPI | Declared target: GLPI 10.0.0–12.x; validate your exact release |
| PHP | Plugin syntax requires PHP 8.1+; GLPI 12 itself requires PHP 8.3+ |
| PHP extensions | curl and sodium, plus GLPI's normal dependencies |
| Database | GLPI-supported MySQL/MariaDB |
| Intune access | Microsoft Entra application and administrator consent |
| Graph permission | `DeviceManagementManagedDevices.Read.All` — Application |
| Network | Outbound HTTPS to Microsoft authentication and Graph endpoints |
| Key storage | GLPI configuration directory writable by the PHP execution user when creating the encryption key |

The plugin's prerequisite hook does not check all these dependencies. Verify them before configuring credentials.

## Access control

Version 0.4.6 uses existing GLPI permissions rather than a dedicated plugin profile-rights matrix.

| Operation | Permission checked |
| --- | --- |
| Configuration, connection test, Import Preview, Sync All | GLPI configuration Update |
| Dashboard and bulk entry | GLPI Computer Read |
| Display an asset in the dashboard/tab | Read access to that asset |
| Manual device resync and ownership resolution | Update access to that asset |
| Bulk execution | Update access checked for each asset |

This version does not provide separate Read / Update / Manage Settings / Run Synchronization plugin permissions. Validate native asset/Entity access and automatic-action behavior in your deployment.

## Microsoft Entra configuration

1. Register an application in Microsoft Entra ID.
2. Record the **Directory (tenant) ID** and **Application (client) ID**.
3. Add Microsoft Graph **Application** permission:
   `DeviceManagementManagedDevices.Read.All`.
4. Grant administrator consent.
5. Create a client secret and copy its **value**.
6. In GLPI, open **Setup → Plugins → Intune Sync → Configure**.
7. Enter Tenant ID, Client ID and Client Secret, then save.
8. Run **Test Connection**, then **Import Preview**.
9. Review the results before running **Sync All Now**.

The implementation uses Microsoft's public-cloud endpoints and client-secret authentication.

## Installation

The plugin directory must be named **intunesync**.

The commands below assume:

- GLPI root: `/var/www/glpi`.
- Web-server user: `www-data`.
- The original v0.4.6 archive has been downloaded as `intunesync-0.4.6_Stable.zip`.

### Important

Use the original v0.4.6 package is final Freemium version. But not the FINAL final version as plugin is in continuous develop. You can become a sponsor to get the access to private repos, where I shareother plugins :)

For a private repository, recipients must be invited collaborators and accept the invitation before downloading through their signed-in GitHub account. This document does not assume a v0.4.6 GitHub Release or download URL exists.

Upload the archive from your computer:

```bash
scp intunesync-0.4.6_Stable.zip login@server:/tmp/
```

If GitHub downloads the archive with a different filename, rename it or adjust the following commands.

### Fresh installation

First back up your GLPI database. Run these commands on the GLPI server:

```bash
(
set -e

cd /var/www/glpi

if [ -e plugins/intunesync ]; then
  echo "Intune Sync already exists. Follow the upgrade procedure."
  exit 1
fi

sudo unzip /tmp/intunesync-0.4.6_Stable.zip -d /var/www/glpi/plugins/
sudo chown -R www-data:www-data plugins/intunesync

sudo -u www-data php bin/console plugin:install intunesync
sudo -u www-data php bin/console plugin:activate intunesync
sudo -u www-data php bin/console cache:clear
)
```

Alternatively, extract the `intunesync/` folder into GLPI's `plugins/` directory and install/enable the plugin through **Setup → Plugins**.

Always run console commands from the GLPI root. Running `php bin/console` from your home directory causes `Could not open input file: bin/console`.

## Upgrade from an earlier version to v0.4.6

This procedure is for upgrading an older plugin to v0.4.6. Downgrading from v0.4.7/v0.4.8 is outside its scope.

Before upgrading:

1. Back up the GLPI database.
2. Back up `GLPI_CONFIG_DIR/intunesync.key` from your actual configuration directory.
3. Upload the v0.4.6 archive to `/tmp`.
4. Pause external plugin synchronization during file replacement.

Do not uninstall the plugin as an upgrade step.

```bash
(
set -e

cd /var/www/glpi
sudo -u www-data php bin/console plugin:deactivate intunesync

backup_stamp=$(date +%Y%m%d-%H%M%S)
sudo mkdir -p /var/backups
sudo mv plugins/intunesync "/var/backups/intunesync-$backup_stamp"

sudo unzip /tmp/intunesync-0.4.6_Stable.zip -d /var/www/glpi/plugins/
sudo chown -R www-data:www-data plugins/intunesync

sudo -u www-data php bin/console plugin:install intunesync --force
sudo -u www-data php bin/console plugin:activate intunesync
sudo -u www-data php bin/console cache:clear
)
```

The installation hook creates missing tables, adds `prefix_owned` if needed and registers the automatic action. Existing settings, links, ownership decisions and events are retained. The v0.4.6 CSRF patch itself introduces no database migration.

After upgrading, verify the displayed version, settings, connection test, device tab, user matching, manual resolution and automatic action.

## Configure automatic synchronization

1. Enable **Enable automatic synchronization (every 6 hours)** in plugin settings.
2. Open **Setup → Automatic actions**.
3. Find `PluginIntunesyncCron / Sync`.
4. Verify CLI/external mode and the six-hour interval.
5. Ensure the GLPI cron dispatcher runs regularly.

Edit the web-server user's crontab:

```bash
sudo crontab -u www-data -e
```

Add the following entry only if an equivalent GLPI dispatcher is not already configured:

```cron
* * * * * /usr/bin/php /var/www/glpi/front/cron.php >/dev/null 2>&1
```

The dispatcher runs every minute; GLPI determines when the six-hour action is due. Use the PHP binary required by your GLPI version.

## Everyday workflow

1. Open **Tools → Intune Sync** to review linked assets.
2. Filter for conflicts, ambiguous matches or missing matches.
3. Open an asset's **Intune Sync** tab.
4. Use **Resync now** to retrieve current Intune data.
5. For a conflict, review the GLPI user and Intune UPN.
6. Choose **Keep GLPI user** or **Assign Intune user** when appropriate.
7. For multiple assets, select up to 100 dashboard rows and review the bulk action before confirming.

Keep/Assign uses the stored UPN. Resync before deciding when you need current Intune ownership information.

## Data storage

The plugin uses these tables:

| Table | Contents |
| --- | --- |
| `glpi_plugin_intunesync_links` | Asset/Intune links, UPN, ownership decisions, conflict/prefix state and last-sync time |
| `glpi_plugin_intunesync_events` | Event name, details, actor ID and timestamp |
| `glpi_plugin_intunesync_settings` | Tenant/client IDs, encrypted client secret and automatic-sync setting |

Keep the database and `intunesync.key` together in your backup plan. Without the matching key, the stored client secret cannot be decrypted; restore the key or re-enter the secret.

## Troubleshooting

### Console command cannot find bin/console

```bash
cd /var/www/glpi
sudo -u www-data php bin/console plugin:list
```

### Check PHP and extensions

```bash
php -v
php -r 'foreach (["curl", "sodium"] as $e) { echo $e, ": ", extension_loaded($e) ? "loaded" : "missing", PHP_EOL; }'
```

Check the web-server PHP configuration as well if it differs from CLI PHP.

### Read GLPI errors

Reproduce the problem, then run:

```bash
sudo tail -n 100 /var/www/glpi/files/_log/php-errors.log
sudo tail -n 100 /var/www/glpi/files/_log/sql-errors.log
```

If your deployment uses a custom `GLPI_LOG_DIR`, read the corresponding files there.

For connection problems, verify credentials, secret expiry, application permission, administrator consent and outbound HTTPS access. For missing/ambiguous users, review GLPI logins and email records before resyncing.

### Deprecated DATETIME storage warning

The original v0.4.6 schema uses DATETIME columns. On GLPI versions providing the timestamp migration, back up the database and run:

```bash
cd /var/www/glpi
sudo -u www-data php bin/console migration:timestamps
```

This command applies across GLPI and can enable timezone support. The v0.4.6 installer itself does not migrate existing columns.

## v0.4.6 release changes

- Remove duplicate `Session::checkCSRF($_POST)` calls from plugin POST endpoints.
- Retain CSRF tokens in forms and the plugin's CSRF-compliant declaration.
- Rely on GLPI core's centralized CSRF validation.
- Address the reported GLPI 10.0.10 CSRF failures on configuration and connection-test pages.
- Preserve existing data and functionality.
- Introduce no schema migration specifically for this patch.

## Limitations

- No Manufacturer, Model, OS or OS Version synchronization.
- No inventory-field approve/reject queue.
- No dedicated plugin profile-rights matrix.
- No duplicate Intune enrollment detection or administrator source-selection workflow. Serial matching alone does not provide this protection.
- No automatic GLPI user creation.
- No automatic deletion or missing-device detection for records removed from Intune.
- No automatic serial updates after asset creation.
- No macOS/Linux asset mapping.
- New assets use root Entity `0`; automatic Entity/Location mapping is not implemented.
- Preview and Sync All execute within web requests and can time out for large tenants.
- Dashboard filtering is limited to the loaded 500 linked records.
- Local ownership resolution uses stored source information rather than live Graph verification.
- Events are stored, but this version does not provide the later inventory-approval/duplicate audit interfaces.
- No claim of full production integration validation is made for the original package.

## License

Intune Sync is licensed under the **GNU General Public License, version 3 or any later version**, matching the package's `GPLv3+` declaration.
