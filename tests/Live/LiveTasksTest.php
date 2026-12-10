<?php

namespace BrightleafDigital\Tests\Live;

/**
 * Round trips for everything that hangs off a task: hierarchy, dependencies, projects, tags, followers, stories,
 * attachments, reactions, time tracking, duplication, and the sections tasks live in.
 */
class LiveTasksTest extends LiveTestCase
{
    public function testParentDependenciesAndDependents(): void
    {
        $tasks = self::client()->tasks();
        $first = $this->createTask();
        $second = $this->createTask();

        $tasks->setParentForTask($second['gid'], ['parent' => $first['gid']]);
        $this->assertContains($second['gid'], array_column($tasks->getSubtasksFromTask($first['gid']), 'gid'));
        $tasks->setParentForTask($second['gid'], ['parent' => null]);

        $tasks->setDependenciesForTask($first['gid'], ['dependencies' => [$second['gid']]]);
        $this->assertSame([$second['gid']], array_column($tasks->getDependenciesFromTask($first['gid']), 'gid'));
        $tasks->unlinkDependenciesFromTask($first['gid'], ['dependencies' => [$second['gid']]]);
        $this->assertSame([], $tasks->getDependenciesFromTask($first['gid']));

        $tasks->setDependentsForTask($first['gid'], ['dependents' => [$second['gid']]]);
        $this->assertSame([$second['gid']], array_column($tasks->getDependentsFromTask($first['gid']), 'gid'));
        $tasks->unlinkDependentsFromTask($first['gid'], ['dependents' => [$second['gid']]]);
        $this->assertSame([], $tasks->getDependentsFromTask($first['gid']));
    }

    public function testProjectsTagsFollowersAndAssignee(): void
    {
        $tasks = self::client()->tasks();
        $project = $this->createProject();
        $task = $this->createTask();

        $tasks->addProjectToTask($task['gid'], $project['gid']);
        $this->assertContains(
            $project['gid'],
            array_column(self::client()->projects()->getProjectsForTask($task['gid']), 'gid')
        );
        $tasks->removeProjectFromTask($task['gid'], $project['gid']);
        $this->assertSame([], self::client()->projects()->getProjectsForTask($task['gid']));

        $tag = self::client()->tags()->createTagInWorkspace(self::workspaceGid(), ['name' => self::liveName('tag')]);
        $this->cleanup('tag', fn () => self::client()->tags()->deleteTag($tag['gid']));
        $this->assertSame($tag['name'], self::client()->tags()->getTag($tag['gid'])['name']);
        $renamed = self::liveName('tag renamed');
        $this->assertSame($renamed, self::client()->tags()->updateTag($tag['gid'], ['name' => $renamed])['name']);

        $tasks->addTagToTask($task['gid'], $tag['gid']);
        $this->assertContains($task['gid'], array_column($tasks->getTasksByTag($tag['gid']), 'gid'));
        $this->assertContains(
            $task['gid'],
            array_column(self::client()->tags()->getTasksForTag($tag['gid']), 'gid')
        );

        // Assign first: a task with no project, no assignee and no followers is visible to nobody, the suite
        // included, so the follower must only be removed while the assignment keeps the task reachable.
        $tasks->reassignTask($task['gid'], self::userGid());
        $assigned = $tasks->getTask($task['gid'], ['opt_fields' => 'assignee']);
        $this->assertSame(self::userGid(), $assigned['assignee']['gid']);

        $followed = $tasks->addFollowersToTask($task['gid'], [self::userGid()], ['opt_fields' => 'followers']);
        $this->assertContains(self::userGid(), array_column($followed['followers'], 'gid'));
        $unfollowed = $tasks->removeFollowersFromTask($task['gid'], [self::userGid()], ['opt_fields' => 'followers']);
        $this->assertNotContains(self::userGid(), array_column($unfollowed['followers'], 'gid'));
    }

    public function testStoriesAndReactions(): void
    {
        $stories = self::client()->stories();
        $task = $this->createTask();

        $comment = $stories->createStoryForTask($task['gid'], ['text' => self::liveName('comment')]);
        $this->assertContains($comment['gid'], array_column($stories->getStoriesForTask($task['gid']), 'gid'));

        $edited = self::liveName('comment edited');
        $stories->updateStory($comment['gid'], ['text' => $edited]);
        $this->assertSame($edited, $stories->getStory($comment['gid'], ['opt_fields' => 'text'])['text']);

        $emoji = "\u{1F44D}";
        $this->requireFeature('Story reactions', fn () => $stories->updateStory(
            $comment['gid'],
            ['reactions' => [['emoji' => $emoji, 'reacted' => true]]]
        ));
        $reactions = self::client()->reactions()->getReactionsOnObject($comment['gid'], $emoji);
        $this->assertNotSame([], $reactions, 'the reaction is listed');

        $stories->deleteStory($comment['gid']);
        $this->assertNotContains($comment['gid'], array_column($stories->getStoriesForTask($task['gid']), 'gid'));
    }

