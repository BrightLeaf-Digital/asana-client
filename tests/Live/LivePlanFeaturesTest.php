<?php

namespace BrightleafDigital\Tests\Live;

use ArrayObject;

/**
 * Round trips for features that depend on the workspace's Asana plan: portfolios, goals, time tracking categories,
 * tables and records, and workspace events. Each test skips when Asana refuses the feature (HTTP 402/403).
 */
class LivePlanFeaturesTest extends LiveTestCase
{
    public function testPortfolio(): void
    {
        $portfolios = self::client()->portfolios();
        $project = $this->createProject();

        $portfolio = $this->requireFeature('Portfolios', fn () => $portfolios->createPortfolio([
            'workspace' => self::workspaceGid(),
            'name' => self::liveName('portfolio'),
            'public' => false,
        ]));
        $gid = $portfolio['gid'];
        $this->cleanup('portfolio', fn () => $portfolios->deletePortfolio($gid));

        $this->assertSame($portfolio['name'], $portfolios->getPortfolio($gid)['name']);
        $renamed = self::liveName('portfolio renamed');
        $this->assertSame($renamed, $portfolios->updatePortfolio($gid, ['name' => $renamed])['name']);

        $portfolios->addItemToPortfolio($gid, ['item' => $project['gid']]);
        $this->assertSame([$project['gid']], array_column($portfolios->getPortfolioItems($gid), 'gid'));

        $settings = self::client()->projectPortfolioSettings();
        $forPortfolio = $settings->getProjectPortfolioSettingsForPortfolio($gid);
        $this->assertIsArray($forPortfolio);
        if ($forPortfolio !== []) {
            $this->assertSame(
                $forPortfolio[0]['gid'],
                $settings->getProjectPortfolioSetting($forPortfolio[0]['gid'])['gid']
            );
        }

        // Portfolio members are never added or removed: adding the signed-in user as a member resets their own
        // access from admin to editor, after which the portfolio can no longer be deleted through the API.
        $memberships = self::client()->portfolioMemberships()->getPortfolioMembershipsForPortfolio($gid);
        $this->assertNotSame([], $memberships);
        $this->assertSame(
            $memberships[0]['gid'],
            self::client()->portfolioMemberships()->getPortfolioMembership($memberships[0]['gid'])['gid']
        );
        $this->assertIsArray(
            self::client()->portfolioMemberships()->getPortfolioMemberships(['portfolio' => $gid])
        );

        $this->assertSame([], self::client()->customFields()->getCustomFieldSettingsForPortfolio($gid));
        $this->assertSame([], self::client()->customFieldSettings()->getCustomFieldSettingsForPortfolio($gid));

        $portfolios->removeItemFromPortfolio($gid, ['item' => $project['gid']]);
        $this->assertSame([], $portfolios->getPortfolioItems($gid));
    }

    public function testPortfolioCustomFieldAndDuplicate(): void
    {
        $portfolios = self::client()->portfolios();
        $fields = self::client()->customFields();

        $portfolio = $this->requireFeature('Portfolios', fn () => $portfolios->createPortfolio([
            'workspace' => self::workspaceGid(),
            'name' => self::liveName('portfolio'),
            'public' => false,
        ]));
        $gid = $portfolio['gid'];
        $this->cleanup('portfolio', fn () => $portfolios->deletePortfolio($gid));

        $field = $this->requireFeature('Custom fields', fn () => $fields->createCustomField([
            'workspace' => self::workspaceGid(),
            'name' => self::liveName('field'),
            'resource_subtype' => 'text',
        ]));
        $this->cleanup('custom field', fn () => $fields->deleteCustomField($field['gid']));

        $portfolios->addCustomFieldSettingForPortfolio($gid, ['custom_field' => $field['gid']]);
        $attached = array_map(
            fn (array $setting) => $setting['custom_field']['gid'],
            $fields->getCustomFieldSettingsForPortfolio($gid)
        );
        $this->assertSame([$field['gid']], $attached);
        $portfolios->removeCustomFieldSettingForPortfolio($gid, ['custom_field' => $field['gid']]);
        $this->assertSame([], $fields->getCustomFieldSettingsForPortfolio($gid));

        $job = $this->requireFeature(
            'Portfolio duplication',
            fn () => $portfolios->duplicatePortfolio($gid, ['name' => self::liveName('portfolio copy')])
        );
        $copy = $this->waitForJob($job)['new_portfolio']['gid'] ?? null;
        $this->assertNotNull($copy);
        $this->cleanup('portfolio copy', fn () => $portfolios->deletePortfolio($copy));
        $this->assertStringStartsWith(self::NAME_PREFIX, $portfolios->getPortfolio($copy)['name']);
    }

