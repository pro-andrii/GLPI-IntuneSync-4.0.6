<?php
include('../../../inc/includes.php');
Session::checkRight('config', UPDATE);
global $DB;
$error = '';
$saved = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // GLPI validates CSRF centrally for plugin POST routes before dispatch.
    try {
        $tenant = trim((string)($_POST['tenant_id'] ?? ''));
        $client = trim((string)($_POST['client_id'] ?? ''));
        if ($tenant !== '' && !preg_match('/^[a-f0-9-]{36}$/i', $tenant)) { throw new RuntimeException('Tenant ID must be a GUID'); }
        if ($client !== '' && !preg_match('/^[a-f0-9-]{36}$/i', $client)) { throw new RuntimeException('Client ID must be a GUID'); }
        $update = ['tenant_id'=>$tenant, 'client_id'=>$client, 'enabled'=>isset($_POST['enabled']) ? 1 : 0];
        $secret = (string)($_POST['client_secret'] ?? '');
        if ($secret !== '') { $update['client_secret'] = PluginIntunesyncCredentials::encrypt($secret); }
        if (!$DB->update('glpi_plugin_intunesync_settings', $update, ['id'=>1])) { throw new RuntimeException('Failed to save settings'); }
        $saved = true;
    } catch (Throwable $e) { $error = $e->getMessage(); }
}
$row = $DB->request(['FROM'=>'glpi_plugin_intunesync_settings','WHERE'=>['id'=>1]])->current() ?: [];
$escape = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
Html::header('Intune Sync settings', $_SERVER['PHP_SELF'], 'config', 'plugins');
echo '<div class="container p-4"><h2>Intune Sync — Microsoft Graph settings</h2>';
if ($saved) { echo '<div class="alert alert-success">Settings saved. You can configure the Enterprise application later.</div>'; }
if ($error) { echo '<div class="alert alert-danger">'.$escape($error).'</div>'; }
echo '<form method="post" autocomplete="off">';
echo '<input type="hidden" name="_glpi_csrf_token" value="'.$escape(Session::getNewCSRFToken()).'">';
foreach (['tenant_id'=>'Tenant ID','client_id'=>'Client ID'] as $field=>$label) {
    echo '<div class="mb-3"><label class="form-label" for="'.$field.'">'.$label.'</label>';
    echo '<input class="form-control" id="'.$field.'" name="'.$field.'" value="'.$escape($row[$field] ?? '').'" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"></div>';
}
echo '<div class="mb-3"><label class="form-label" for="client_secret">Client Secret</label>';
echo '<input class="form-control" type="password" id="client_secret" name="client_secret" value="" autocomplete="new-password" placeholder="Leave empty to keep existing secret">';
echo '<div class="form-text">Secret is never displayed again. '.(!empty($row['client_secret']) ? 'A secret is saved.' : 'No secret saved yet.').' Stored encrypted at rest.</div></div>';
echo '<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="enabled" id="enabled" '.(!empty($row['enabled']) ? 'checked' : '').'><label class="form-check-label" for="enabled">Enable automatic synchronization (every 6 hours)</label></div>';
echo '<button class="btn btn-primary" type="submit">Save settings</button></form>';
echo '<div class="mt-4"><a class="btn btn-outline-secondary" href="preview.php">Import Preview (read-only)</a> <a class="btn btn-outline-secondary" href="dashboard.php">Dashboard</a></div>';
foreach (['test.php'=>'Test Connection','syncall.php'=>'Sync All Now'] as $url=>$label) {
    echo '<form class="d-inline-block me-2 mt-3" method="post" action="'.$url.'"><input type="hidden" name="_glpi_csrf_token" value="'.$escape(Session::getNewCSRFToken()).'"><button class="btn btn-outline-primary">'.$label.'</button></form>';
}
echo '<div class="alert alert-info mt-4">Automatic synchronization requires enabling the checkbox and configuring the GLPI cron task. Configure an Entra application with DeviceManagementManagedDevices.Read.All (Application) and admin consent before using Resync. The plugin is still a staging preview.</div>';
echo '</div>';
Html::footer();
