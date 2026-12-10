<?php

namespace BrightleafDigital\Tests;

use BrightleafDigital\AsanaClient;
use BrightleafDigital\Api\TaskApiService;
use BrightleafDigital\Auth\AuthHandlerInterface;
use BrightleafDigital\Auth\TokenManager;
use BrightleafDigital\Config\AsanaClientConfig;
use BrightleafDigital\Container\ServiceContainer;
use BrightleafDigital\Http\AsanaApiClient;
use BrightleafDigital\Http\HttpClientInterface;
use BrightleafDigital\Storage\TokenStorageInterface;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[AllowMockObjectsWithoutExpectations]
class AsanaClientTest extends TestCase
{
    private AsanaClient $client;
    private TokenStorageInterface&MockObject $storage;
    private AuthHandlerInterface&MockObject $authHandler;

    protected function tearDown(): void
    {
        // Clean up any accidental token files created during tests
        @unlink(getcwd() . '/token.json');
    }

    protected function setUp(): void
    {
        $container = new ServiceContainer();
        $container->set(LoggerInterface::class, new NullLogger());

        $this->storage = $this->createMock(TokenStorageInterface::class);
        $container->set(TokenStorageInterface::class, $this->storage);

        $this->authHandler = $this->createMock(AuthHandlerInterface::class);
        $container->set(AuthHandlerInterface::class, $this->authHandler);

        $tokenManager = new TokenManager($this->storage, $this->authHandler);
        $container->set(TokenManager::class, $tokenManager);

        $httpClient = $this->createStub(HttpClientInterface::class);
        $container->set(HttpClientInterface::class, $httpClient);

        // Register a few services for testing
        $container->set(TaskApiService::class, new TaskApiService($httpClient));

        $this->client = new AsanaClient($container);
    }

    public function testTasksReturnsService(): void
    {
        $this->assertInstanceOf(TaskApiService::class, $this->client->tasks());
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function testGetAuthorizationUrlDelegatesToAuthHandler(): void
    {
        $this->mockAuthHandler()
            ->expects($this->once())
            ->method('getAuthorizationUrl')
            ->with(['scope' => 'default'])
            ->willReturn('https://example.com/auth');

        $result = $this->client->getAuthorizationUrl(['scope' => 'default']);
        $this->assertSame('https://example.com/auth', $result);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function testHandleCallbackSetsToken(): void
    {
        $token = new AccessToken(['access_token' => 'foo', 'expires' => time() + 3600]);

        $this->mockAuthHandler()
            ->expects($this->once())
            ->method('handleCallback')
            ->with('code123', 'verifier123')
            ->willReturn($token);

        $this->client->handleCallback('code123', 'verifier123');

        $this->assertSame('foo', $this->client->getAccessToken()->getToken());
    }

    public function testSetAccessToken(): void
    {
        $token = new AccessToken(['access_token' => 'bar', 'expires' => time() + 3600]);
        $this->client->setAccessToken($token);

        $this->assertSame('bar', $this->client->getAccessToken()->getToken());
    }

    public function testWithPATStaticFactory(): void
    {
        $path = sys_get_temp_dir() . '/asana-client-test-token.json';
        @unlink($path);
        $client = AsanaClient::withPAT('my-pat', $path);
        $this->assertSame('my-pat', $client->getAccessToken()->getToken());
        @unlink($path);
    }

    public function testWithAccessTokenStaticFactory(): void
    {
        $path = sys_get_temp_dir() . '/asana-client-test-token.json';
        @unlink($path);
        $tokenData = ['access_token' => 'abc', 'expires' => time() + 3600];
        $client = AsanaClient::withAccessToken('id', 'secret', $tokenData, $path);
        $this->assertSame('abc', $client->getAccessToken()->getToken());
        $this->assertFileDoesNotExist(
            $path,
            'A token passed to withAccessToken() comes from the caller and must not be written back to storage'
        );
        @unlink($path);
    }

    public function testFactoriesUseTheGivenConfig(): void
    {
        $config = new AsanaClientConfig(timeout: 45, maxRetries: 6, retryServerErrors: false);

        $clients = [
            AsanaClient::withPAT('pat', false, config: $config),
            AsanaClient::withAccessToken('id', 'secret', ['access_token' => 't'], false, config: $config),
            AsanaClient::OAuth('id', 'secret', 'https://app.test/cb', false, config: $config),
        ];

        foreach ($clients as $client) {
            $http = $client->getContainer()->get(HttpClientInterface::class);
            $this->assertInstanceOf(AsanaApiClient::class, $http);
            $this->assertSame($config, $http->getConfig());
            $this->assertSame($config, $client->getContainer()->get(AsanaClientConfig::class));
        }
    }

    public function testFactoriesDefaultToTheDefaultConfig(): void
    {
        $client = AsanaClient::withPAT('pat', false);

        $http = $client->getContainer()->get(HttpClientInterface::class);
        $this->assertInstanceOf(AsanaApiClient::class, $http);
        $this->assertEquals(new AsanaClientConfig(), $http->getConfig());
    }

    public function testIsHandshake(): void
    {
        $this->assertTrue($this->client->isHandshake(['X-Hook-Secret' => '123']));
        $this->assertFalse($this->client->isHandshake([]));
    }

    public function testHandleHandshake(): void
    {
        $this->assertSame('123', $this->client->handleHandshake(['X-Hook-Secret' => '123']));
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function testRefreshTokenDelegatesToTokenManager(): void
    {
        $oldToken = new AccessToken(['access_token' => 'old', 'refresh_token' => 'ref', 'expires' => time() - 10]);
        $newToken = new AccessToken(['access_token' => 'new', 'expires' => time() + 3600]);

        $this->mockAuthHandler()
            ->expects($this->once())
            ->method('refreshToken')
            ->willReturn($newToken);

        $this->client->setAccessToken($oldToken);

        $this->client->refreshToken();

        $this->assertSame('new', $this->client->getAccessToken()->getToken());
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function testRefreshTokenSavesToStorage(): void
    {
        $oldToken = new AccessToken(['access_token' => 'old', 'refresh_token' => 'ref', 'expires' => time() - 10]);
        $newTokenData = ['access_token' => 'new', 'expires' => time() + 3600];
        $newToken = new AccessToken($newTokenData);

        // Expect the storage to be called with the new token data during refresh
        // It is called twice: once for setAccessToken() and once for refreshToken()
        $this->storage->expects($this->exactly(2))
            ->method('save')
            ->with($this->callback(function ($tokenData) {
                static $count = 0;
                $count++;
                if ($count === 1) {
                    return $tokenData['access_token'] === 'old';
                }
                return $tokenData['access_token'] === 'new';
            }));

        $this->mockAuthHandler()
            ->expects($this->once())
            ->method('refreshToken')
            ->willReturn($newToken);

        $this->client->setAccessToken($oldToken);
        $this->client->refreshToken();

        $this->assertSame('new', $this->client->getAccessToken()->getToken());
    }

    /**
     * @return AuthHandlerInterface&MockObject
     */
    private function mockAuthHandler(): AuthHandlerInterface&MockObject
    {
        return $this->authHandler;
    }
}
