<?php
include('../../../inc/includes.php');
Session::checkRight('config', UPDATE);
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$error = ''; $rows = []; $counts = [];
try {
    $graph = new PluginIntunesyncGraph(PluginIntunesyncSync::settings());
    foreach ($graph->devices() as $device) {
        $info = PluginIntunesyncSync::preview($device);
        $status = $info['status']; $counts[$status] = ($counts[$status] ?? 0) + 1;
        if (count($rows) < 500) { $rows[] = ['name'=>$device['deviceName'] ?? '', 'serial'=>$device['serialNumber'] ?? '', 'upn'=>$device['userPrincipalName'] ?? '', 'type'=>$info['type'] ?? '', 'status'=>$status]; }
    }
} catch (Throwable $ex) { $error = $ex->getMessage(); }
Html::header('Intune Import Preview', $_SERVER['PHP_SELF'], 'config', 'plugins');
echo '<div class="container p-4"><h2>Intune Import Preview (read-only)</h2><p><a href="config.php">Back to settings</a></p>';
if ($error) { echo '<div class="alert alert-danger">'.$e($error).'</div>'; }
else {
    echo '<p>'.$e(json_encode($counts)).'</p><p>First 500 records shown. No GLPI assets have been changed.</p>';
    echo '<table class="table table-striped"><thead><tr><th>Device</th><th>Serial</th><th>UPN</th><th>Type</th><th>Action</th></tr></thead><tbody>';
    foreach ($rows as $row) { echo '<tr>'; foreach ($row as $v) { echo '<td>'.$e($v).'</td>'; } echo '</tr>'; }
    echo '</tbody></table>';
}
echo '</div>'; Html::footer();
