<?php
class PluginIntunesyncGraph {
    private $token;
    public function __construct(array $config) {
        foreach (['tenant_id','client_id','client_secret'] as $key) {
            if (empty($config[$key])) { throw new RuntimeException('Missing Graph setting: '.$key); }
        }
        $endpoint = 'https://login.microsoftonline.com/'.rawurlencode($config['tenant_id']).'/oauth2/v2.0/token';
        $post = http_build_query(['client_id'=>$config['client_id'],'client_secret'=>$config['client_secret'],'grant_type'=>'client_credentials','scope'=>'https://graph.microsoft.com/.default']);
        $result = self::request($endpoint, 'POST', $post, ['Content-Type: application/x-www-form-urlencoded']);
        $this->token = $result['access_token'] ?? throw new RuntimeException('Graph token missing');
    }
    private static function request($url, $method = 'GET', $body = null, $headers = []) {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $responseHeaders = [];
            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 35,
                CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
                CURLOPT_HEADERFUNCTION => static function ($ch, $line) use (&$responseHeaders) {
                    $parts = explode(':', $line, 2);
                    if (count($parts) === 2) { $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]); }
                    return strlen($line);
                },
            ]);
            if ($body !== null) { curl_setopt($curl, CURLOPT_POSTFIELDS, $body); }
            $raw = curl_exec($curl);
            $code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $curlError = $raw === false ? curl_error($curl) : '';
            $curlNumber = $raw === false ? curl_errno($curl) : 0;
            curl_close($curl);
            $retryable = $curlNumber === CURLE_OPERATION_TIMEDOUT || in_array($code, [429, 500, 502, 503, 504], true);
            if ($retryable && $attempt < 2) {
                $retryAfter = $responseHeaders['retry-after'] ?? null;
                $seconds = is_string($retryAfter) && ctype_digit($retryAfter)
                    ? min(30, (int)$retryAfter)
                    : (1 << $attempt) + random_int(0, 1);
                sleep($seconds);
                continue;
            }
            if ($raw === false) { throw new RuntimeException('Graph transport error: '.$curlError); }
            $data = json_decode($raw, true);
            if ($code < 200 || $code >= 300 || !is_array($data)) {
                throw new RuntimeException('Graph HTTP '.$code.': '.substr($raw, 0, 350));
            }
            return $data;
        }
        throw new RuntimeException('Graph request failed after retries');
    }
    public function assignedUpn(string $id): string {
        if (!preg_match('/^[a-f0-9-]{36}$/i', $id)) { throw new InvalidArgumentException('Invalid Intune ID'); }
        $url = 'https://graph.microsoft.com/v1.0/deviceManagement/managedDevices/'.$id.'/users?$select=id,userPrincipalName&$top=2';
        try {
            $data = self::request($url, 'GET', null, ['Authorization: Bearer '.$this->token]);
        } catch (RuntimeException $e) {
            if (str_starts_with($e->getMessage(), 'Graph HTTP 403')) {
                error_log('Intune Sync: assigned user fallback forbidden; check Graph permissions');
                return '';
            }
            throw $e;
        }
        $users = $data['value'] ?? [];
        // Never guess when Graph reports multiple users or incomplete data.
        if (!is_array($users) || count($users) !== 1) { return ''; }
        return strtolower(trim((string)($users[0]['userPrincipalName'] ?? '')));
    }
    public function deviceWithUser(string $id): array {
        $device = $this->device($id);
        if (trim((string)($device['userPrincipalName'] ?? '')) === '') {
            $device['userPrincipalName'] = $this->assignedUpn($id);
        }
        return $device;
    }
    public function device($id) {
        if (!preg_match('/^[a-f0-9-]{36}$/i', $id)) { throw new InvalidArgumentException('Invalid Intune ID'); }
        return self::request('https://graph.microsoft.com/v1.0/deviceManagement/managedDevices/'.$id.'?$select=id,deviceName,serialNumber,manufacturer,model,operatingSystem,userPrincipalName,managedDeviceOwnerType', 'GET', null, ['Authorization: Bearer '.$this->token]);
    }
    public function devices() {
        $url = 'https://graph.microsoft.com/v1.0/deviceManagement/managedDevices?$select=id,deviceName,serialNumber,manufacturer,model,operatingSystem,userPrincipalName,managedDeviceOwnerType&$top=100';
        $seen = [];
        while ($url) {
            if (!str_starts_with($url, 'https://graph.microsoft.com/v1.0/deviceManagement/managedDevices?')) { throw new RuntimeException('Unexpected pagination URL'); }
            if (isset($seen[$url])) { throw new RuntimeException('Pagination loop'); }
            $seen[$url] = true;
            $page = self::request($url,'GET',null,['Authorization: Bearer '.$this->token]);
            foreach (($page['value'] ?? []) as $device) { yield $device; }
            $url = $page['@odata.nextLink'] ?? null;
        }
    }
}
