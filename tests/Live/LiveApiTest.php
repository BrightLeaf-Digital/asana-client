<?php

namespace BrightleafDigital\Tests\Live;

use BrightleafDigital\Batch\BatchActionResult;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Models\Task;
use GuzzleHttp\Promise\Utils;

/**
 * Round trips against the real Asana API for the features that are otherwise only tested against mocks.
 *
 * See LiveTestCase for the connection, workspace choice and clean-up rules.
 */
class LiveApiTest extends LiveTestCase
{
    public function testCurrentUserAndWorkspaces(): void
    {
        $me = self::client()->users()->getCurrentUser(['opt_fields' => 'name,workspaces']);
        $workspaces = self::client()->workspaces()->getWorkspaces();

        $this->assertMatchesRegularExpression('/^\d+$/', $me['gid']);
        $this->assertContains(self::workspaceGid(), array_column($workspaces, 'gid'));
    }

    public function testProjectLifecycle(): void
    {
        $project = $this->createProject();

        $read = self::client()->projects()->getProject($project['gid'], ['opt_fields' => 'name']);
        $this->assertSame($project['name'], $read['name']);

        $renamed = self::liveName('project renamed');
        $updated = self::client()->projects()->updateProject($project['gid'], ['name' => $renamed]);
        $this->assertSame($renamed, $updated['name']);

        self::client()->projects()->deleteProject($project['gid']);
        $this->expectException(ApiException::class);
        self::client()->projects()->getProject($project['gid']);
    }

    public function testSectionInProject(): void
    {
        $project = $this->createProject();
        $name = self::liveName('section');

        $section = self::client()->sections()->createSectionForProject($project['gid'], ['name' => $name]);
        $this->cleanup('section', fn () => self::client()->sections()->deleteSection($section['gid']));

        $sections = self::client()->sections()->getSectionsForProject($project['gid']);
        $this->assertContains($section['gid'], array_column($sections, 'gid'));
    }

    public function testTaskLifecycleSubtaskAndTags(): void
    {
        $project = $this->createProject();
        $task = $this->createTask(['projects' => [$project['gid']]]);

        $read = Task::fromArray(self::client()->tasks()->getTask($task['gid'], ['opt_fields' => 'name,completed']));
        $this->assertSame($task['name'], $read->getName());
        $this->assertFalse($read->isCompleted());

        $updated = self::client()->tasks()->updateTask($task['gid'], ['completed' => true]);
        $this->assertTrue($updated['completed']);

        $subtask = self::client()->tasks()->createSubtaskForTask($task['gid'], ['name' => self::liveName('subtask')]);
        $this->cleanup('subtask', fn () => self::client()->tasks()->deleteTask($subtask['gid']));
        $subtasks = self::client()->tasks()->getSubtasksFromTask($task['gid']);
        $this->assertContains($subtask['gid'], array_column($subtasks, 'gid'));

        $tag = self::client()->tags()->createTag([
            'name' => self::liveName('tag'),
            'workspace' => self::workspaceGid(),
        ]);
        $this->cleanup('tag', fn () => self::client()->tags()->deleteTag($tag['gid']));

        self::client()->tasks()->addTagToTask($task['gid'], $tag['gid']);
        $this->assertContains($tag['gid'], array_column(self::client()->tags()->getTagsForTask($task['gid']), 'gid'));

        self::client()->tasks()->removeTagFromTask($task['gid'], $tag['gid']);
        $this->assertNotContains(
            $tag['gid'],
            array_column(self::client()->tags()->getTagsForTask($task['gid']), 'gid')
        );

        self::client()->tasks()->deleteTask($task['gid']);
        try {
            self::client()->tasks()->getTask($task['gid']);
            $this->fail('A deleted task should not be readable.');
        } catch (ApiException $e) {
            $this->assertSame(404, $e->getCode());
        }
    }

    public function testCommentAndReaction(): void
    {
        $task = $this->createTask();

        $comment = self::client()->stories()->createStoryForTask($task['gid'], ['text' => self::liveName('comment')]);
        $this->assertSame('comment_added', $comment['resource_subtype']);

        $this->requireFeature('Story reactions', fn () => self::client()->stories()->updateStory(
            $comment['gid'],
            ['reactions' => [['emoji' => "\u{1F389}", 'reacted' => true]]]
        ));
        // The update response carries only the gid, so read the story back.
        $reacted = self::client()->stories()->getStory(
            $comment['gid'],
            ['opt_fields' => 'reaction_summary.variant,reaction_summary.reacted']
        );
        $summary = array_column($reacted['reaction_summary'] ?? [], 'reacted', 'variant');
        $this->assertTrue($summary["\u{1F389}"] ?? false, 'the reaction is recorded for the current user');
    }

