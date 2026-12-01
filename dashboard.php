<?php
include('../../../inc/includes.php');
Session::checkRight('computer', READ);
global $DB;
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
Html::header('Intune Sync dashboard', $_SERVER['PHP_SELF'], 'tools');
echo '<div class="container-fluid p-4"><h2>Intune Sync dashboard</h2><p><a href="config.php">Configuration / Import Preview / Sync All</a></p>';
$filter = (string)($_GET['status'] ?? 'all');
if (!in_array($filter, ['all','conflict','synced','ambiguous','missing'], true)) { $filter='all'; }
$search = trim((string)($_GET['q'] ?? ''));
$rows = [];
foreach ($DB->request(['FROM'=>'glpi_plugin_intunesync_links','ORDER'=>['conflict DESC','last_sync DESC'],'LIMIT'=>500]) as $row) { $rows[] = $row; }
echo '<div class="alert alert-info">Showing up to 500 most recent linked assets. Selection is limited to displayed rows.</div>';
echo '<form method="get" class="d-flex gap-2 mb-3"><select name="status" class="form-select" style="max-width:200px">';
foreach (['all'=>'All','conflict'=>'Conflicts','synced'=>'Synced','ambiguous'=>'Ambiguous UPN','missing'=>'Missing UPN match'] as $key=>$label) {
    echo '<option value="'.$e($key).'"'.($filter===$key?' selected':'').'>'.$e($label).'</option>';
}
echo '</select><input name="q" class="form-control" placeholder="Device / UPN / user" value="'.$e($search).'" style="max-width:320px"><button class="btn btn-secondary">Filter</button></form>';
echo '<form method="post" action="bulk.php" id="intune-bulk"><div class="d-flex flex-wrap gap-2 mb-3">';
echo '<select class="form-select" name="bulk_action" style="max-width:240px" required><option value="">Choose bulk action</option><option value="resync">Resync selected</option><option value="glpi">Keep GLPI users</option><option value="intune">Assign Intune users</option></select>';
echo '<button type="submit" class="btn btn-primary">Review selected</button><button type="button" class="btn btn-secondary" id="select-visible">Select visible</button><button type="button" class="btn btn-outline-secondary" id="clear-selected">Clear selection</button><span id="selected-count" class="align-self-center">0 selected (max 100)</span></div>';
echo '<input type="hidden" name="_glpi_csrf_token" value="'.$e(Session::getNewCSRFToken()).'">';
echo '<table class="table table-striped"><thead><tr><th><input type="checkbox" id="select-all" aria-label="Select displayed devices"></th><th>Asset</th><th>Type</th><th>Location</th><th>Intune UPN</th><th>GLPI user</th><th>Status</th><th>Last sync</th></tr></thead><tbody>';
foreach ($rows as $row) {
    $type = (string)$row['itemtype']; if (!in_array($type,['Computer','Phone'],true)) { continue; }
    $asset = new $type(); if (!$asset->getFromDB((int)$row['items_id']) || !$asset->can((int)$row['items_id'],READ)) { continue; }
    $uid = (int)($asset->fields['users_id'] ?? 0);
    $user = $uid ? new User() : null;
    $username = $user && $user->getFromDB($uid) ? $user->getName() : '—';
    $match = PluginIntunesyncSync::findUser((string)($row['last_upn'] ?? ''));
    $status = (int)$row['conflict'] ? 'Conflict' : 'Synced';
    if ((int)$row['conflict'] && $match['status'] === 'ambiguous') { $status = 'Ambiguous'; }
    elseif ((int)$row['conflict'] && $match['status'] === 'missing') { $status = 'Missing'; }
    if ($filter==='conflict' && !(int)$row['conflict']) { continue; }
    if ($filter==='synced' && (int)$row['conflict']) { continue; }
    if ($filter==='ambiguous' && $match['status']!=='ambiguous') { continue; }
    if ($filter==='missing' && $match['status']!=='missing') { continue; }
    if ($search!=='' && stripos((string)$asset->fields['name'].' '.$username.' '.(string)$row['last_upn'], $search)===false) { continue; }
    $location = '—'; $locationId = (int)($asset->fields['locations_id'] ?? 0);
    if ($locationId) { $loc = new Location(); if ($loc->getFromDB($locationId)) { $location = (string)$loc->getName(); } }
    $url = $type::getFormURLWithID((int)$row['items_id']);
    $review = 'resync.php';
    echo '<tr><td><input type="checkbox" class="bulk-check" name="links[]" value="'.(int)$row['id'].'" aria-label="Select '.$e($asset->fields['name']).'"'.(!$asset->can((int)$row['items_id'],UPDATE)?' disabled':'').'></td>';
    echo '<td><a href="'.$e($url).'">'.$e($asset->fields['name']).'</a></td><td>'.$e($type).'</td><td>'.$e($location).'</td><td>'.$e($row['last_upn']).'</td><td>'.$e($username).'</td><td>'.$e($status).'</td><td>'.$e($row['last_sync']).'</td></tr>';
}
echo '</tbody></table></form></div>';
echo '<script>(function(){const boxes=[...document.querySelectorAll(".bulk-check:not(:disabled)")],all=document.getElementById("select-all"),count=document.getElementById("selected-count");function refresh(){const n=boxes.filter(x=>x.checked).length;count.textContent=n+" selected (max 100)";all.checked=n>0&&n===boxes.length;}boxes.forEach(b=>b.addEventListener("change",()=>{if(boxes.filter(x=>x.checked).length>100){b.checked=false;alert("Maximum 100 devices per batch");}refresh();}));document.getElementById("select-visible").addEventListener("click",()=>{boxes.forEach((b,i)=>b.checked=i<100);refresh();});document.getElementById("clear-selected").addEventListener("click",()=>{boxes.forEach(b=>b.checked=false);refresh();});all.addEventListener("change",()=>{boxes.forEach((b,i)=>b.checked=all.checked&&i<100);refresh();});document.getElementById("intune-bulk").addEventListener("submit",e=>{if(!boxes.some(b=>b.checked)){e.preventDefault();alert("Select at least one device");}});})();</script>';
Html::footer();
