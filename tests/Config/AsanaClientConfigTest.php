<?php

namespace BrightleafDigital\Tests\Config;

use BrightleafDigital\Config\AsanaClientConfig;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AsanaClientConfigTest extends TestCase
{
    public function testDefaults(): void
    {
        $config = new AsanaClientConfig();

        $this->assertSame('https://app.asana.com/api/1.0/', $config->getBaseUri());
        $this->assertSame(0.0, $config->getTimeout());
        $this->assertSame(10.0, $config->getConnectTimeout());
        $this->assertSame(3, $config->getMaxRetries());
        $this->assertSame(1, $config->getInitialBackoff());
        $this->assertTrue($config->shouldRetryServerErrors());
        $this->assertSame(1000, $config->getMaxLogBodyLength());
        $this->assertStringStartsWith('brightleaf-digital/asana-client PHP/', $config->getUserAgent());
        $this->assertTrue($config->isTcpKeepAliveEnabled());
        $this->assertSame([], $config->getHeaders());
        $this->assertSame([], $config->getHttpOptions());
        $this->assertSame(60, $config->getMaxRetryWait());
        $this->assertSame(120, $config->getIdleTimeout());
    }

    public function testFromArrayRoundTrip(): void
    {
        $options = [
            'base_uri' => 'https://example.test/api',
            'timeout' => 60,
            'connect_timeout' => 5,
            'max_retries' => 5,
            'initial_backoff' => 2,
            'retry_server_errors' => false,
            'max_log_body_length' => 200,
            'user_agent' => 'my-app/1.0',
            'tcp_keep_alive' => false,
            'headers' => ['X-Trace' => 'abc'],
            'http_options' => ['verify' => false],
            'max_retry_wait' => 15,
            'idle_timeout' => 0,
        ];

        $config = AsanaClientConfig::fromArray($options);

        $this->assertSame('https://example.test/api/', $config->getBaseUri(), 'base URI gets a trailing slash');
        $this->assertSame(60.0, $config->getTimeout());
        $this->assertSame(5.0, $config->getConnectTimeout());
        $this->assertSame(5, $config->getMaxRetries());
        $this->assertSame(2, $config->getInitialBackoff());
        $this->assertFalse($config->shouldRetryServerErrors());
        $this->assertSame(200, $config->getMaxLogBodyLength());
        $this->assertSame('my-app/1.0', $config->getUserAgent());
        $this->assertFalse($config->isTcpKeepAliveEnabled());
        $this->assertSame(['X-Trace' => 'abc'], $config->getHeaders());
        $this->assertSame(['verify' => false], $config->getHttpOptions());
        $this->assertSame(15, $config->getMaxRetryWait());
        $this->assertSame(0, $config->getIdleTimeout());

        $this->assertEquals($config, AsanaClientConfig::fromArray($config->toArray()));
    }

    public function testFromArrayRejectsUnknownKeys(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('timeout_seconds');

        AsanaClientConfig::fromArray(['timeout_seconds' => 5]);
    }

    public function testWithersReturnModifiedCopies(): void
    {
        $original = new AsanaClientConfig();
        $changed = $original
            ->withBaseUri('https://proxy.test/asana/')
            ->withTimeout(30)
            ->withConnectTimeout(2)
            ->withMaxRetries(7)
            ->withInitialBackoff(0)
            ->withRetryServerErrors(false)
            ->withMaxLogBodyLength(10)
            ->withUserAgent('ua')
            ->withTcpKeepAlive(false)
            ->withHeaders(['X-A' => '1'])
            ->withHttpOptions(['proxy' => 'http://localhost:8080'])
            ->withMaxRetryWait(5)
            ->withIdleTimeout(30);

        $this->assertNotSame($original, $changed);
        $this->assertSame(AsanaClientConfig::DEFAULT_BASE_URI, $original->getBaseUri());
        $this->assertSame(3, $original->getMaxRetries());

        $this->assertSame('https://proxy.test/asana/', $changed->getBaseUri());
        $this->assertSame(30.0, $changed->getTimeout());
        $this->assertSame(2.0, $changed->getConnectTimeout());
        $this->assertSame(7, $changed->getMaxRetries());
        $this->assertSame(0, $changed->getInitialBackoff());
        $this->assertFalse($changed->shouldRetryServerErrors());
        $this->assertSame(10, $changed->getMaxLogBodyLength());
        $this->assertSame('ua', $changed->getUserAgent());
        $this->assertFalse($changed->isTcpKeepAliveEnabled());
        $this->assertSame(['X-A' => '1'], $changed->getHeaders());
        $this->assertSame(['proxy' => 'http://localhost:8080'], $changed->getHttpOptions());
        $this->assertSame(5, $changed->getMaxRetryWait());
        $this->assertSame(30, $changed->getIdleTimeout());
    }

    public function testNullUserAgentFallsBackToDefault(): void
    {
        $config = (new AsanaClientConfig(userAgent: 'custom'))->withUserAgent(null);

        $this->assertStringStartsWith('brightleaf-digital/asana-client', $config->getUserAgent());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidOptionsProvider(): array
    {
        return [
            'negative timeout' => [['timeout' => -1]],
            'negative connect timeout' => [['connect_timeout' => -1]],
            'negative retries' => [['max_retries' => -1]],
            'negative backoff' => [['initial_backoff' => -1]],
            'negative log length' => [['max_log_body_length' => -1]],
            'negative retry wait' => [['max_retry_wait' => -1]],
            'negative idle timeout' => [['idle_timeout' => -1]],
            'relative base uri' => [['base_uri' => 'api/1.0']],
            'empty base uri' => [['base_uri' => '']],
            'plain http base uri' => [['base_uri' => 'http://app.asana.com/api/1.0']],
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('invalidOptionsProvider')]
    public function testInvalidOptionsAreRejected(array $options): void
    {
        $this->expectException(InvalidArgumentException::class);

        AsanaClientConfig::fromArray($options);
    }

    public function testIsIdempotent(): void
    {
        $config = new AsanaClientConfig();

        foreach (['GET', 'get', 'HEAD', 'OPTIONS', 'PUT', 'DELETE'] as $method) {
            $this->assertTrue($config->isIdempotent($method), $method);
        }
        $this->assertFalse($config->isIdempotent('POST'));
        $this->assertFalse($config->isIdempotent('PATCH'));
    }
}
