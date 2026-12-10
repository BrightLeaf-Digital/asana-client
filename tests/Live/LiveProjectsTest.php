<?php

namespace BrightleafDigital\Tests\Live;

use BrightleafDigital\Exceptions\ApiException;

/**
 * Round trips for what hangs off a project: creation variants, memberships, custom fields, statuses, briefs,
 * templates and duplication.
 */
class LiveProjectsTest extends LiveTestCase
{
    public function testCreateInWorkspaceOrTeam(): void
    {
        $projects = self::client()->projects();
        $data = ['name' => self::liveName('project')];

        if (self::teamGid() !== null) {
            $inTeam = $projects->createProjectInTeam(self::teamGid(), $data);
            $this->cleanup('project in team', fn () => $projects->deleteProject($inTeam['gid']));
            $this->assertSame($data['name'], $inTeam['name']);
            $data['team'] = self::teamGid();
        }

        $inWorkspace = $projects->createProjectInWorkspace(self::workspaceGid(), $data);
        $this->cleanup('project in workspace', fn () => $projects->deleteProject($inWorkspace['gid']));
        $this->assertSame($data['name'], $inWorkspace['name']);
    }

    public function testCountsMembershipsAndFollowers(): void
    {
        $projects = self::client()->projects();
        $project = $this->createProject();
        $this->createTask(['projects' => [$project['gid']]]);

        $counts = $projects->getTaskCountsForProject($project['gid'], ['opt_fields' => 'num_tasks']);
        $this->assertSame(1, $counts['num_tasks']);

        $projectMemberships = self::client()->projectMemberships()->getProjectMembershipsForProject($project['gid']);
        $this->assertNotSame([], $projectMemberships);
        $one = self::client()->projectMemberships()->getProjectMembership($projectMemberships[0]['gid']);
        $this->assertSame($projectMemberships[0]['gid'], $one['gid']);

        $memberships = self::client()->memberships()->getMemberships(['parent' => $project['gid']]);
        $this->assertNotSame([], $memberships);
        $this->assertSame(
            $memberships[0]['gid'],
            self::client()->memberships()->getMembership($memberships[0]['gid'])['gid']
        );

        // The signed-in user already owns the project, so these change nothing for anyone else. Members are never
        // removed: that would take away the access the suite needs to delete the project.
        $projects->addMembersToProject($project['gid'], [self::userGid()]);
        $projects->addFollowersToProject($project['gid'], [self::userGid()]);
        $projects->removeFollowersFromProject($project['gid'], [self::userGid()]);
        $this->assertSame($project['gid'], $projects->getProject($project['gid'])['gid']);
    }

    public function testCustomFieldOnProject(): void
    {
        $fields = self::client()->customFields();
        $project = $this->createProject();

        $field = $this->requireFeature('Custom fields', fn () => $fields->createCustomField([
            'workspace' => self::workspaceGid(),
            'name' => self::liveName('field'),
            'resource_subtype' => 'enum',
            'enum_options' => [['name' => 'One'], ['name' => 'Two']],
        ]));
        $this->cleanup('custom field', fn () => $fields->deleteCustomField($field['gid']));

        $this->assertSame($field['name'], $fields->getCustomField($field['gid'])['name']);
        $renamed = self::liveName('field renamed');
        $this->assertSame($renamed, $fields->updateCustomField($field['gid'], ['name' => $renamed])['name']);

        [$one, $two] = $field['enum_options'];
        // Asana answers this request with an empty object, so read the field back to see the new order.
        $fields->reorderEnumOption(
            $field['gid'],
            ['enum_option' => $two['gid'], 'before_enum_option' => $one['gid']]
        );
        $order = array_column($fields->getCustomField($field['gid'])['enum_options'], 'gid');
        $this->assertSame([$two['gid'], $one['gid']], $order);

        self::client()->projects()->addCustomFieldToProject($project['gid'], ['custom_field' => $field['gid']]);
        $forProject = fn (array $settings) => array_map(fn (array $s) => $s['custom_field']['gid'], $settings);
        $this->assertContains(
            $field['gid'],
            $forProject($fields->getCustomFieldSettingsForProject($project['gid']))
        );
        $this->assertContains(
            $field['gid'],
            $forProject(self::client()->customFieldSettings()->getCustomFieldSettingsForProject($project['gid']))
        );
        $this->assertContains(
            $field['gid'],
            $forProject(self::client()->projects()->getCustomFieldsForProject($project['gid']))
        );

        self::client()->projects()->removeCustomFieldFromProject($project['gid'], ['custom_field' => $field['gid']]);
        $this->assertSame([], $fields->getCustomFieldSettingsForProject($project['gid']));
    }

