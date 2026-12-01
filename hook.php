<?php
/** Database query compatibility for GLPI 10 and 12. */
function plugin_intunesync_query(string $sql) {
    global $DB;
    if (method_exists($DB, 'doQuery')) {
        return $DB->doQuery($sql);
    }
    return $DB->query($sql);
}

function plugin_intunesync_install() {
    global $DB;
    $queries = [
      "CREATE TABLE IF NOT EXISTS `glpi_plugin_intunesync_links` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `itemtype` VARCHAR(20) NOT NULL, `items_id` INT UNSIGNED NOT NULL, `intune_id` VARCHAR(100) NOT NULL, `last_upn` VARCHAR(255) DEFAULT NULL, `decision_upn` VARCHAR(255) DEFAULT NULL, `decision_user_id` INT UNSIGNED DEFAULT NULL, `conflict` TINYINT NOT NULL DEFAULT 0, `last_sync` DATETIME DEFAULT NULL, PRIMARY KEY (`id`), UNIQUE KEY `intune_id` (`intune_id`), UNIQUE KEY `asset` (`itemtype`,`items_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS `glpi_plugin_intunesync_events` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `links_id` INT UNSIGNED NOT NULL, `event` VARCHAR(60) NOT NULL, `details` TEXT, `users_id` INT UNSIGNED DEFAULT NULL, `created_at` DATETIME NOT NULL, PRIMARY KEY (`id`), KEY `links_id` (`links_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS `glpi_plugin_intunesync_settings` (`id` INT NOT NULL PRIMARY KEY, `tenant_id` VARCHAR(80) NOT NULL DEFAULT '', `client_id` VARCHAR(80) NOT NULL DEFAULT '', `client_secret` TEXT, `enabled` TINYINT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ];
    foreach ($queries as $sql) { if (!plugin_intunesync_query($sql)) { return false; } }
    // Upgrade existing v0.2.0 installations without dropping links or audit history.
    $check = plugin_intunesync_query("SHOW COLUMNS FROM glpi_plugin_intunesync_links LIKE 'prefix_owned'");
    if (!$check) { return false; }
    if (!$DB->numrows($check) && !plugin_intunesync_query("ALTER TABLE glpi_plugin_intunesync_links ADD COLUMN prefix_owned TINYINT NOT NULL DEFAULT 0")) { return false; }
    if (!plugin_intunesync_query("INSERT IGNORE INTO glpi_plugin_intunesync_settings (id) VALUES (1)")) { return false; }
    if (class_exists('CronTask')) {
        CronTask::register('PluginIntunesyncCron', 'Sync', 21600, ['mode'=>CronTask::MODE_EXTERNAL]);
    }
    return true;
}
function plugin_intunesync_uninstall() {
    // Deliberately preserve inventory links, decisions and audit history on uninstall.
    return true;
}
