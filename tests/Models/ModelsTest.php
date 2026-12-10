<?php

namespace BrightleafDigital\Tests\Models;

use BrightleafDigital\Models\AsanaResource;
use BrightleafDigital\Models\Attachment;
use BrightleafDigital\Models\CustomField;
use BrightleafDigital\Models\EnumOption;
use BrightleafDigital\Models\Event;
use BrightleafDigital\Models\Goal;
use BrightleafDigital\Models\Job;
use BrightleafDigital\Models\ModelFactory;
use BrightleafDigital\Models\Portfolio;
use BrightleafDigital\Models\Project;
use BrightleafDigital\Models\Section;
use BrightleafDigital\Models\StatusUpdate;
use BrightleafDigital\Models\Story;
use BrightleafDigital\Models\Tag;
use BrightleafDigital\Models\Task;
use BrightleafDigital\Models\Team;
use BrightleafDigital\Models\User;
use BrightleafDigital\Models\Webhook;
use BrightleafDigital\Models\Workspace;
use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

class ModelsTest extends TestCase
{
    protected function tearDown(): void
    {
        ModelFactory::reset();
    }

    private static function taskData(): array
    {
        return [
            'gid' => '100',
            'resource_type' => 'task',
            'resource_subtype' => 'default_task',
            'name' => 'Write docs',
            'notes' => 'All of them',
            'completed' => false,
            'due_on' => '2026-12-31',
            'created_at' => '2026-12-01T10:00:00.000Z',
            'num_subtasks' => 2,
            'actual_time_minutes' => 90,
            'assignee' => ['gid' => '1', 'resource_type' => 'user', 'name' => 'Ada'],
            'parent' => null,
            'projects' => [['gid' => '10', 'resource_type' => 'project', 'name' => 'Docs']],
            'tags' => [['gid' => '20', 'name' => 'urgent']],
            'workspace' => ['gid' => '5', 'resource_type' => 'workspace', 'name' => 'Acme'],
            'memberships' => [['project' => ['gid' => '10'], 'section' => ['gid' => '11', 'name' => 'Todo']]],
            'custom_fields' => [
                [
                    'gid' => '300', 'name' => 'Priority', 'resource_subtype' => 'enum',
                    'enum_value' => ['gid' => '301', 'name' => 'High', 'color' => 'red'],
                    'display_value' => 'High',
                ],
                ['gid' => '310', 'name' => 'Estimate', 'resource_subtype' => 'number', 'number_value' => 3.5],
                ['gid' => '320', 'name' => 'Note', 'type' => 'text', 'text_value' => 'hi'],
                ['gid' => '330', 'name' => 'Due', 'resource_subtype' => 'date',
                    'date_value' => ['date' => '2026-12-24', 'date_time' => null]],
                ['gid' => '340', 'name' => 'Owners', 'resource_subtype' => 'people',
                    'people_value' => [['gid' => '1', 'name' => 'Ada']]],
                ['gid' => '350', 'name' => 'Tags', 'resource_subtype' => 'multi_enum',
                    'multi_enum_values' => [['gid' => '351', 'name' => 'A'], ['gid' => '352', 'name' => 'B']]],
                ['gid' => '360', 'name' => 'Empty', 'resource_subtype' => 'text', 'text_value' => null],
                ['gid' => '370', 'name' => 'Links', 'resource_subtype' => 'reference',
                    'reference_value' => [['gid' => '9', 'resource_type' => 'task', 'name' => 'Linked']]],
                ['gid' => '380', 'name' => 'Odd', 'resource_subtype' => 'something_new', 'display_value' => 'x'],
            ],
        ];
    }