    public function testAttachmentUpload(): void
    {
        $task = $this->createTask();

        $attachment = self::client()->attachments()->uploadAttachmentFromContents(
            $task['gid'],
            'uploaded by the asana-client live suite',
            'live-test.txt'
        );
        $this->cleanup('attachment', fn () => self::client()->attachments()->deleteAttachment($attachment['gid']));

        $this->assertSame('live-test.txt', $attachment['name']);
    }

    public function testCustomFieldEnumOptions(): void
    {
        $field = $this->requireFeature('Custom fields', fn () => self::client()->customFields()->createCustomField([
            'workspace' => self::workspaceGid(),
            'name' => self::liveName('field'),
            'resource_subtype' => 'enum',
            'enum_options' => [['name' => 'First']],
        ]));
        $this->cleanup('custom field', fn () => self::client()->customFields()->deleteCustomField($field['gid']));

        $option = self::client()->customFields()->createEnumOption($field['gid'], ['name' => 'Second']);
        $updated = self::client()->customFields()->updateEnumOption($option['gid'], ['name' => 'Second, renamed']);

        $this->assertSame($option['gid'], $updated['gid']);
        $this->assertSame('Second, renamed', $updated['name']);
    }

    public function testPaginationAcrossPages(): void
    {
        $project = $this->createProject();
        $created = [];
        for ($i = 0; $i < 3; $i++) {
            $created[] = $this->createTask(['projects' => [$project['gid']]])['gid'];
        }

        $paginator = self::client()->tasks()->paginate('getTasksByProject', [$project['gid']], ['limit' => 2]);
        $gids = array_column($paginator->toArray(), 'gid');

        sort($gids);
        sort($created);
        $this->assertSame($created, $gids);
        $this->assertSame(2, $paginator->getPagesFetched());
    }

    public function testBatchWithMixedResults(): void
    {
        $task = $this->createTask();
        $batch = self::client()->batch()->builder();
        $batch->get('/tasks/' . $task['gid'], ['opt_fields' => 'name'], key: 'exists');
        $batch->get('/tasks/1', key: 'missing');

        $results = $batch->execute();

        $this->assertContainsOnlyInstancesOf(BatchActionResult::class, $results);
        $this->assertTrue($results['exists']->isSuccessful());
        $this->assertSame($task['name'], $results['exists']->getData()['name']);
        $this->assertFalse($results['missing']->isSuccessful());
        $this->assertNotNull($results['missing']->getErrorMessage());
    }

    public function testConcurrentAsyncRequests(): void
    {
        $tasks = [$this->createTask(), $this->createTask(), $this->createTask()];

        $promises = [];
        foreach ($tasks as $task) {
            $promises[$task['gid']] = self::client()->tasks()->async()
                ->call('getTask', $task['gid'], ['opt_fields' => 'name']);
        }
        $results = Utils::unwrap($promises);

        foreach ($tasks as $task) {
            $this->assertSame($task['name'], $results[$task['gid']]['name']);
        }
    }

    public function testEventStreamSeesAChange(): void
    {
        $task = $this->createTask();
        $stream = self::client()->events()->stream($task['gid']);

        $this->assertSame([], $stream->poll(), 'the first poll only obtains a sync token');
        $this->assertNotNull($stream->getSyncToken());

        self::client()->tasks()->updateTask($task['gid'], ['name' => self::liveName('task renamed')]);

        $events = [];
        for ($attempt = 0; $attempt < 15 && $events === []; $attempt++) {
            sleep(2);
            $events = $stream->poll();
        }
        $stream->commit();

        $this->assertNotSame([], $events, 'no event within 30 seconds of the change');
        $this->assertContains($task['gid'], array_map(fn (array $e) => $e['resource']['gid'] ?? null, $events));
    }

    public function testNotFoundIsAnApiExceptionWithTheResponseBody(): void
    {
        // A GID that never existed gives 403 rather than 404, so use a task this test has deleted.
        $task = $this->createTask();
        self::client()->tasks()->deleteTask($task['gid']);

        try {
            self::client()->tasks()->getTask($task['gid']);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(404, $e->getCode());
            $this->assertNotEmpty($e->getResponseData()['errors'][0]['message'] ?? null);
        }
    }
}