    public function testGoals(): void
    {
        $goals = self::client()->goals();
        $relationships = self::client()->goalRelationships();

        $data = $this->goalData();
        $goal = $this->requireFeature('Goals', fn () => $goals->createGoal($data + ['name' => self::liveName('goal')]));
        $this->cleanup('goal', fn () => $goals->deleteGoal($goal['gid']));
        $sub = $goals->createGoal($data + ['name' => self::liveName('sub-goal')]);
        $this->cleanup('sub-goal', fn () => $goals->deleteGoal($sub['gid']));

        $this->assertSame($goal['name'], $goals->getGoal($goal['gid'])['name']);
        $renamed = self::liveName('goal renamed');
        $this->assertSame($renamed, $goals->updateGoal($goal['gid'], ['name' => $renamed])['name']);
        $this->assertContains(
            $goal['gid'],
            array_column($goals->getGoals(['workspace' => self::workspaceGid(), 'limit' => 100]), 'gid')
        );

        $goals->createGoalMetric($goal['gid'], [
            'unit' => 'none',
            'precision' => 0,
            'initial_number_value' => 0,
            'target_number_value' => 10,
            'progress_source' => 'manual',
        ]);
        $withMetric = $goals->updateGoalMetric($goal['gid'], ['current_number_value' => 5]);
        $this->assertEquals(5, $withMetric['metric']['current_number_value']);

        // Followers are added but never removed: unfollowing is how the suite once lost sight of its own task.
        $goals->addFollowers($goal['gid'], [self::userGid()]);

        $story = $goals->createStoryForGoal($goal['gid'], ['text' => self::liveName('goal comment')]);
        $this->assertContains($story['gid'], array_column($goals->getStoriesForGoal($goal['gid']), 'gid'));

        $relationships->addSupportingRelationship($goal['gid'], ['supporting_resource' => $sub['gid']]);
        $listed = $relationships->getGoalRelationships($goal['gid']);
        $this->assertCount(1, $listed);
        $this->assertSame($listed[0]['gid'], $relationships->getGoalRelationship($listed[0]['gid'])['gid']);
        // Weight 0: a sub-goal may only contribute progress when the parent's metric is driven by its sub-goals.
        $relationships->updateGoalRelationship($listed[0]['gid'], 0.0);
        $this->assertSame([$goal['gid']], array_column($goals->getParentGoalsForGoal($sub['gid']), 'gid'));
        $relationships->removeSupportingRelationship($goal['gid'], $sub['gid']);
        $this->assertSame([], $relationships->getGoalRelationships($goal['gid']));

        $this->assertIsArray(self::client()->customFieldSettings()->getCustomFieldSettingsForGoal($goal['gid']));
    }

    /**
     * Fields every goal of this suite is created with. Skips the test when goals are not available.
     *
     * @return array<string, mixed>
     */
    private function goalData(): array
    {
        $periods = $this->requireFeature(
            'Goals',
            fn () => self::client()->timePeriods()->getTimePeriods(self::workspaceGid(), ['limit' => 1])
        );
        if ($periods === []) {
            $this->markTestSkipped('The workspace has no goal time periods.');
        }

        $data = ['workspace' => self::workspaceGid(), 'owner' => self::userGid(), 'time_period' => $periods[0]['gid']];
        // A team goal stays within the user's own team; a workspace-level goal would show for the whole company.
        return $data + (self::teamGid() !== null ? ['team' => self::teamGid()] : ['is_workspace_level' => true]);
    }

    public function testGoalCustomField(): void
    {
        $goals = self::client()->goals();
        $fields = self::client()->customFields();

        $data = $this->goalData() + ['name' => self::liveName('goal')];
        $goal = $this->requireFeature('Goals', fn () => $goals->createGoal($data));
        $this->cleanup('goal', fn () => $goals->deleteGoal($goal['gid']));

        $field = $this->requireFeature('Custom fields', fn () => $fields->createCustomField([
            'workspace' => self::workspaceGid(),
            'name' => self::liveName('field'),
            'resource_subtype' => 'text',
        ]));
        $this->cleanup('custom field', fn () => $fields->deleteCustomField($field['gid']));

        $this->requireFeature(
            'Custom fields on goals',
            fn () => $goals->addCustomFieldSettingForGoal($goal['gid'], ['custom_field' => $field['gid']])
        );
        $settings = self::client()->customFieldSettings()->getCustomFieldSettingsForGoal($goal['gid']);
        $this->assertSame([$field['gid']], array_map(fn (array $s) => $s['custom_field']['gid'], $settings));
        $goals->removeCustomFieldSettingForGoal($goal['gid'], ['custom_field' => $field['gid']]);
    }