    public function testTaskGetters(): void
    {
        $task = Task::fromArray(self::taskData());

        $this->assertSame('100', $task->getGid());
        $this->assertSame('task', $task->getResourceType());
        $this->assertSame('Write docs', $task->getName());
        $this->assertSame('All of them', $task->getNotes());
        $this->assertFalse($task->isCompleted());
        $this->assertFalse($task->isMilestone());
        $this->assertSame('2026-12-31', $task->getDueOn());
        $this->assertNull($task->getDueAt());
        $this->assertSame(2, $task->getNumSubtasks());
        $this->assertSame(90.0, $task->getActualTimeMinutes());
        $this->assertNull($task->getParent());
        $this->assertNull($task->getCompletedBy(), 'absent fields give null');

        $this->assertInstanceOf(User::class, $task->getAssignee());
        $this->assertSame('Ada', $task->getAssignee()->getName());
        $this->assertInstanceOf(Workspace::class, $task->getWorkspace());
        $this->assertContainsOnlyInstancesOf(Project::class, $task->getProjects());
        $this->assertSame('Docs', $task->getProjects()[0]->getName());
        $tags = $task->getTags();
        $this->assertInstanceOf(Tag::class, $tags[0], 'class comes from the field even without resource_type');
        $this->assertSame([], $task->getFollowers());
        $this->assertSame('Todo', $task->getMemberships()[0]['section']['name']);

        $created = $task->getDateTime('created_at');
        $this->assertInstanceOf(DateTimeImmutable::class, $created);
        $this->assertSame('2026-12-01', $created->format('Y-m-d'));
        $this->assertNull($task->getDateTime('due_at'));
    }

    public function testCustomFieldValues(): void
    {
        $task = Task::fromArray(self::taskData());

        $priority = $task->getCustomFieldValue('Priority');
        $this->assertInstanceOf(EnumOption::class, $priority);
        $this->assertSame('High', $priority->getName());
        $this->assertSame('red', $priority->getColor());

        $this->assertSame(3.5, $task->getCustomFieldValue('310'), 'lookup by gid');
        $this->assertSame('hi', $task->getCustomFieldValue('Note'), 'falls back to deprecated type');
        $this->assertSame('2026-12-24', $task->getCustomFieldValue('Due'));
        $this->assertSame('Ada', $task->getCustomFieldValue('Owners')[0]->getName());
        $this->assertSame(['A', 'B'], array_map(
            fn (EnumOption $o) => $o->getName(),
            $task->getCustomFieldValue('Tags')
        ));
        $this->assertNull($task->getCustomFieldValue('Empty'));
        $this->assertInstanceOf(Task::class, $task->getCustomFieldValue('Links')[0]);
        $this->assertSame('x', $task->getCustomFieldValue('Odd'));
        $this->assertNull($task->getCustomFieldValue('Missing'));

        $field = $task->getCustomField('Priority');
        $this->assertInstanceOf(CustomField::class, $field);
        $this->assertSame('enum', $field->getSubtype());
        $this->assertSame('High', $field->getDisplayValue());
    }

    public function testDateTimeCustomFieldPrefersDateTime(): void
    {
        $field = CustomField::fromArray([
            'resource_subtype' => 'date',
            'date_value' => ['date' => '2026-12-24', 'date_time' => '2026-12-24T09:00:00.000Z'],
        ]);

        $this->assertSame('2026-12-24T09:00:00.000Z', $field->getValue());
    }

    public function testCustomFieldMatchesGidBeforeName(): void
    {
        $task = Task::fromArray(['custom_fields' => [
            ['gid' => '1', 'name' => '2', 'resource_subtype' => 'text', 'text_value' => 'by name'],
            ['gid' => '2', 'name' => 'x', 'resource_subtype' => 'text', 'text_value' => 'by gid'],
        ]]);

        $this->assertSame('by gid', $task->getCustomFieldValue('2'));
    }

    public function testFromArrayUnwrapsResponseBodies(): void
    {
        $task = Task::fromArray(['data' => ['gid' => '1', 'name' => 'Wrapped']]);

        $this->assertSame('Wrapped', $task->getName());
    }

