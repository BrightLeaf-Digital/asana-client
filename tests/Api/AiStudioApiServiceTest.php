<?php

namespace BrightleafDigital\Tests\Api;

use BrightleafDigital\Api\AiStudioApiService;
use BrightleafDigital\Exceptions\ValidationException;
use BrightleafDigital\Http\HttpClientInterface;
use BrightleafDigital\Tests\Support\MockAsana;
use PHPUnit\Framework\TestCase;

class AiStudioApiServiceTest extends TestCase
{
    public function testGetAiStudioRuns(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => [['gid' => '1', 'credits_used' => 3]]])]);
        $service = new AiStudioApiService($mock->client);

        $result = $service->getAiStudioRuns('42', ['start_at' => '2026-01-01T00:00:00Z', 'limit' => 50]);

        $this->assertSame([['gid' => '1', 'credits_used' => 3]], $result);
        $this->assertSame('GET', $mock->history[0]['request']->getMethod());
        $this->assertSame('workspaces/42/ai_studio/runs', $mock->path(0));
        $this->assertSame(['start_at' => '2026-01-01T00:00:00Z', 'limit' => '50'], $mock->query(0));
    }

    public function testGetAiStudioSeats(): void
    {
        $mock = new MockAsana([
            MockAsana::json(200, ['data' => [['gid' => '2', 'state' => 'active']], 'next_page' => null]),
        ]);
        $service = new AiStudioApiService($mock->client);

        $result = $service->getAiStudioSeats('42', ['state' => 'active'], HttpClientInterface::RESPONSE_NORMAL);

        $this->assertSame([['gid' => '2', 'state' => 'active']], $result['data']);
        $this->assertSame('workspaces/42/ai_studio/seats', $mock->path(0));
        $this->assertSame(['state' => 'active'], $mock->query(0));
    }

    public function testRunsCanBePaginated(): void
    {
        $mock = new MockAsana([
            MockAsana::json(200, ['data' => [['gid' => '1']], 'next_page' => ['offset' => 'o2']]),
            MockAsana::json(200, ['data' => [['gid' => '2']], 'next_page' => null]),
        ]);
        $service = new AiStudioApiService($mock->client);

        $this->assertCount(2, $service->paginate('getAiStudioRuns', ['42'])->toArray());
    }

    public function testInvalidWorkspaceGid(): void
    {
        $service = new AiStudioApiService((new MockAsana())->client);

        $this->expectException(ValidationException::class);
        $service->getAiStudioSeats('');
    }
}
