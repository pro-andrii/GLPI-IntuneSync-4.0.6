<?php
class PluginIntunesyncTab extends CommonGLPI {
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0) {
        return in_array($item->getType(), ['Computer','Phone'], true) ? 'Intune Sync' : '';
    }
    static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0) {
        global $DB;
        $type = $item->getType();
        if (!in_array($type, ['Computer','Phone'], true) || !$item->can($item->getID(), READ)) { return false; }
        $row = $DB->request(['FROM'=>'glpi_plugin_intunesync_links','WHERE'=>['itemtype'=>$type,'items_id'=>(int)$item->getID()]])->current();
        echo '<div class="card m-3"><div class="card-body"><h3>Microsoft Intune</h3>';
        if (!$row) { echo '<p>No Intune device linked yet.</p>'; }
        else {
            echo '<p>Intune ID: '.htmlspecialchars($row['intune_id'], ENT_QUOTES, 'UTF-8').'</p>';
            echo '<p>Status: '.($row['conflict'] ? '<strong>Intune conflict</strong>' : 'Synchronized').'</p>';
            echo '<p>Intune UPN: '.htmlspecialchars((string)$row['last_upn'], ENT_QUOTES, 'UTF-8').'</p>';
            echo '<p>Last sync: '.htmlspecialchars((string)$row['last_sync'], ENT_QUOTES, 'UTF-8').'</p>';
            if (!$item->can($item->getID(), UPDATE)) { echo '<p class="text-muted">Read-only access: resync requires asset update permission.</p>'; } else {
            $url = '/plugins/intunesync/front/resync.php';
            echo '<form method="post" action="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'">';
            echo '<input type="hidden" name="itemtype" value="'.htmlspecialchars($type).'"><input type="hidden" name="items_id" value="'.(int)$item->getID().'">';
            echo '<input type="hidden" name="_glpi_csrf_token" value="'.htmlspecialchars(Session::getNewCSRFToken(), ENT_QUOTES, 'UTF-8').'">';
            echo '<button class="btn btn-primary" type="submit" name="action" value="resync">Resync now</button> ';
            if ((int)$row['conflict']) {
                echo '<button class="btn btn-warning" type="submit" name="action" value="review">Resolve conflict</button>';
            }
            echo '</form>';
            }
        }
        echo '</div></div>';
        return true;
    }
}
