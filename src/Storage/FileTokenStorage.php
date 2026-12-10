<?php

namespace BrightleafDigital\Storage;

use BrightleafDigital\Utils\CryptoUtils;
use Exception;
use RuntimeException;

/**
 * File-based implementation of TokenStorageInterface with optional encryption.
 */
class FileTokenStorage implements TokenStorageInterface
{
    /**
     * @var string
     */
    private string $path;

    /**
     * @var string|null
     */
    private ?string $password;

    /**
     * @param string $path
     * @param string|null $password
     */
    public function __construct(string $path, ?string $password = null)
    {
        $this->path = $path;
        $this->password = $password;
    }

    /**
     * @inheritDoc
     */
    public function load(): ?array
    {
        if (!file_exists($this->path)) {
            return null;
        }

        $content = file_get_contents($this->path);
        if ($content === false) {
            return null;
        }

        $token = json_decode($content, true);
        if (!$token || !$this->password) {
            return $token;
        }

        // Decrypt sensitive fields if password is provided
        try {
            if (isset($token['access_token'])) {
                $token['access_token'] = CryptoUtils::decrypt($token['access_token'], $this->password);
            }
            if (isset($token['refresh_token'])) {
                $token['refresh_token'] = CryptoUtils::decrypt($token['refresh_token'], $this->password);
            }
        } catch (Exception $e) {
            // If decryption fails, we treat it as if the token is invalid/not found
            return null;
        }

        return $token;
    }

    /**
     * @inheritDoc
     * @throws Exception If required OpenSSL functions are unavailable or encryption fails.
     * @throws RuntimeException If the file cannot be written.
     */
    public function save(array $token): void
    {
        if ($this->matchesStoredToken($token)) {
            return;
        }

        if ($this->password) {
            if (isset($token['access_token'])) {
                $token['access_token'] = CryptoUtils::encrypt($token['access_token'], $this->password);
            }
            if (isset($token['refresh_token'])) {
                $token['refresh_token'] = CryptoUtils::encrypt($token['refresh_token'], $this->password);
            }
        }

        $json = json_encode($token, JSON_PRETTY_PRINT);
        if ($json === false || @file_put_contents($this->path, $json) === false) {
            throw new RuntimeException(sprintf(
                'Could not write the token to %s: %s',
                $this->path,
                $json === false ? json_last_error_msg() : (error_get_last()['message'] ?? 'write failed')
            ));
        }
    }

    /**
     * Whether the stored token is already identical to the given one.
     *
     * Encryption uses a fresh IV per write, so the file contents differ even for an unchanged token; the
     * comparison therefore has to be against the decrypted data.
     *
     * @param array $token
     * @return bool
     */
    private function matchesStoredToken(array $token): bool
    {
        $stored = $this->load();
        if ($stored === null) {
            return false;
        }

        ksort($stored);
        ksort($token);

        return $stored == $token;
    }

    /**
     * @inheritDoc
     */
    public function clear(): void
    {
        if (file_exists($this->path)) {
            unlink($this->path);
        }
    }
}