    public function testAttachments(): void
    {
        $attachments = self::client()->attachments();
        $task = $this->createTask();

        $file = tempnam(sys_get_temp_dir(), 'asana-live');
        file_put_contents($file, 'uploaded from a file by the asana-client live suite');
        try {
            $attachment = $attachments->uploadAttachment($task['gid'], $file);
        } finally {
            unlink($file);
        }
        $this->cleanup('attachment', fn () => $attachments->deleteAttachment($attachment['gid']));

        $this->assertSame($attachment['gid'], $attachments->getAttachment($attachment['gid'])['gid']);
        $this->assertContains(
            $attachment['gid'],
            array_column($attachments->getAttachmentsForObject($task['gid']), 'gid')
        );

        $attachments->deleteAttachment($attachment['gid']);
        $this->assertSame([], $attachments->getAttachmentsForObject($task['gid']));
    }

    public function testDuplicateTask(): void
    {
        $task = $this->createTask();

        $job = self::client()->tasks()->duplicateTask(
            $task['gid'],
            ['name' => self::liveName('task copy'), 'include' => 'notes']
        );
        $job = $this->waitForJob($job);
        $copy = $job['new_task']['gid'];
        $this->cleanup('task copy', fn () => self::client()->tasks()->deleteTask($copy));

        $this->assertNotSame($task['gid'], $copy);
        $this->assertStringStartsWith(self::NAME_PREFIX, self::client()->tasks()->getTask($copy)['name']);
    }

    public function testSections(): void
    {
        $sections = self::client()->sections();
        $project = $this->createProject();
        $task = $this->createTask(['projects' => [$project['gid']]]);

        $first = $sections->createSectionForProject($project['gid'], ['name' => self::liveName('section one')]);
        $second = $sections->createSectionForProject($project['gid'], ['name' => self::liveName('section two')]);
        // No clean-up of their own: sections are deleted with the project.

        $this->assertSame($first['name'], $sections->getSection($first['gid'])['name']);
        $renamed = self::liveName('section renamed');
        $this->assertSame($renamed, $sections->updateSection($first['gid'], ['name' => $renamed])['name']);

        $sections->insertSectionForProject(
            $project['gid'],
            ['section' => $second['gid'], 'before_section' => $first['gid']]
        );
        $order = array_column($sections->getSectionsForProject($project['gid']), 'gid');
        $this->assertLessThan(array_search($first['gid'], $order), array_search($second['gid'], $order));

        $sections->addTaskToSection($first['gid'], ['task' => $task['gid']]);
        $this->assertSame(
            [$task['gid']],
            array_column(self::client()->tasks()->getTasksBySection($first['gid']), 'gid')
        );

        // A section must be empty to be deleted, so move the task out first.
        $sections->addTaskToSection($second['gid'], ['task' => $task['gid']]);
        $sections->deleteSection($first['gid']);
        $this->assertNotContains($first['gid'], array_column($sections->getSectionsForProject($project['gid']), 'gid'));
    }

    public function testTimeTrackingEntries(): void
    {
        $entries = self::client()->timeTrackingEntries();
        $task = $this->createTask();

        $entry = $this->requireFeature('Time tracking', fn () => $entries->createTimeTrackingEntry(
            $task['gid'],
            ['duration_minutes' => 5, 'entered_on' => date('Y-m-d')]
        ));
        // No clean-up of its own: the entry is deleted below, and with its task if the test stops before that.

        $this->assertSame(5, $entries->getTimeTrackingEntry($entry['gid'])['duration_minutes']);
        $this->assertSame(
            10,
            $entries->updateTimeTrackingEntry($entry['gid'], ['duration_minutes' => 10])['duration_minutes']
        );
        $this->assertContains(
            $entry['gid'],
            array_column($entries->getTimeTrackingEntriesForTask($task['gid']), 'gid')
        );

        $entries->deleteTimeTrackingEntry($entry['gid']);
        $this->assertSame([], $entries->getTimeTrackingEntriesForTask($task['gid']));
    }

    public function testOverdueAndRollup(): void
    {
        $task = $this->createTask(['due_on' => date('Y-m-d', strtotime('-2 days')), 'assignee' => self::userGid()]);

        $overdue = $this->requireFeature(
            'Task search',
            fn () => self::client()->tasks()->getOverdueTasks(self::workspaceGid(), [self::userGid()])
        );
        $this->assertIsArray($overdue);

        $rollup = $this->requireFeature('Date rollup', fn () => self::client()->tasks()->rollupTask($task['gid']));
        $this->assertIsArray($rollup);
    }
}
