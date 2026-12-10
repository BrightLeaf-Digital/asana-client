<?php

namespace BrightleafDigital\Tests\Api;

use BrightleafDigital\Api\WorkspaceMembershipsApiService;
use BrightleafDigital\Exceptions\ValidationException;
use BrightleafDigital\Http\HttpClientInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class WorkspaceMembershipsApiServiceTest extends TestCase
{
    /** @var HttpClientInterface&MockObject */
    private $mockClient;

    private WorkspaceMembershipsApiService $service;

    protected function setUp(): void
    {
        $this->mockClient = $this->createMock(HttpClientInterface::class);
        $this->service = new WorkspaceMembershipsApiService($this->mockClient);
    }

    public function testGetWorkspaceMembership(): void
    {
        $this->mockClient->expects($this->once())
            ->method('request')
            ->with('GET', 'workspace_memberships/12345', ['query' => []], HttpClientInterface::RESPONSE_DATA)
            ->willReturn([]);

        $this->service->getWorkspaceMembership('12345');
    }

    public function testGetWorkspaceMembershipsForUser(): void
    {
        $this->mockClient->expects($this->once())
            ->method('request')
            ->with('GET', 'users/67890/workspace_memberships', ['query' => []], HttpClientInterface::RESPONSE_DATA)
            ->willReturn([]);

        $this->service->getWorkspaceMembershipsForUser('67890');
    }

    public function testGetWorkspaceMembershipsForUserAcceptsMeAndEmail(): void
    {
        $paths = [];
        $this->mockClient->expects($this->exactly(2))
            ->method('request')
            ->willReturnCallback(function (string $method, string $uri) use (&$paths) {
                $paths[] = $uri;
                return [];
            });

        $this->service->getWorkspaceMembershipsForUser('me');
        $this->service->getWorkspaceMembershipsForUser('user@example.com');

        $this->assertSame(
            ['users/me/workspace_memberships', 'users/user@example.com/workspace_memberships'],
            $paths
        );
    }

    public function testGetWorkspaceMembershipsForUserRejectsOtherStrings(): void
    {
        $this->mockClient->expects($this->never())->method('request');
        $this->expectException(ValidationException::class);

        $this->service->getWorkspaceMembershipsForUser('not a user');
    }

    public function testGetWorkspaceMembershipsForWorkspace(): void
    {
        $this->mockClient->expects($this->once())
            ->method('request')
            ->with('GET', 'workspaces/11111/workspace_memberships', ['query' => []], HttpClientInterface::RESPONSE_DATA)
            ->willReturn([]);

        $this->service->getWorkspaceMembershipsForWorkspace('11111');
    }

    public function testGetWorkspaceMembershipsForWorkspaceWithOptions(): void
    {
        $options = ['user' => 'me', 'limit' => 20];
        $this->mockClient->expects($this->once())
            ->method('request')
            ->with(
                'GET',
                'workspaces/11111/workspace_memberships',
                ['query' => $options],
                HttpClientInterface::RESPONSE_DATA
            )
            ->willReturn([]);

        $this->service->getWorkspaceMembershipsForWorkspace('11111', $options);
    }
}
