<?php
include('../../../inc/includes.php');
Session::checkLoginUser();
Session::checkRight('computer', READ);
// GLPI validates CSRF centrally for plugin POST routes before dispatch.
global $DB;
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$action = (string)($_POST['bulk_action'] ?? '');
$allowed = ['resync', 'glpi', 'intune'];
if (!in_array($action, $allowed, true)) { Html::displayErrorAndDie('Invalid action'); }
$ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['links'] ?? [])), static fn($id) => $id > 0)));
if (!$ids || count($ids) > 100) { Html::displayErrorAndDie('Select between 1 and 100 devices'); }
$phase = (string)($_POST['phase'] ?? 'preview');
$records = [];
foreach ($ids as $id) {
    $link = $DB->request(['FROM'=>'glpi_plugin_intunesync_links','WHERE'=>['id'=>$id]])->current();
    if (!$link || !in_array($link['itemtype'], ['Computer','Phone'], true)) { continue; }
    $type = $link['itemtype']; $asset = new $type();
    if (!$asset->getFromDB((int)$link['items_id']) || !$asset->can((int)$link['items_id'], UPDATE)) { continue; }
    $match = PluginIntunesyncSync::findUser((string)($link['last_upn'] ?? ''));
    $current = (int)($asset->fields['users_id'] ?? 0);
    $eligible = $action === 'resync' || ((int)$link['conflict'] === 1 && ($action === 'glpi'
        ? $current > 0 && trim((string)$link['last_upn']) !== ''
        : $match['status'] === 'found'));
    $reason = $eligible ? 'Ready' : ($action === 'intune' ? 'No unique UPN match or no active conflict' : 'No active conflict or assigned GLPI user');
    $records[] = compact('link', 'asset', 'match', 'current', 'eligible', 'reason');
}
$signature = hash('sha256', json_encode(array_map(static function ($r) {
    $l = $r['link']; return [$l['id'], $l['conflict'], $l['last_upn'], $l['decision_user_id'], $l['last_sync'], $r['current'], $r['match']['status'], $r['match']['id']];
}, $records)));
Html::header('Intune Sync bulk actions', $_SERVER['PHP_SELF'], 'tools');
echo '<div class="container p-4"><h2>Intune Sync — Bulk '. $e($action) .'</h2>';
if ($phase !== 'execute') {
    echo '<div class="alert alert-warning">Review the exact assets below before confirming. Only eligible rows will be changed. Up to 100 devices per batch.</div>';
    echo '<table class="table table-striped"><thead><tr><th>Device</th><th>GLPI user ID</th><th>Intune UPN</th><th>UPN lookup</th><th>Action</th></tr></thead><tbody>';
    foreach ($records as $r) {
        $l=$r['link']; echo '<tr><td>'.$e($r['asset']->fields['name']).' ('.$e($l['itemtype']).' #'.(int)$l['items_id'].')</td><td>'.(int)$r['current'].'</td><td>'.$e($l['last_upn']).'</td><td>'.$e($r['match']['status']).'</td><td>'.$e($r['reason']).'</td></tr>';
    }
    echo '</tbody></table><form method="post">';
    foreach ($ids as $id) { echo '<input type="hidden" name="links[]" value="'.$id.'">'; }
    echo '<input type="hidden" name="bulk_action" value="'.$e($action).'"><input type="hidden" name="phase" value="execute">';
    echo '<input type="hidden" name="signature" value="'.$e($signature).'">';
    echo '<input type="hidden" name="_glpi_csrf_token" value="'.$e(Session::getNewCSRFToken()).'">';
    echo '<button type="submit" class="btn btn-danger"'.(count(array_filter($records,static fn($r)=>$r['eligible'])) ? '' : ' disabled').'>Confirm bulk action</button> <a href="dashboard.php" class="btn btn-secondary">Cancel</a></form>';
} else {
    if (!hash_equals($signature, (string)($_POST['signature'] ?? ''))) { Html::displayErrorAndDie('Device data changed since preview. Please review again.'); }
    $graph = null; $results = [];
    foreach ($records as $r) {
        $l=$r['link']; $status = 'Skipped: '.$r['reason'];
        if ($r['eligible']) {
            try {
                if ($action === 'resync') {
                    if ($graph === null) { $graph = new PluginIntunesyncGraph(PluginIntunesyncSync::settings()); }
                    $status = PluginIntunesyncSync::sync($graph->deviceWithUser((string)$l['intune_id']), false);
                    PluginIntunesyncSync::log((int)$l['id'], 'Bulk resync', 'Result: '.$status, (int)Session::getLoginUserID());
                } else {
                    $status = PluginIntunesyncSync::applyLocalResolution($l, $action, (int)Session::getLoginUserID());
                }
            } catch (Throwable $ex) {
                $status = 'Error: '.$ex->getMessage();
                error_log('Intune Sync bulk action: '.$ex->getMessage());
            }
        }
        $results[] = ['name'=>$r['asset']->fields['name'], 'status'=>$status];
    }
    echo '<div class="alert alert-info">Bulk operation completed. Review individual results below.</div><table class="table table-striped"><thead><tr><th>Device</th><th>Result</th></tr></thead><tbody>';
    foreach ($results as $r) { echo '<tr><td>'.$e($r['name']).'</td><td>'.$e($r['status']).'</td></tr>'; }
    echo '</tbody></table><a href="dashboard.php" class="btn btn-primary">Back to dashboard</a>';
}
echo '</div>';
Html::footer();