    public function testTimeTrackingCategory(): void
    {
        $categories = self::client()->timeTrackingCategories();

        $category = $this->requireFeature('Time tracking categories', fn () => $categories->createTimeTrackingCategory([
            'workspace' => self::workspaceGid(),
            'name' => self::liveName('category'),
        ]));
        $this->cleanup('time tracking category', fn () => $categories->deleteTimeTrackingCategory($category['gid']));

        $this->assertSame($category['name'], $categories->getTimeTrackingCategory($category['gid'])['name']);
        $renamed = self::liveName('category renamed');
        $this->assertSame(
            $renamed,
            $categories->updateTimeTrackingCategory($category['gid'], ['name' => $renamed])['name']
        );
        $this->assertSame([], $categories->getTimeTrackingEntriesForCategory($category['gid']));
        $categories->deleteTimeTrackingCategory($category['gid']);
    }

    public function testTableAndRecords(): void
    {
        $tables = self::client()->tables();
        $records = self::client()->records();

        $data = ['workspace' => self::workspaceGid(), 'name' => self::liveName('table')];
        if (self::teamGid() !== null) {
            $data['team'] = self::teamGid();
        }
        $table = $this->requireFeature('Tables', fn () => $tables->createTable($data));
        $this->cleanup('table', fn () => $tables->deleteTable($table['gid']));

        $this->assertSame($table['name'], $tables->getTable($table['gid'])['name']);
        $renamed = self::liveName('table renamed');
        $this->assertSame($renamed, $tables->updateTable($table['gid'], ['name' => $renamed])['name']);
        $this->assertSame(
            [],
            self::client()->customFieldSettings()->getCustomFieldSettingsForTable($table['gid'])
        );

        $field = self::client()->customFields()->createCustomField([
            'workspace' => self::workspaceGid(),
            'name' => self::liveName('field'),
            'resource_subtype' => 'text',
        ]);
        $this->cleanup('custom field', fn () => self::client()->customFields()->deleteCustomField($field['gid']));
        $tables->addCustomFieldSettingForTable($table['gid'], ['custom_field' => $field['gid']]);
        $settings = self::client()->customFieldSettings()->getCustomFieldSettingsForTable($table['gid']);
        $this->assertSame([$field['gid']], array_map(fn (array $s) => $s['custom_field']['gid'], $settings));
        $tables->removeCustomFieldSettingForTable($table['gid'], ['custom_field' => $field['gid']]);

        $record = $records->createRecord(['table' => $table['gid'], 'name' => self::liveName('record')]);
        // Deleting a record twice answers 400 rather than 404, so only clean up when the test did not get there.
        $state = new ArrayObject(['deleted' => false]);
        $this->cleanup('record', function () use ($records, $record, $state) {
            if ($state['deleted'] === false) {
                $records->deleteRecord($record['gid']);
            }
        });
        $this->assertSame($record['name'], $records->getRecord($record['gid'])['name']);
        $recordRenamed = self::liveName('record renamed');
        $this->assertSame($recordRenamed, $records->updateRecord($record['gid'], ['name' => $recordRenamed])['name']);
        $this->assertSame([$record['gid']], array_column($records->getRecordsForTable($table['gid']), 'gid'));

        $story = self::client()->stories()->createStoryForRecord(
            $record['gid'],
            ['text' => self::liveName('record comment')]
        );
        $this->assertContains(
            $story['gid'],
            array_column(self::client()->stories()->getStoriesForRecord($record['gid']), 'gid')
        );

        $records->deleteRecord($record['gid']);
        $state['deleted'] = true;
        $this->assertSame([], $records->getRecordsForTable($table['gid']));
    }

    public function testWorkspaceEvents(): void
    {
        $stream = self::client()->events()->workspaceStream(self::workspaceGid());

        // The first poll only obtains a sync token; the second is the first real read.
        $this->requireFeature('Workspace events', fn () => $stream->poll());
        $this->assertNotNull($stream->getSyncToken());
        $this->assertIsArray($stream->poll());
        $stream->commit();
    }
}
