<?php
include('../../../inc/includes.php');
Session::checkRight('config', UPDATE);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { Html::displayErrorAndDie('POST required'); }
// GLPI validates CSRF centrally for plugin POST routes before dispatch.
$message = '';
try { $graph = new PluginIntunesyncGraph(PluginIntunesyncSync::settings()); foreach ($graph->devices() as $device) { break; } $message = 'Microsoft Graph connection successful.'; }
catch (Throwable $e) { $message = 'Connection failed: '.$e->getMessage(); }
Html::header('Test Graph connection', $_SERVER['PHP_SELF'], 'config', 'plugins');
echo '<div class="container p-4"><h2>'.htmlspecialchars($message,ENT_QUOTES,'UTF-8').'</h2><a href="config.php">Back</a></div>'; Html::footer();