    public function testArrayAccessAndSerialization(): void
    {
        $task = Task::fromArray(self::taskData());

        $this->assertSame('Write docs', $task['name']);
        $this->assertTrue(isset($task['name']));
        $this->assertFalse(isset($task['parent']), 'null values are not set');
        $this->assertTrue($task->has('parent'));
        $this->assertNull($task['nope']);
        $this->assertSame('fallback', $task->get('nope', 'fallback'));
        $this->assertSame(self::taskData(), $task->toArray());
        $this->assertSame(json_encode(self::taskData()), json_encode($task));
    }

    public function testModelsAreReadOnly(): void
    {
        $task = Task::fromArray(['name' => 'x']);

        $this->expectException(LogicException::class);
        $task['name'] = 'y';
    }

    public function testModelsCannotBeUnset(): void
    {
        $task = Task::fromArray(['name' => 'x']);

        $this->expectException(LogicException::class);
        unset($task['name']);
    }

    /**
     * @return array<string, array{string, class-string<AsanaResource>}>
     */
    public static function resourceTypeProvider(): array
    {
        return [
            'attachment' => ['attachment', Attachment::class],
            'custom_field' => ['custom_field', CustomField::class],
            'enum_option' => ['enum_option', EnumOption::class],
            'goal' => ['goal', Goal::class],
            'job' => ['job', Job::class],
            'portfolio' => ['portfolio', Portfolio::class],
            'project' => ['project', Project::class],
            'section' => ['section', Section::class],
            'status_update' => ['status_update', StatusUpdate::class],
            'story' => ['story', Story::class],
            'tag' => ['tag', Tag::class],
            'task' => ['task', Task::class],
            'team' => ['team', Team::class],
            'user' => ['user', User::class],
            'webhook' => ['webhook', Webhook::class],
            'workspace' => ['workspace', Workspace::class],
            'unknown' => ['brand_new_type', AsanaResource::class],
        ];
    }

    /**
     * @param class-string<AsanaResource> $class
     */
    #[DataProvider('resourceTypeProvider')]
    public function testFactoryPicksClassByResourceType(string $type, string $class): void
    {
        $model = ModelFactory::make(['gid' => '1', 'resource_type' => $type]);

        $this->assertSame($class, get_class($model));
    }

    public function testFactoryWithoutResourceType(): void
    {
        $this->assertSame(AsanaResource::class, get_class(ModelFactory::make(['gid' => '1'])));
    }

    public function testFactoryCollectionAcceptsListsAndBodies(): void
    {
        $items = [['gid' => '1', 'resource_type' => 'task'], ['gid' => '2', 'resource_type' => 'project'], 'junk'];

        $models = ModelFactory::collection($items);
        $this->assertCount(2, $models);
        $this->assertInstanceOf(Task::class, $models[0]);
        $this->assertInstanceOf(Project::class, $models[1]);

        $this->assertCount(2, ModelFactory::collection(['data' => $items, 'next_page' => null]));
        $this->assertInstanceOf(Task::class, ModelFactory::make(['data' => $items[0]]));
    }

    public function testFactoryRegistration(): void
    {
        $customClass = get_class(new class ([]) extends Task {
        });
        ModelFactory::register('task', $customClass);
        $this->assertInstanceOf($customClass, ModelFactory::make(['resource_type' => 'task']));

        ModelFactory::reset();
        $this->assertSame(Task::class, ModelFactory::classFor('task'));
    }

    public function testFactoryRegistrationRejectsOtherClasses(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ModelFactory::register('task', stdClass::class);
    }

    public function testCollection(): void
    {
        $users = User::collection([['gid' => '1', 'name' => 'A'], ['gid' => '2', 'name' => 'B'], null]);

        $this->assertCount(2, $users);
        $this->assertContainsOnlyInstancesOf(User::class, $users);
    }

