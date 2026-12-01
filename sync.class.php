<?php
class PluginIntunesyncSync {
    public static function settings(bool $withSecret = true): array {
        global $DB;
        $row = $DB->request(['FROM'=>'glpi_plugin_intunesync_settings','WHERE'=>['id'=>1]])->current() ?: [];
        if ($withSecret && !empty($row['client_secret'])) {
            $row['client_secret'] = PluginIntunesyncCredentials::decrypt($row['client_secret']);
        } else { unset($row['client_secret']); }
        return $row;
    }
    public static function findUser(string $upn): array {
        global $DB;
        $upn = strtolower(trim($upn));
        if ($upn === '') { return ['status'=>'empty','id'=>null,'matched_by'=>null]; }
        $quoted = $DB->quote($upn);
        $ids = [];
        $queries = [
            'login' => "SELECT DISTINCT id FROM glpi_users WHERE LOWER(TRIM(name))=$quoted AND is_deleted=0",
            'email' => "SELECT DISTINCT u.id FROM glpi_users u JOIN glpi_useremails e ON e.users_id=u.id WHERE LOWER(TRIM(e.email))=$quoted AND u.is_deleted=0",
        ];
        foreach ($queries as $source => $sql) {
            $res = method_exists($DB, 'doQuery') ? $DB->doQuery($sql) : $DB->query($sql);
            if (!$res) { throw new RuntimeException('GLPI user lookup failed'); }
            while ($row = $DB->fetchAssoc($res)) {
                $id = (int)$row['id'];
                $ids[$id][$source] = true;
            }
        }
        if (count($ids) !== 1) {
            return ['status'=>count($ids) ? 'ambiguous' : 'missing','id'=>null,'matched_by'=>null,'matches'=>$ids];
        }
        $id = (int)array_key_first($ids);
        $source = isset($ids[$id]['login']) ? 'login' : 'email';
        return ['status'=>'found','id'=>$id,'matched_by'=>$source,'matches'=>$ids];
    }
    public static function log(int $link, string $event, string $details, int $actor = 0): void {
        global $DB;
        $DB->insert('glpi_plugin_intunesync_events',['links_id'=>$link,'event'=>$event,'details'=>$details,'users_id'=>$actor,'created_at'=>date('Y-m-d H:i:s')]);
    }
    public static function typeFor(array $device): ?string {
        $os = strtolower((string)($device['operatingSystem'] ?? ''));
        return str_contains($os,'windows') ? 'Computer' : (in_array($os,['android','ios','ipados'],true) ? 'Phone' : null);
    }
    public static function isCorporate(array $device): bool {
        // Microsoft Graph managedDeviceOwnerType: company or personal.
        // Fail closed when the ownership field is absent or unrecognized.
        return strtolower(trim((string)($device['managedDeviceOwnerType'] ?? ''))) === 'company';
    }
    public static function preview(array $device): array {
        global $DB;
        $type = self::typeFor($device);
        $upn = strtolower(trim((string)($device['userPrincipalName'] ?? '')));
        if (!self::isCorporate($device)) { return ['status'=>'skipped-personal','type'=>$type]; }
        if (!$type || $upn === '' || empty($device['id'])) { return ['status'=>'skipped','type'=>$type]; }
        $link = $DB->request(['FROM'=>'glpi_plugin_intunesync_links','WHERE'=>['intune_id'=>$device['id']]])->current();
        if ($link) { return ['status'=>'linked','type'=>$type]; }
        $serial = self::validSerial($device['serialNumber'] ?? '');
        if ($serial !== '') {
            $table = $type === 'Computer' ? 'glpi_computers' : 'glpi_phones';
            $matches = iterator_to_array($DB->request(['FROM'=>$table,'WHERE'=>['serial'=>$serial,'is_deleted'=>0]]));
            if (count($matches) > 1) { return ['status'=>'ambiguous-serial','type'=>$type]; }
            if (count($matches) === 1) { return ['status'=>'match-existing','type'=>$type]; }
        }
        return ['status'=>'new','type'=>$type];
    }
    private static function validSerial($value): string {
        $serial = trim((string)$value);
        return in_array(strtolower($serial),['','unknown','to be filled by o.e.m.','default string','system serial number','none'],true) ? '' : $serial;
    }
    public static function markName($asset, bool $conflict): void {
        $name = (string)($asset->fields['name'] ?? '');
        $prefix = '[conflict] ';
        $has = str_starts_with($name, $prefix);
        if ($conflict && !$has) { $asset->update(['id'=>$asset->getID(),'name'=>$prefix.$name]); }
        if (!$conflict && $has) { $asset->update(['id'=>$asset->getID(),'name'=>substr($name,strlen($prefix))]); }
    }
    public static function sync(array $device, bool $create = true): string {
        global $DB;
        $type = self::typeFor($device);
        $upn = strtolower(trim((string)($device['userPrincipalName'] ?? '')));
        if (!self::isCorporate($device)) { return 'skipped-personal'; }
        if (!$type || empty($device['id'])) { return 'skipped'; }
        $id = (string)$device['id'];
        $link = $DB->request(['FROM'=>'glpi_plugin_intunesync_links','WHERE'=>['intune_id'=>$id]])->current();
        // No UPN means never import. Already linked assets remain untouched when ownership disappears.
        if ($upn === '') { return 'skipped-no-user'; }
        $asset = new $type();
        if ($link) {
            if ($link['itemtype'] !== $type || !$asset->getFromDB((int)$link['items_id'])) { return 'broken-link'; }
        } else {
            $serial = self::validSerial($device['serialNumber'] ?? '');
            $matches = [];
            if ($serial !== '') {
                $table = $type === 'Computer' ? 'glpi_computers' : 'glpi_phones';
                foreach ($DB->request(['FROM'=>$table,'WHERE'=>['serial'=>$serial,'is_deleted'=>0]]) as $candidate) { $matches[] = $candidate; }
            }
            if (count($matches) > 1) { return 'ambiguous-serial'; }
            if (count($matches) === 1) {
                $candidate = $matches[0];
                $other = $DB->request(['FROM'=>'glpi_plugin_intunesync_links','WHERE'=>['itemtype'=>$type,'items_id'=>(int)$candidate['id']]])->current();
                if ($other) { return 'already-linked'; }
                if (!$asset->getFromDB((int)$candidate['id'])) { return 'not-found'; }
            } elseif ($create) {
                $newId = $asset->add(['name'=>trim((string)($device['deviceName'] ?? '')) ?: 'Intune '.$id,'serial'=>$serial,'entities_id'=>0,'locations_id'=>0]);
                if (!$newId || !$asset->getFromDB($newId)) { return 'create-failed'; }
            } else { return 'not-found'; }
            if (!$DB->insert('glpi_plugin_intunesync_links',['itemtype'=>$type,'items_id'=>(int)$asset->getID(),'intune_id'=>$id])) { return 'link-failed'; }
            $link = $DB->request(['FROM'=>'glpi_plugin_intunesync_links','WHERE'=>['intune_id'=>$id]])->current();
        }
        $match = self::findUser($upn);
        $current = (int)($asset->fields['users_id'] ?? 0);
        $conflict = false;
        if ($match['status'] === 'found') {
            $target = (int)$match['id'];
            if ($current === 0) {
                if (!$asset->update(['id'=>$asset->getID(),'users_id'=>$target])) { return 'update-failed'; }
            } elseif ($current !== $target) {
                $approved = (string)($link['decision_upn'] ?? '') === $upn && (int)($link['decision_user_id'] ?? 0) === $current;
                $conflict = !$approved;
            }
        } else {
            $approved = (string)($link['decision_upn'] ?? '') === $upn
                && (int)($link['decision_user_id'] ?? 0) === $current && $current > 0;
            $conflict = !$approved;
        }
        // A matching GLPI user ID resolves a stale user-assignment conflict.
        $name = trim((string)($asset->fields['name'] ?? ''));
        if ($name === '' && !empty($device['deviceName'])) { $asset->update(['id'=>$asset->getID(),'name'=>(string)$device['deviceName']]); $asset->getFromDB($asset->getID()); }
        // Track whether the prefix was actually applied by this plugin.
        $prefixOwned = (int)($link['prefix_owned'] ?? 0);
        $hasPrefix = str_starts_with((string)($asset->fields['name'] ?? ''),'[conflict] ');
        if ($conflict && !$hasPrefix) {
            if ($asset->update(['id'=>$asset->getID(),'name'=>'[conflict] '.$asset->fields['name']])) { $prefixOwned = 1; }
        } elseif (!$conflict && $prefixOwned && $hasPrefix) {
            if ($asset->update(['id'=>$asset->getID(),'name'=>substr($asset->fields['name'],11)])) { $prefixOwned = 0; }
        } elseif (!$conflict && !$hasPrefix) { $prefixOwned = 0; }
        $DB->update('glpi_plugin_intunesync_links',['last_upn'=>$upn,'conflict'=>(int)$conflict,'prefix_owned'=>$prefixOwned,'last_sync'=>date('Y-m-d H:i:s')],['id'=>(int)$link['id']]);
        if ($conflict && !(int)$link['conflict']) { self::log((int)$link['id'],'Intune conflict','Unresolved UPN: '.$upn); }
        return $conflict ? 'conflict' : 'ok';
    }
    public static function applyLocalResolution(array $link, string $resolution, int $actor): string {
        global $DB;
        $type = (string)$link['itemtype'];
        $id = (int)$link['items_id'];
        if (!in_array($type, ['Computer','Phone'], true)) { throw new RuntimeException('Unsupported asset type'); }
        $asset = new $type();
        if (!$asset->getFromDB($id) || !$asset->can($id, UPDATE)) { throw new RuntimeException('Access denied to asset'); }
        if (!(int)$link['conflict']) { return 'Already resolved'; }
        $upn = strtolower(trim((string)$link['last_upn']));
        $current = (int)($asset->fields['users_id'] ?? 0);
        if ($resolution === 'glpi') {
            if ($current <= 0 || $upn === '') { throw new RuntimeException('Assigned GLPI user and stored Intune UPN are required'); }
            $changes = ['decision_upn'=>$upn,'decision_user_id'=>$current];
            $detail = 'Keep GLPI user '.$current.' for UPN '.$upn;
        } elseif ($resolution === 'intune') {
            $match = self::findUser($upn);
            if ($match['status'] !== 'found') { throw new RuntimeException('Intune UPN is not uniquely matched'); }
            $target = (int)$match['id'];
            if ($current !== $target && !$asset->update(['id'=>$id,'users_id'=>$target])) {
                throw new RuntimeException('Could not update assigned GLPI user');
            }
            $changes = ['decision_upn'=>null,'decision_user_id'=>null];
            $detail = 'Assign Intune-matched GLPI user '.$target.' for UPN '.$upn;
        } else { throw new RuntimeException('Unknown resolution'); }
        $changes['conflict'] = 0;
        // Only remove a prefix that the plugin explicitly recorded as its own.
        $name = (string)($asset->fields['name'] ?? '');
        if ((int)($link['prefix_owned'] ?? 0) && str_starts_with($name, '[conflict] ')) {
            if (!$asset->update(['id'=>$id,'name'=>substr($name, strlen('[conflict] '))])) {
                throw new RuntimeException('Could not remove conflict prefix');
            }
            $changes['prefix_owned'] = 0;
        }
        if (!$DB->update('glpi_plugin_intunesync_links', $changes, ['id'=>(int)$link['id']])) {
            throw new RuntimeException('Could not save resolution');
        }
        self::log((int)$link['id'], 'Resolved conflict', $detail, $actor);
        return 'Resolved';
    }

    public static function runAll(int $limit = 0): array {
        $settings = self::settings();
        $graph = new PluginIntunesyncGraph($settings);
        $stats = [];
        $n = 0;
        foreach ($graph->devices() as $device) {
            if ($limit > 0 && ++$n > $limit) { break; }
            try {
                if (self::isCorporate($device) && self::typeFor($device) && !empty($device['id'])
                    && trim((string)($device['userPrincipalName'] ?? '')) === '') {
                    $device['userPrincipalName'] = $graph->assignedUpn((string)$device['id']);
                }
                $status = self::sync($device);
            }
            catch (Throwable $e) { $status = 'error'; error_log('Intune Sync: '.$e->getMessage()); }
            $stats[$status] = ($stats[$status] ?? 0) + 1;
        }
        return $stats;
    }
}
