<?php

class PluginIntunesyncMenu extends CommonGLPI
{
    public static function getMenuName()
    {
        return 'Intune Sync';
    }

    public static function getMenuContent()
    {
        if (!Session::haveRight('computer', READ)) {
            return false;
        }

        $url = '/plugins/intunesync/front/dashboard.php';

        return [
            'title' => 'Intune Sync',
            'page'  => $url,
            'icon'  => 'ti ti-cloud',
            'links' => [
                'search' => $url,
            ],
        ];
    }
}
