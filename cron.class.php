<?php
class PluginIntunesyncCron extends CommonDBTM {
    public static function cronInfo($name): array { return ['description'=>'Synchronize assigned Intune devices']; }
    public static function cronSync($task): int {
        try {
            $settings = PluginIntunesyncSync::settings(false);
            if (empty($settings['enabled'])) { $task->addVolume(0); return 1; }
            $stats = PluginIntunesyncSync::runAll();
            $task->log('Intune Sync: '.json_encode($stats));
            $task->addVolume(array_sum($stats));
            return 1;
        } catch (Throwable $e) { $task->log('Intune Sync failed: '.$e->getMessage()); return 0; }
    }
}
