<?php

namespace BrightleafDigital\Tests\Api;

use BrightleafDigital\Api\TagsApiService;
use BrightleafDigital\Api\UserApiService;
use BrightleafDigital\AsanaClient;
use BrightleafDigital\Api\AiStudioApiService;
use BrightleafDigital\Exceptions\ValidationException;
use BrightleafDigital\Tests\Support\MockAsana;
use PHPUnit\Framework\TestCase;

/**
 * Operations added to close gaps against Asana's OpenAPI spec: getTagsForTask, updateUser,
 * getUserForWorkspace and updateUserForWorkspace.
 */
class UserAndTagAdditionsTest extends TestCase
{
    public function testGetTagsForTask(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => [['gid' => '7', 'name' => 'urgent']]])]);
        $tags = new TagsApiService($mock->client);

        $this->assertSame([['gid' => '7', 'name' => 'urgent']], $tags->getTagsForTask('12', ['opt_fields' => 'name']));
        $this->assertSame('GET', $mock->history[0]['request']->getMethod());
        $this->assertSame('tasks/12/tags', $mock->path(0));
        $this->assertSame(['opt_fields' => 'name'], $mock->query(0));
    }

    public function testGetTagsForTaskValidatesTheGid(): void
    {
        $tags = new TagsApiService((new MockAsana())->client);

        $this->expectException(ValidationException::class);
        $tags->getTagsForTask('abc');
    }

    public function testUpdateUser(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => ['gid' => '5']])]);
        $users = new UserApiService($mock->client);

        $users->updateUser('me', ['custom_fields' => ['111' => 'Engineering']], ['workspace' => '9']);

        $this->assertSame('PUT', $mock->history[0]['request']->getMethod());
        $this->assertSame('users/me', $mock->path(0));
        $this->assertSame(['workspace' => '9'], $mock->query(0));
        $this->assertSame(['data' => ['custom_fields' => ['111' => 'Engineering']]], $mock->body(0));
    }

    public function testGetUserForWorkspace(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => ['gid' => '5', 'name' => 'Ada']])]);
        $users = new UserApiService($mock->client);

        $this->assertSame(['gid' => '5', 'name' => 'Ada'], $users->getUserForWorkspace('9', 'ada@example.test'));
        $this->assertSame('GET', $mock->history[0]['request']->getMethod());
        $this->assertSame('workspaces/9/users/ada@example.test', rawurldecode($mock->path(0)));
    }

    public function testUpdateUserForWorkspace(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => ['gid' => '5']])]);
        $users = new UserApiService($mock->client);

        $users->updateUserForWorkspace('9', '5', ['custom_fields' => ['111' => '222']], ['opt_fields' => 'name']);

        $this->assertSame('PUT', $mock->history[0]['request']->getMethod());
        $this->assertSame('workspaces/9/users/5', $mock->path(0));
        $this->assertSame(['opt_fields' => 'name'], $mock->query(0));
        $this->assertSame(['data' => ['custom_fields' => ['111' => '222']]], $mock->body(0));
    }

    public function testUserMethodsValidateTheirGids(): void
    {
        $users = new UserApiService((new MockAsana())->client);

        foreach (
            [
                fn () => $users->updateUser('not a user', []),
                fn () => $users->getUserForWorkspace('x', 'me'),
                fn () => $users->getUserForWorkspace('9', 'not a user'),
                fn () => $users->updateUserForWorkspace('9', '', []),
            ] as $call
        ) {
            try {
                $call();
                $this->fail('Expected ValidationException');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTheClientExposesAiStudio(): void
    {
        $client = AsanaClient::withPAT('pat', false);

        $this->assertInstanceOf(AiStudioApiService::class, $client->aiStudio());
    }
}
