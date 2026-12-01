<?php
function plugin_init_intunesync() {
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['intunesync'] = true;

    if (Plugin::isPluginActive('intunesync')) {

        Plugin::registerClass('PluginIntunesyncTab', [
            'addtabon' => ['Computer', 'Phone']
        ]);

        Plugin::registerClass('PluginIntunesyncMenu');

        $PLUGIN_HOOKS['menu_toadd']['intunesync'] = [
            'tools' => 'PluginIntunesyncMenu'
        ];

        $PLUGIN_HOOKS['config_page']['intunesync'] =
            'front/config.php';
    }
}
function plugin_version_intunesync() {
    return ['name'=>'Intune Sync', 'version'=>'0.4.6', 'author'=>'Andrii Proshchenko', 'license'=>'GPLv3+', 'requirements'=>['glpi'=>['min'=>'10.0.0','max'=>'12.99.99'], 'php'=>['min'=>'8.1']]];
}
function plugin_intunesync_check_prerequisites() { return true; }
function plugin_intunesync_check_config() { return true; }
