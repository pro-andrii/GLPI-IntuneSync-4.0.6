<?php
include('../../../inc/includes.php');
Session::checkRight('config', UPDATE);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { Html::displayErrorAndDie('POST required'); }
// GLPI validates CSRF centrally for plugin POST routes before dispatch.
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$error = ''; $stats = [];
try { $stats = PluginIntunesyncSync::runAll(); }
catch (Throwable $ex) { $error = $ex->getMessage(); }
Html::header('Intune Sync All', $_SERVER['PHP_SELF'], 'config', 'plugins');
echo '<div class="container p-4"><h2>Intune Sync All</h2>';
if ($error) { echo '<div class="alert alert-danger">'.$e($error).'</div>'; }
else { echo '<div class="alert alert-success">'.$e(json_encode($stats)).'</div>'; }
echo '<a href="config.php">Back to settings</a></div>'; Html::footer();
