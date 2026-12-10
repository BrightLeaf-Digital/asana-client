<?php

namespace BrightleafDigital\Auth;

use BrightleafDigital\Exceptions\AuthException;
use BrightleafDigital\Exceptions\TokenInvalidException;
use BrightleafDigital\Storage\TokenStorageInterface;
use Exception;
use League\OAuth2\Client\Token\AccessToken;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Manages the lifecycle of the Asana access token.
 */
class TokenManager
{
    private ?AccessToken $accessToken = null;
    private TokenStorageInterface $storage;
    private ?AuthHandlerInterface $authHandler;
    private LoggerInterface $logger;

    /**
     * @var array<string|int, callable>
     */
    private array $refreshSubscribers = [];

    public function __construct(
        TokenStorageInterface $storage,
        ?AuthHandlerInterface $authHandler = null,
        ?LoggerInterface $logger = null
    ) {
        $this->storage = $storage;
        $this->authHandler = $authHandler;
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * Returns the current access token string, refreshing if necessary.
     *
     * @return string
     * @throws TokenInvalidException
     */
    public function getAccessTokenString(): string
    {
        $this->ensureValidToken();
        return $this->accessToken->getToken();
    }

    /**
     * Returns the full AccessToken object.
     *
     * @return AccessToken|null
     */
    public function getAccessToken(): ?AccessToken
    {
        if ($this->accessToken === null) {
            $this->loadToken();
        }
        return $this->accessToken;
    }

    /**
     * Sets the current access token and, by default, saves it to storage.
     *
     * Pass $persist = false to hydrate the in-memory token without touching storage. That is the correct
     * mode for a token that was just read out of storage: persisting it there would be a redundant write
     * on every request, and - if another request refreshed the token in the meantime - would clobber the
     * fresher stored token with this stale one. Subscribers are not notified in that mode either, since
     * nothing about the token actually changed.
     *
     * @param AccessToken $token
     * @param bool $persist Whether to write the token to storage and notify refresh subscribers.
     * @return void
     * @throws Exception If token encryption fails while saving to storage
     */
    public function setAccessToken(AccessToken $token, bool $persist = true): void
    {
        $this->accessToken = $token;

        if (!$persist) {
            return;
        }

        $this->storage->save($token->jsonSerialize());
        $this->notifySubscribers($token);
    }

    /**
     * Ensures the token is loaded and valid.
     *
     * @throws TokenInvalidException
     */
    public function ensureValidToken(): void
    {
        if ($this->accessToken === null) {
            $this->loadToken();
        }

        if ($this->accessToken === null) {
            throw new TokenInvalidException('No access token available. Please authenticate.');
        }

        // PATs and service account tokens have no local expiry metadata.
        if ($this->accessToken->getExpires() !== null && $this->accessToken->hasExpired()) {
            $this->refreshToken();
        }
    }

    /**
     * Refreshes the token using the refresh token.
     *
     * The new token replaces the current one and is offered to storage and to refresh subscribers. If storage
     * cannot save it, the error is logged and the token is still used for this process.
     *
     * @throws TokenInvalidException
     */
    public function refreshToken(): void
    {
        if ($this->authHandler === null) {
            throw new TokenInvalidException('OAuth credentials not provided. Cannot refresh token.');
        }

        $token = $this->getAccessToken();
        if ($token === null || $token->getRefreshToken() === null) {
            throw new TokenInvalidException('No refresh token available. Cannot refresh token.');
        }

        try {
            $newToken = $this->authHandler->refreshToken($token);
        } catch (AuthException $e) {
            $this->logger->error('Failed to refresh access token', ['error' => $e->getMessage()]);
            throw new TokenInvalidException('Failed to refresh access token: ' . $e->getMessage(), 0, [], $e);
        }

        // The refreshed token is valid whether or not it can be stored, so a storage failure must not fail the
        // request that triggered the refresh. It is logged, and subscribers still receive the token (they are often
        // how applications persist it).
        $this->accessToken = $newToken;
        try {
            $this->storage->save($newToken->jsonSerialize());
        } catch (Throwable $e) {
            $this->logger->error('Refreshed access token could not be saved to storage', [
                'error' => $e->getMessage(),
            ]);
        }
        $this->notifySubscribers($newToken);
        $this->logger->info('Access token refreshed successfully');
    }

    /**
     * Loads the token from storage.
     */
    private function loadToken(): void
    {
        $data = $this->storage->load();
        if ($data) {
            $this->accessToken = new AccessToken($data);
        }
    }

    /**
     * Adds a subscriber to be notified when the token is refreshed.
     *
     * @param callable $callback
     * @param string|int|null $id
     * @return void
     */
    public function subscribeToRefresh(callable $callback, $id = null): void
    {
        if ($id !== null) {
            $this->refreshSubscribers[$id] = $callback;
        } else {
            $this->refreshSubscribers[] = $callback;
        }
    }

    /**
     * Notifies all subscribers of a token refresh.
     */
    private function notifySubscribers(AccessToken $token): void
    {
        foreach ($this->refreshSubscribers as $callback) {
            $callback($token);
        }
    }
}
