<?php

namespace App\Support;

use RuntimeException;

class Crypto
{
    private const CIPHER = 'aes-256-gcm';
    private const NONCE_SIZE = 12;
    private const TAG_SIZE = 16;

    public static function encrypt(string $plain): string
    {
        $key = self::getKey();
        $nonce = random_bytes(self::NONCE_SIZE);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $nonce, $tag);

        if ($cipher === false || strlen($tag) !== self::TAG_SIZE) {
            throw new RuntimeException('Failed to encrypt router password.');
        }

        return base64_encode($nonce . $cipher . $tag);
    }

    public static function decrypt(string $ciphertext): string
    {
        $decoded = base64_decode($ciphertext, true);
        if ($decoded === false) {
            throw new RuntimeException('Ciphertext is not valid base64 data.');
        }

        // Try Laravel format first (nonce + cipher + tag)
        if (strlen($decoded) >= self::NONCE_SIZE + self::TAG_SIZE) {
            try {
                return self::decryptLaravelFormat($decoded);
            } catch (RuntimeException $e) {
                // If Laravel format fails, try Go format
            }
        }

        // Try Go format (nonce + cipher_with_tag)
        return self::decryptGoFormat($decoded);
    }

    private static function decryptLaravelFormat(string $decoded): string
    {
        if (strlen($decoded) < self::NONCE_SIZE + self::TAG_SIZE) {
            throw new RuntimeException('Ciphertext too short for Laravel format.');
        }

        $key = self::getKey();
        $nonce = substr($decoded, 0, self::NONCE_SIZE);
        $tag = substr($decoded, -self::TAG_SIZE);
        $encrypted = substr($decoded, self::NONCE_SIZE, -self::TAG_SIZE);

        $plain = openssl_decrypt($encrypted, self::CIPHER, $key, OPENSSL_RAW_DATA, $nonce, $tag);

        if ($plain === false) {
            throw new RuntimeException('Failed to decrypt router password using Laravel format.');
        }

        return $plain;
    }

    private static function decryptGoFormat(string $decoded): string
    {
        $key = self::getKey();
        
        // Go format: nonce (12 bytes) + cipher_with_tag
        if (strlen($decoded) < 12) {
            throw new RuntimeException('Ciphertext too short for Go format.');
        }

        $nonce = substr($decoded, 0, 12);
        $cipherWithTag = substr($decoded, 12);
        
        // Extract tag (last 16 bytes) and cipher
        if (strlen($cipherWithTag) < 16) {
            throw new RuntimeException('Cipher with tag too short.');
        }
        
        $tag = substr($cipherWithTag, -16);
        $cipher = substr($cipherWithTag, 0, -16);

        $plain = openssl_decrypt($cipher, self::CIPHER, $key, OPENSSL_RAW_DATA, $nonce, $tag);

        if ($plain === false) {
            throw new RuntimeException('Failed to decrypt router password using Go format.');
        }

        return $plain;
    }

    private static function getKey(): string
    {
        $keyB64 = env('APP_ENC_KEY_BASE64');
        
        if (!$keyB64) {
            // Fallback: try to read directly from .env file
            $envPath = base_path('.env');
            if (file_exists($envPath)) {
                $envContent = file_get_contents($envPath);
                if (preg_match('/APP_ENC_KEY_BASE64=(.+)/', $envContent, $matches)) {
                    $keyB64 = trim($matches[1]);
                }
            }
        }
        
        $key = $keyB64 ? base64_decode($keyB64, true) : false;

        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('APP_ENC_KEY_BASE64 must be a valid 32-byte base64 string. Current value: ' . ($keyB64 ?: 'null'));
        }

        return $key;
    }
}