    public function testOtherModels(): void
    {
        $project = Project::fromArray([
            'archived' => true, 'color' => 'light-green', 'owner' => ['gid' => '1', 'name' => 'Ada'],
            'team' => ['gid' => '2', 'name' => 'Core'], 'members' => [['gid' => '1']],
            'current_status_update' => ['gid' => '3', 'title' => 'Fine'], 'default_view' => 'board',
        ]);
        $this->assertTrue($project->isArchived());
        $this->assertSame('Ada', $project->getOwner()->getName());
        $this->assertInstanceOf(Team::class, $project->getTeam());
        $this->assertSame('Fine', $project->getCurrentStatusUpdate()->getTitle());
        $this->assertSame('board', $project->getDefaultView());

        $user = User::fromArray(['email' => 'a@example.test', 'photo' => ['image_60x60' => 'https://p/60']]);
        $this->assertSame('a@example.test', $user->getEmail());
        $this->assertSame('https://p/60', $user->getPhotoUrl('image_60x60'));
        $this->assertNull($user->getPhotoUrl());

        $workspace = Workspace::fromArray(['is_organization' => true, 'email_domains' => ['example.test', 7]]);
        $this->assertTrue($workspace->isOrganization());
        $this->assertSame(['example.test'], $workspace->getEmailDomains());

        $section = Section::fromArray(['project' => ['gid' => '1', 'name' => 'P']]);
        $this->assertSame('P', $section->getProject()->getName());

        $story = Story::fromArray(['type' => 'comment', 'text' => 'hi', 'created_by' => ['name' => 'Ada']]);
        $this->assertTrue($story->isComment());
        $this->assertSame('Ada', $story->getCreatedBy()->getName());
        $this->assertFalse(Story::fromArray(['type' => 'system'])->isComment());

        $attachment = Attachment::fromArray([
            'size' => '2048', 'host' => 'asana', 'parent' => ['gid' => '1', 'resource_type' => 'task'],
        ]);
        $this->assertSame(2048, $attachment->getSize());
        $this->assertInstanceOf(Task::class, $attachment->getParent());

        $webhook = Webhook::fromArray([
            'active' => true, 'target' => 'https://hook.test',
            'resource' => ['gid' => '1', 'resource_type' => 'project'],
        ]);
        $this->assertTrue($webhook->isActive());
        $this->assertInstanceOf(Project::class, $webhook->getResource());

        $event = Event::fromArray([
            'action' => 'changed', 'user' => ['gid' => '1'],
            'resource' => ['gid' => '2', 'resource_type' => 'task'], 'change' => ['field' => 'name'],
        ]);
        $this->assertSame('changed', $event->getAction());
        $this->assertInstanceOf(User::class, $event->getUser());
        $this->assertInstanceOf(Task::class, $event->getResource());
        $this->assertSame(['field' => 'name'], $event->getChange());
        $this->assertNull($event->getGid());

        $job = Job::fromArray(['status' => 'succeeded', 'new_project' => ['gid' => '5']]);
        $this->assertTrue($job->isFinished());
        $this->assertSame('5', $job->getNewProject()->getGid());
        $this->assertFalse(Job::fromArray(['status' => 'in_progress'])->isFinished());

        $goal = Goal::fromArray([
            'status' => 'green',
            'time_period' => ['gid' => '1', 'resource_type' => 'time_period'],
        ]);
        $this->assertSame('green', $goal->getStatus());
        $this->assertSame(AsanaResource::class, get_class($goal->getTimePeriod()));

        $update = StatusUpdate::fromArray(['status_type' => 'on_track', 'parent' => ['resource_type' => 'goal']]);
        $this->assertSame('on_track', $update->getStatusType());
        $this->assertInstanceOf(Goal::class, $update->getParent());

        $portfolio = Portfolio::fromArray(['members' => [['gid' => '1'], ['gid' => '2']]]);
        $this->assertCount(2, $portfolio->getMembers());
    }

    public function testInvalidDateGivesNull(): void
    {
        $this->assertNull(Task::fromArray(['due_on' => 'not a date'])->getDateTime('due_on'));
    }
}
