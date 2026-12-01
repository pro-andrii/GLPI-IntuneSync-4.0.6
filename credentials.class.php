<?php
/** Encrypts Graph credentials at rest using a key stored outside the web root. */
class PluginIntunesyncCredentials {
    private static function keyPath(): string {
        if (!defined('GLPI_CONFIG_DIR')) { throw new RuntimeException('GLPI_CONFIG_DIR is unavailable'); }
        return rtrim(GLPI_CONFIG_DIR, '/').'/intunesync.key';
    }
    private static function key(bool $create): string {
        if (!extension_loaded('sodium')) { throw new RuntimeException('PHP sodium extension is required'); }
        $path = self::keyPath();
        if (!is_file($path) && $create) {
            $key = random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
            $fh = @fopen($path, 'x');
            if (!$fh) { throw new RuntimeException('Cannot create encryption key in GLPI config directory'); }
            @chmod($path, 0600);
            try {
                if (fwrite($fh, $key) !== strlen($key)) { throw new RuntimeException('Cannot write encryption key'); }
            } finally { fclose($fh); }
        }
        $key = @file_get_contents($path);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Encryption key missing or invalid; restore intunesync.key from backup');
        }
        return $key;
    }
    public static function encrypt(string $value): string {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'sb1:'.base64_encode($nonce.sodium_crypto_secretbox($value, $nonce, self::key(true)));
    }
    public static function decrypt(string $value): string {
        if (!str_starts_with($value, 'sb1:')) { throw new RuntimeException('Stored secret is not encrypted; re-enter it in plugin settings'); }
        $raw = base64_decode(substr($value, 4), true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) { throw new RuntimeException('Invalid encrypted secret'); }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, self::key(false));
        if ($plain === false) { throw new RuntimeException('Unable to decrypt secret'); }
        return $plain;
    }
}