    public function testProjectStatusAndStatusUpdate(): void
    {
        $project = $this->createProject();

        $statuses = self::client()->projectStatuses();
        $status = $statuses->createProjectStatusForProject(
            $project['gid'],
            ['text' => self::liveName('status'), 'color' => 'green']
        );
        $this->cleanup('project status', fn () => $statuses->deleteProjectStatus($status['gid']));
        $this->assertSame('green', $statuses->getProjectStatus($status['gid'])['color']);
        $this->assertContains(
            $status['gid'],
            array_column($statuses->getProjectStatusesForProject($project['gid']), 'gid')
        );
        $statuses->deleteProjectStatus($status['gid']);

        $updates = self::client()->statusUpdates();
        $update = $updates->createStatusUpdate([
            'parent' => $project['gid'],
            'title' => self::liveName('status update'),
            'text' => 'Written by the asana-client live suite.',
            'status_type' => 'on_track',
        ]);
        $this->cleanup('status update', fn () => $updates->deleteStatusUpdate($update['gid']));
        $this->assertSame('on_track', $updates->getStatusUpdate($update['gid'])['status_type']);
        $this->assertContains(
            $update['gid'],
            array_column($updates->getStatusUpdatesForObject($project['gid']), 'gid')
        );
        $updates->deleteStatusUpdate($update['gid']);
        $this->assertNotContains(
            $update['gid'],
            array_column($updates->getStatusUpdatesForObject($project['gid']), 'gid')
        );
    }

    public function testProjectBrief(): void
    {
        $briefs = self::client()->projectBriefs();
        $project = $this->createProject();

        $brief = $this->requireFeature('Project briefs', fn () => $briefs->createProjectBrief(
            $project['gid'],
            ['title' => self::liveName('brief'), 'html_text' => '<body>Written by the asana-client live suite.</body>']
        ));
        $this->cleanup('project brief', fn () => $briefs->deleteProjectBrief($brief['gid']));

        $this->assertSame($brief['gid'], $briefs->getProjectBrief($brief['gid'])['gid']);
        $retitled = self::liveName('brief retitled');
        $this->assertSame($retitled, $briefs->updateProjectBrief($brief['gid'], ['title' => $retitled])['title']);
        $briefs->deleteProjectBrief($brief['gid']);
    }

    public function testListsScopedToAProject(): void
    {
        $project = $this->createProject();
        $gid = $project['gid'];
        $client = self::client();

        $lists = [
            'task templates' => fn () => $client->taskTemplates()->getTaskTemplates($gid),
            'custom types' => fn () => $client->customTypes()->getCustomTypes($gid),
            'access requests' => fn () => $client->accessRequests()->getAccessRequests($gid),
            'budgets' => fn () => $client->budgets()->getBudgets($gid),
            'rates' => fn () => $client->rates()->getRates(['parent' => $gid]),
            'allocations' => fn () => $client->allocations()->getAllocations(['parent' => $gid]),
            'portfolio settings' => fn () => $client->projectPortfolioSettings()
                ->getProjectPortfolioSettingsForProject($gid),
            'date rollup' => fn () => $client->projects()->rollupProject($gid),
        ];

        $answered = 0;
        foreach ($lists as $what => $list) {
            try {
                $this->assertIsArray($list(), $what);
                $answered++;
            } catch (ApiException $e) {
                // Plan-gated lists are reported as refused by LiveCoverage; anything else is a real failure.
                if (!in_array($e->getCode(), [402, 403], true)) {
                    throw $e;
                }
            }
        }
        $this->assertGreaterThan(0, $answered, 'at least one project-scoped list is available on this plan');
    }

    public function testBudget(): void
    {
        $budgets = self::client()->budgets();
        $project = $this->createProject();

        $budget = $this->requireFeature('Budgets', fn () => $budgets->createBudget(['parent' => $project['gid']]));
        $this->cleanup('budget', fn () => $budgets->deleteBudget($budget['gid']));

        $this->assertSame($budget['gid'], $budgets->getBudget($budget['gid'])['gid']);
        $this->assertSame($budget['gid'], $budgets->updateBudget($budget['gid'], [])['gid']);
        $this->assertContains($budget['gid'], array_column($budgets->getBudgets($project['gid']), 'gid'));
    }

    public function testDuplicateProject(): void
    {
        $projects = self::client()->projects();
        $project = $this->createProject();

        $data = ['name' => self::liveName('project copy')];
        if (self::teamGid() !== null) {
            $data['team'] = self::teamGid();
        }
        $job = $this->waitForJob($projects->duplicateProject($project['gid'], $data));
        $copy = $job['new_project']['gid'];
        $this->cleanup('project copy', fn () => $projects->deleteProject($copy));

        $this->assertSame($data['name'], $projects->getProject($copy)['name']);
    }

    public function testProjectTemplateRoundTrip(): void
    {
        $projects = self::client()->projects();
        $templates = self::client()->projectTemplates();
        $project = $this->createProject();

        $data = ['name' => self::liveName('template'), 'public' => false];
        if (self::teamGid() !== null) {
            $data['team'] = self::teamGid();
        } else {
            $data['workspace'] = self::workspaceGid();
        }
        $job = $this->requireFeature(
            'Project templates',
            fn () => $projects->createProjectTemplateFromProject($project['gid'], $data)
        );
        $template = $this->waitForJob($job)['new_project_template']['gid'];
        $this->cleanup('project template', fn () => $templates->deleteProjectTemplate($template));

        $this->assertSame($data['name'], $templates->getProjectTemplate($template)['name']);

        $instance = ['name' => self::liveName('project from template'), 'public' => false];
        if (self::teamGid() !== null) {
            $instance['team'] = self::teamGid();
        }
        $created = $this->waitForJob($templates->instantiateProject($template, $instance))['new_project']['gid'];
        $this->cleanup('project from template', fn () => $projects->deleteProject($created));
        $this->assertSame($instance['name'], $projects->getProject($created)['name']);

        $templates->deleteProjectTemplate($template);
    }
}
