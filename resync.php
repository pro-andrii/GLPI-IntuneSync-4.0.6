<?php
include('../../../inc/includes.php');
Session::checkLoginUser();
// GLPI validates CSRF centrally for plugin POST routes before dispatch.
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$type = (string)($_POST['itemtype'] ?? '');
$id = (int)($_POST['items_id'] ?? 0);
if (!in_array($type, ['Computer', 'Phone'], true) || $id <= 0) { Html::displayErrorAndDie('Invalid asset'); }
$asset = new $type();
if (!$asset->getFromDB($id) || !$asset->can($id, UPDATE)) { Html::displayErrorAndDie('Access denied'); }
global $DB;
$link = $DB->request(['FROM'=>'glpi_plugin_intunesync_links','WHERE'=>['itemtype'=>$type,'items_id'=>$id]])->current();
if (!$link) { Html::displayErrorAndDie('Device not linked'); }
$action = (string)($_POST['action'] ?? 'review');
$error = ''; $notice = '';
try {
    if ($action === 'resync') {
        $graph = new PluginIntunesyncGraph(PluginIntunesyncSync::settings());
        $device = $graph->deviceWithUser($link['intune_id']);
        $result = PluginIntunesyncSync::sync($device, false);
        if (!in_array($result, ['ok','conflict'], true)) { throw new RuntimeException('Sync returned: '.$result); }
        PluginIntunesyncSync::log((int)$link['id'], 'Manual resync', 'Result: '.$result, (int)Session::getLoginUserID());
        $notice = 'Resync completed: '.$result;
    } elseif ($action === 'reset') {
        if (!$DB->update('glpi_plugin_intunesync_links', ['decision_upn'=>null,'decision_user_id'=>null], ['id'=>(int)$link['id']])) {
            throw new RuntimeException('Could not reset ownership decision');
        }
        PluginIntunesyncSync::log((int)$link['id'], 'Reset resolution', 'Manual override removed', (int)Session::getLoginUserID());
        $notice = 'Manual ownership override reset. Use Resync now to re-evaluate.';
    } elseif ($action === 'resolve') {
        $resolution = (string)($_POST['resolution'] ?? '');
        PluginIntunesyncSync::applyLocalResolution($link, $resolution, (int)Session::getLoginUserID());
        $notice = 'Conflict resolved: '.($resolution === 'glpi' ? 'kept GLPI user' : 'assigned Intune user');
    } elseif ($action !== 'review') {
        throw new RuntimeException('Invalid action');
    }
} catch (Throwable $ex) { $error = $ex->getMessage(); }
$link = $DB->request(['FROM'=>'glpi_plugin_intunesync_links','WHERE'=>['id'=>(int)$link['id']]])->current();
$asset->getFromDB($id);
$match = PluginIntunesyncSync::findUser((string)($link['last_upn'] ?? ''));
$glpiId = (int)($asset->fields['users_id'] ?? 0);
$glpiUser = $glpiId ? new User() : null;
$glpiName = ($glpiUser && $glpiUser->getFromDB($glpiId)) ? $glpiUser->getName() : 'Unassigned';
Html::header('Intune device review', $_SERVER['PHP_SELF'], 'tools');
echo '<div class="container p-4"><h2>Intune Sync — Device review</h2>';
if ($error !== '') { echo '<div class="alert alert-danger">'.$e($error).'</div>'; }
if ($notice !== '') { echo '<div class="alert alert-success">'.$e($notice).'</div>'; }
echo '<p><strong>Asset:</strong> '.$e($asset->fields['name']).' ('.$e($type).' #'.$id.')</p>';
echo '<p><strong>GLPI assigned user:</strong> '.$e($glpiName).' (ID '.$glpiId.')</p>';
echo '<p><strong>Intune UPN:</strong> '.$e($link['last_upn']).'</p>';
// Explain a stale assignment to a user who has been moved to the GLPI trash.
if ($glpiId > 0) {
    $assignedUser = $DB->request(['FROM'=>'glpi_users','WHERE'=>['id'=>$glpiId]])->current();
    if ($assignedUser && (int)($assignedUser['is_deleted'] ?? 0) === 1) {
        echo '<div class="alert alert-warning"><strong>Assigned GLPI user is in the trash (ID '.$glpiId.').</strong> Deleted users are excluded from Intune UPN matching. The asset still references this user; review the assignment and choose the correct active GLPI user before resolving the conflict.</div>';
    }
}

echo '<p><strong>UPN lookup:</strong> '.$e($match['status']);
if ($match['status'] === 'found') { echo ' (ID '.(int)$match['id'].'; matched by '.$e($match['matched_by']).')'; }
echo '</p>';
if ($match['status'] === 'ambiguous') {
    echo '<div class="alert alert-warning"><strong>Ambiguous user match:</strong> multiple GLPI users have a login or email matching this Intune UPN. Check duplicate email addresses or a login matching another user&#39;s email, then resync.</div>';
    echo '<table class="table table-sm"><thead><tr><th>GLPI ID</th><th>User</th><th>Matched by</th></tr></thead><tbody>';
    foreach (($match['matches'] ?? []) as $candidateId => $sources) {
        $candidate = new User();
        if (!$candidate->getFromDB((int)$candidateId) || !$candidate->can((int)$candidateId, READ)) { continue; }
        $by = implode(' + ', array_map('ucfirst', array_keys($sources)));
        echo '<tr><td>'.(int)$candidateId.'</td><td><a href="'.$e(User::getFormURLWithID((int)$candidateId)).'">'.$e($candidate->getName()).'</a></td><td>'.$e($by).'</td></tr>';
    }
    echo '</tbody></table>';
}
echo '<p><strong>Conflict:</strong> '.((int)$link['conflict'] ? 'Yes' : 'No').'</p>';
echo '<p><strong>Last sync:</strong> '.$e($link['last_sync']).'</p>';
echo '<form method="post" class="mb-3">';
echo '<input type="hidden" name="itemtype" value="'.$e($type).'"><input type="hidden" name="items_id" value="'.$id.'">';
echo '<input type="hidden" name="_glpi_csrf_token" value="'.$e(Session::getNewCSRFToken()).'">';
echo '<button class="btn btn-primary" name="action" value="resync" type="submit">Resync now</button></form>';
if ((int)$link['conflict']) {
    echo '<div class="alert alert-warning">Resolve only after verifying the correct assigned user. This decision affects future synchronization.</div>';
    echo '<form method="post"><input type="hidden" name="itemtype" value="'.$e($type).'"><input type="hidden" name="items_id" value="'.$id.'">';
    echo '<input type="hidden" name="_glpi_csrf_token" value="'.$e(Session::getNewCSRFToken()).'">';
    echo '<input type="hidden" name="action" value="resolve">';
    if ($glpiId > 0) { echo '<button class="btn btn-secondary me-2" name="resolution" value="glpi" type="submit" onclick="return confirm(\'Keep the current GLPI user for this Intune UPN?\')">Keep GLPI user</button>'; }
    if ($match['status'] === 'found') { echo '<button class="btn btn-warning" name="resolution" value="intune" type="submit" onclick="return confirm(\'Assign the matched Intune user to this asset?\')">Assign Intune user</button>'; }
    echo '</form>';
}
echo '<p class="mt-3"><a href="'.$e($type::getFormURLWithID($id)).'">Back to asset</a></p></div>';
Html::footer();
