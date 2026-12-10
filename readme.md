# Brightleaf Digital Asana API Client for PHP

[![CI](https://github.com/Eitan-brightleaf/asana-client/actions/workflows/ci.yml/badge.svg)](https://github.com/Eitan-brightleaf/asana-client/actions/workflows/ci.yml)
[![semgrep (php)](https://github.com/Eitan-brightleaf/asana-client/actions/workflows/semgrep.yml/badge.svg)](https://github.com/Eitan-brightleaf/asana-client/actions/workflows/semgrep.yml)

A modern, maintained PHP client library for the Asana API.

## Common development commands

- Lint: `composer lint`
- Auto-fix: `composer lint:fix`
- Test: `composer test`
- Coverage (outputs to build/logs): `composer test:coverage`

## Motivation

This library was created because the official Asana PHP library is no longer maintained, is outdated, and uses a library with a known security vulnerability. After searching for alternatives, I couldn't find any third-party libraries that appeared to be actively maintained.

## Status

The library follows [semantic versioning](https://semver.org). From 1.0.0 the public API is stable: a breaking change only comes with a new major version.

### Upgrading to 1.0.0

Breaking changes since 0.2.9:

- **Enum Options**: `CustomFieldApiService::updateEnumOption()` now sends `PUT /enum_options/{enum_option_gid}`, the endpoint Asana documents, instead of a nested custom-field path that does not exist. Its `$customFieldGid` parameter was removed: call `updateEnumOption($enumOptionGid, $data)`.
- **HTTP Defaults**: `AsanaApiClient` now retries idempotent requests (GET, HEAD, OPTIONS, PUT, DELETE) after a 500, 502, 503 or 504 response or a connection failure, up to `maxRetries` times with exponential backoff; POST requests are never retried this way. It also sends a `User-Agent` header and gives up connecting after 10 seconds. Pass an `AsanaClientConfig` with `retryServerErrors: false` or `connectTimeout: 0` to restore the old behaviour. Without a `Retry-After` header, the wait before retrying a 429 now grows with each attempt (1, 2, 4... seconds) instead of always being `initialBackoff * 2^maxRetries`. Retry waits are capped at 60 seconds (`maxRetryWait`): a `Retry-After` longer than that now throws `RateLimitException` at once instead of sleeping. A request with no data moving for 120 seconds (`idleTimeout`) is now aborted instead of hanging; there is still no total timeout by default.
- **Token Storage**: `FileTokenStorage::save()` now throws a `RuntimeException` when the token file cannot be written, instead of only raising a PHP warning; custom `TokenStorageInterface` implementations should throw as well. After an automatic refresh a failed save is logged and the new token stays in use for the rest of the process, and refresh subscribers are still notified.

Earlier 0.x releases made the changes below. They matter when upgrading from a version older than 0.2.9:

- **Constructor Changes**: `AsanaClient` now requires a `Psr\Container\ContainerInterface`. Use the static factories (`withPAT`, `OAuth`, `withAccessToken`) for the simplest setup.
- **Dependency Injection**: The library now uses a service container. You can replace core components (HTTP client, Auth handler, Token storage) by providing your own container.
- **Token Management**: Direct methods like `saveToken`, `loadToken`, and `onTokenRefresh` have been removed. Use `TokenManager` (available via the container) or `subscribeToTokenRefresh()` on the client.
- **Response Constants**: `AsanaApiClient::RESPONSE_*` constants have moved to `HttpClientInterface::RESPONSE_*`.
- **Exceptions**: `AsanaApiException` has been renamed to `ApiException`.
- **Static Factories**: `withPersonalAccessToken` has been renamed to `withPAT`.
- **Token Persistence**: `withAccessToken` no longer writes the token you pass it back to storage. Callers normally pass a token they just loaded from that same storage, so the write was redundant on every request and could overwrite a fresher token refreshed by a concurrent request. Tokens the library obtains itself (`handleCallback()`, a refresh) are still saved, and so are tokens passed to `setAccessToken()` - use that if you want a token persisted immediately.
- **Webhook Handshake**: `WebhooksApiService::handleHandshake` (and `AsanaClient::handleHandshake`) signature changed to remove redundant arguments.

## OAuth Scopes

This library now supports Asana's new OAuth permission scopes. These scopes provide more granular control over what 
actions an app can perform following the principle of least privilege and should enhance user trust and so increase app 
adoption. 

### Important Notes:

- **Incomplete Rollout**: Asana has not yet introduced scopes for all API endpoints. More scopes will be added in the future and incorporated into this library.
- **Backward Compatibility**: Existing apps can continue to use the `default` scope (full access) for now, and new apps can still toggle this option on in the app settings.
- **Getting Full Access With This Library**:
  - When creating your app in Asana, request full access permissions
  - When generating an authorization URL, pass an empty array for scopes: `$authUrl = $asanaClient->getAuthorizationUrl([]);`
- **Helper `Scopes` Class**: To simplify things for developers using this library, I've created a helper `Scopes` class containing
constants with available scopes: every scope in Asana's spec except those of Asana Command (see API Coverage below).

For more information about the new OAuth scopes and implementation details, refer to [Asana's announcement](https://forum.asana.com/t/new-oauth-permission-scopes/1048556/1) and its linked documentation.

## Features

- Modern PHP implementation
- Supports both OAuth 2.0 and Personal Access Tokens (PATs)
- Easy-to-use API that follows consistent patterns
- Fixes common pain points from the official Asana library
- Actively maintained
- Includes built-in token encryption utilities (`CryptoUtils::encrypt` and `CryptoUtils::decrypt`) to help secure 
sensitive token fields during storage. **Meant to be used only in local dev environments. Please use production grade security libraries in production.**
- Includes built-in support for automatic token refreshes; subscribe with `subscribeToTokenRefresh()` to keep persisted
storage up to date.



## API Coverage

The library implements every operation in [Asana's OpenAPI spec](https://github.com/Asana/openapi), with two
exceptions:

- **Asana Command** (`/command/*`, the `command_*` scopes): not implemented while it is in early access. Its interface
  may still change and it needs a Command licence.
- **`getCustomFieldSettingsForTableLegacy`**: deprecated by Asana; `tables()->getCustomFieldSettingsForTable()`
  replaces it.

A unit test checks this against a committed list of the spec's operations, and a weekly CI job compares that list
with the latest published spec (see CONTRIBUTING.md). Highlights:

### Core Resources
- **Tasks** - Create, read, update, delete tasks and manage task relationships
- **Projects** - Manage projects, sections, and project memberships
- **Users** - Get user information, in general or per workspace, and update users' custom field values
- **Notifications** - Read the authenticated user's Inbox and mark notifications read or unread
- **Workspaces** - Access workspace information and settings
- **Tags** - Create and manage tags for organizing tasks, and list the tags on a task
- **Attachments** - Upload and manage file attachments
- **Custom Fields** - Work with custom fields and their settings
- **Sections** - Organize tasks within projects using sections
- **Memberships** - Manage project and workspace memberships

### Rich text custom fields

Text custom field values support rich text through `html_custom_fields`, a map of custom field GIDs to HTML strings.
This parameter is supported when creating or updating tasks and projects, creating subtasks or projects in a team or
workspace, and updating portfolios or goals. HTML must be valid XML wrapped in `<body></body>` tags; Asana rejects
invalid markup and non-text custom fields with HTTP 400, surfaced as `ApiException` with the API error details.
Asana synchronizes HTML and plain-text values. Existing `custom_fields` writes remain plain text, and `display_value`
is always plain text.

Read-only `html_text_value` is nullable and returned by default for task reads by GID or custom ID. Other reads require
opting in through `opt_fields`. The [announcement](https://forum.asana.com/t/new-rich-text-support-for-text-custom-fields/1158354/1)
specifies `custom_fields.html_text_value`; the current OpenAPI spec lists
`custom_field_settings.custom_field.html_text_value` for project, goal and portfolio reads instead. These paths refer
to different response locations; the client forwards the requested fields unchanged, without rewriting one to the other.
See the [rich text documentation](https://developers.asana.com/docs/rich-text) for formatting requirements.

### Advanced Features
- **Webhooks** - Set up real-time notifications for resource changes
- **Events** - Poll for events and track changes to resources
- **Teams** - Manage teams and team memberships
- **Portfolios** - Create and manage project portfolios
- **Goals** - Track organizational goals and objectives
- **Time Tracking** - Record and manage time entries on tasks
- **SCIM Directory Lists** - List users and groups with optional pagination using a service account token
- **Project Templates** - Create projects from templates
- **Batch API** - Execute multiple API requests in a single call, with a builder that splits any number of actions into calls of 10
- **Pagination** - Walk every page of any collection with `paginate()`
- **Asynchronous requests** - Run any service method concurrently through `async()`
- **Event streams** - Poll events with sync tokens, `has_more` and expired tokens handled for you
- **Model classes** - Optional typed wrappers (`Task`, `Project`, `User`...) over the response arrays
- **Configurable HTTP client** - Timeouts, retries, headers and raw Guzzle options through `AsanaClientConfig`
- **Status Updates** - Post and retrieve project status updates
- **User Task Lists** - Access "My Tasks" and personal task lists
- **Tables and Records** - Manage structured tables, their records, and comments on records
- **AI Studio** - Report credit utilization per AI Studio run and AI Studio seat allocations (`aiStudio()`)

### Quick Examples

```php
// Webhooks - Real-time notifications
$webhook = $client->webhooks()->createWebhook([
    'resource' => $projectGid,
    'target' => 'https://example.com/webhook'
]);

// Events - Poll for changes
$events = $client->events()->getEvents($resourceGid);

// Teams - Manage teams
$teams = $client->teams()->getTeams($workspaceGid);
$team = $client->teams()->createTeam(['name' => 'Engineering', 'workspace' => $workspaceGid]);

// Portfolios - Organize projects
$portfolios = $client->portfolios()->getPortfolios($workspaceGid);
$portfolio = $client->portfolios()->createPortfolio(['name' => 'Q1 Projects', 'workspace' => $workspaceGid]);

// Goals - Track objectives
$goals = $client->goals()->getGoals(['workspace' => $workspaceGid]);
$goal = $client->goals()->createGoal(['name' => 'Increase Revenue', 'workspace' => $workspaceGid]);

// Time Tracking - Log time entries
$entry = $client->timeTrackingEntries()->createTimeTrackingEntry($taskGid, [
    'entered_on' => '2026-10-01',
    'duration_minutes' => 120,
    'assignee' => $userGid,
]);

// Project Templates - Standardize workflows
$templates = $client->projectTemplates()->getProjectTemplates($workspaceGid);
$project = $client->projectTemplates()->instantiateProject($templateGid, ['name' => 'New Project']);

// Batch API - Optimize multiple requests
$responses = $client->batch()->submitBatch([
    ['method' => 'GET', 'relative_path' => '/tasks/12345'],
    ['method' => 'GET', 'relative_path' => '/projects/67890']
]);

// Status Updates - Project communication
$statusUpdate = $client->statusUpdates()->createStatusUpdate([
    'parent' => $projectGid,
    'text' => 'Project is on track',
    'status_type' => 'on_track'
]);

// User Task Lists - Personal task management
$myTasks = $client->userTaskLists()->getUserTaskList($userTaskListGid);
```

### Time entry attribution

`assignee` identifies whose time is logged; the read-only `created_by` identifies who created
the entry. Use `$entry['assignee']['gid']` for attribution in reporting, billing, and payroll.
Omitting `assignee` on creation attributes the entry to the authenticated user. To reassign an entry:

```php
$entry = $client->timeTrackingEntries()->updateTimeTrackingEntry($entryGid, ['assignee' => $userGid]);
$entries = $client->timeTrackingEntries()->getTimeTrackingEntries([
    'assignee' => $userGid,
    'workspace' => $workspaceGid,
    'entered_on_start_date' => '2026-10-01',
    'entered_on_end_date' => '2026-10-31',
    'opt_fields' => 'assignee,assignee.name,created_by,duration_minutes,entered_on',
]);
```

You may assign time to yourself, someone whose time you review, or any user if you are a domain
admin. Reviewer relationships require the Timesheets & Budgets add-on. Unauthorized assignment
returns HTTP 403 through `ApiException`. The `user` list filter remains supported as a deprecated
alias for `assignee`; passing different values for both returns HTTP 400. Workspace filtering
requires at least one date boundary. Filter by approval status with `timesheet_approval_status`.
See the [assignee announcement](https://forum.asana.com/t/new-time-tracking-entry-assignee-field/1158064).

### SCIM users and groups

SCIM requires a service account token in an Enterprise domain. Pass that token through the existing
`withPAT()` factory; ordinary personal access tokens and OAuth tokens cannot access SCIM.
Both list methods default to returning the complete SCIM envelope, including `Resources` and
pagination metadata. They perform one request per call.

```php
$directoryClient = AsanaClient::withPAT($serviceAccountToken, tokenStorage: false);
$page = $directoryClient->scim()->getUsers(['startIndex' => 1, 'count' => 100]);
$users = $page['Resources'];
if (!empty($page['nextCursor'])) {
    $nextPage = $directoryClient->scim()->getUsers(['cursor' => $page['nextCursor'], 'count' => 100]);
}
$groups = $directoryClient->scim()->getGroups(['count' => 100]);
$matchingUsers = $directoryClient->scim()->getUsers(['filter' => 'userName eq "user@example.com"']);
```

Pagination is opt-in: without `startIndex`, `count`, or `cursor`, Asana returns the full list and omits
`startIndex`, `itemsPerPage`, and `nextCursor`. `startIndex` is 1-based (values below 1 become 1);
`count` defaults to 100 and is capped at 1000. `cursor` overrides `startIndex`, and cursor responses
omit `startIndex`. `totalResults` is the total matching directory size, not the page size. Equality
filters (`userName` for users, `displayName` for groups) return matching resources without pagination.

Malformed or expired cursors return HTTP 400 with `scimType: invalidCursor`; non-integer pagination
parameters return `scimType: invalidValue`. Inspect these fields with
`$exception->getResponseData()` on `ApiException`. `RESPONSE_FULL` additionally exposes HTTP metadata;
`RESPONSE_DATA` also preserves the entire SCIM envelope because SCIM has no `data` wrapper.
See the [SCIM reference](https://developers.asana.com/docs/scim).

### Tables and records

A table holds records (rows) whose columns are the table's custom field settings. Only custom fields
that are global (published) to the workspace can be added to a table; others return HTTP 403. A table
holds at most 150 custom fields, and every record belongs to exactly one table. Record `custom_fields`
writes only accept fields already on the table.

```php
$table = $client->tables()->createTable(['workspace' => $workspaceGid, 'name' => 'Customers']);
$client->tables()->addCustomFieldSettingForTable($table['gid'], ['custom_field' => $fieldGid]);

$record = $client->records()->createRecord([
    'table' => $table['gid'],
    'name' => 'Acme Corp',
    'custom_fields' => [$fieldGid => 'Enterprise'],
    'unique_fingerprint' => 'crm-account-0061',
]);
$records = $client->records()->getRecordsForTable($table['gid'], ['sort_by' => 'created_at']);
$matches = $client->records()->searchRecords($workspaceGid, ['text' => 'Acme', 'tables.any' => $table['gid']]);
$client->stories()->createStoryForRecord($record['gid'], ['text' => 'Renewal due next month']);
```

A repeated `unique_fingerprint` within a table returns HTTP 409 instead of creating a duplicate.
Record search requires a premium plan; other users receive HTTP 402. Both surface as `ApiException`.
Tables and records can be watched through `webhooks()->createWebhook()`. The API does not yet expose
record permissions. Scopes: `tables:read|write|delete`, `records:read|write|delete`; comments use
`stories:read|write`. See the [announcement](https://forum.asana.com/t/new-tables-and-records-api/1159790).

### Notifications (Inbox)

Read the authenticated user's Asana Inbox and update read state. Only the user's own Inbox is
accessible (`me` or their own GID; anything else returns HTTP 403, service accounts included).
Read state is shared with Asana, so marking a notification read also marks it read in the Inbox.

```php
$notifications = $client->notifications()->getNotifications($workspaceGid, 'me', [
    'opt_fields' => 'story_resource_subtype,work_objects.name,story.text,is_read',
]);
$unread = array_column(array_filter($notifications, fn ($n) => !$n['is_read']), 'gid');
$result = $client->notifications()->markNotificationsRead($workspaceGid, array_slice($unread, 0, 50));
// $result['failed_gids'] lists GIDs that could not be updated
```

`markNotificationsRead()` / `markNotificationsUnread()` accept 1–50 GIDs per call. `priority_classification`
currently always returns `unclassified`; treat it as an open set. `story` is `null` for system-generated
notifications such as overdue reminders. Notifications are polling only (no webhooks or events), are not
grouped into threads, and only read state can be changed. Scopes: `notifications:read|write`. See the
[announcement](https://forum.asana.com/t/new-notifications-api/1159934).

### Custom field webhook events

Project, portfolio and table webhooks and event streams emit `custom_field` events with action `added` or
`removed` when a field is connected to or removed from the container; the event's `parent` is the container.
Filter on them with `['resource_type' => 'custom_field', 'action' => 'added']`. Webhook deliveries carry the
compact field only, so call `customFields()->getCustomField()` for the full record. Value edits on tasks still
arrive as task `changed` events. See the [announcement](https://forum.asana.com/t/new-webhook-event-types/1159912).

## Design Decisions

- When a field is required by an Asana API endpoint (such as a workspace GID), it's typically required as a method argument
- Some exceptions exist where it made more sense to let users include required fields in the data array (for example, in `createTask()` where users need to provide several fields anyway, and might use a workspace GID or project GID)
- Consistent return patterns to make working with responses predictable
- Focus on developer experience and ease of use

## Installation

```bash
composer require brightleaf-digital/asana-client
```
then use Composer's autoload:
```php
require __DIR__.'/vendor/autoload.php';
```

## Basic Usage

To get started you need an Asana app configured with a proper redirect URL. You get the client ID and secret from the app. Remember to store them securely!
Please read the [official documentation](https://developers.asana.com/docs/overview#authentication-basics) if you aren't sure how to set up an app.

### Using Personal Access Token (PAT)

```php
use BrightleafDigital\AsanaClient;

$personalAccessToken = 'your-personal-access-token';
$client = AsanaClient::withPAT($personalAccessToken);

// Get user information
$me = $client->users()->getCurrentUser();

// Create a task
$taskData = [
    'name' => 'My new task',
    'notes' => 'Task description',
    'projects' => ['12345678901234'] // Project GID
];
$task = $client->tasks()->createTask($taskData);
```

### Using OAuth 2.0

```php
use BrightleafDigital\AsanaClient;
use BrightleafDigital\Auth\Scopes;

$clientId = 'your-client-id';
$clientSecret = 'your-client-secret';
$redirectUri = 'https://your-app.com/callback';

// Bootstrap with defaults (uses an internal container and file token storage)
$client = AsanaClient::OAuth($clientId, $clientSecret, $redirectUri, __DIR__ . '/token.json');

// Request specific scopes and get URL + state + PKCE verifier
$auth = $client->getSecureAuthorizationUrl([
    Scopes::TASKS_READ,
    Scopes::PROJECTS_READ,
    Scopes::USERS_READ
]);

// Store $auth['state'] and $auth['codeVerifier'] in the session, then redirect to $auth['url']

// In your callback handler:
$code = $_GET['code'];
$pkceVerifier = $_SESSION['oauth2_pkce_verifier'] ?? null;
$client->handleCallback($code, $pkceVerifier); // Token is saved automatically via TokenManager

// Then use the client
$me = $client->users()->getCurrentUser();
```

### Token Management and Storage Options

The `handleCallback()` method returns an `AccessToken` object, which contains the token itself, its expiry, and a refresh token.

This library provides flexibility in how you manage and store tokens. By default, tokens are automatically persisted to a `token.json` file in your current working directory.

#### Built-In Token Storage

The library uses a `TokenManager` to handle the token lifecycle. When you initialize the client using a static factory method, you can specify how tokens should be stored.

1.  **Default File Storage**: If no storage is specified, it defaults to `./token.json`.
2.  **Custom File Path**: Pass a string path to use `FileTokenStorage` at that location.
3.  **In-Memory Storage**: Pass `false` to use `MemoryTokenStorage` (no disk writes).
4.  **Custom Implementation**: Pass a `TokenStorageInterface` instance.

##### **Automatic Token Refresh Support**

The library **automatically handles token refreshes**. When a token expires, the client will:
1.  Request a new token from Asana.
2.  **Automatically save** it to your configured storage (e.g., update the `token.json` file).
3.  Notify any subscribers.

```php
use BrightleafDigital\AsanaClient;

// Initialize the client (automatically loads/saves to token.json)
$asanaClient = AsanaClient::OAuth($clientId, $clientSecret, $redirectUri, __DIR__ . '/token.json', null, $salt);

// Optional: Subscribe to refresh events for additional logging or custom logic
$asanaClient->subscribeToTokenRefresh(function ($newToken) {
    // Note: You DON'T need to call save() here; the library already did it!
    echo "Token refreshed successfully!";
});

// Example API call that triggers a token refresh if the token is expired
$userInfo = $asanaClient->users()->getCurrentUser();
```

#### **Flexible Token Handling for Advanced Users**

Advanced users can bypass the built-in storage by implementing `TokenStorageInterface` or by using memory storage (`false`) combined with `subscribeToTokenRefresh()` to handle their own persistence (e.g., to a database).

```php
// Use memory storage (false) so no files are written
$client = AsanaClient::withAccessToken($clientId, $clientSecret, $tokenData, false);

// Subscribe to refresh events to keep your DB in sync
$client->subscribeToTokenRefresh(function($newToken) use ($db) {
    $db->update('users')->set(['token' => json_encode($newToken)])->execute();
});
```

### Feature Flags

Some Asana features and deprecations are gated behind request headers. The client sends
`Asana-Enable` and `Asana-Disable` on every request for the flags you register, so you set them
once on the client rather than per call.

```php
use BrightleafDigital\Http\HttpClientInterface;

// Opt in to an early-access feature (Asana-Enable)
$client->enableFeatureFlag(HttpClientInterface::FLAG_AI_TEAMMATE_ACTORS);

// Opt out of a deprecation whose default has already flipped (Asana-Disable)
$client->disableFeatureFlag(HttpClientInterface::FLAG_INCLUDE_ASANA_CREATED_CUSTOM_TYPES);
```

Both methods are chainable and accept any flag string, so a flag that ships before this library
adds a constant for it can be passed directly: `$client->enableFeatureFlag('some_new_flag')`.
Enabling and disabling are mutually exclusive per flag -- the most recent call wins.

#### Asana-created custom types

`include_asana_created_custom_types` is the flag to know about right now. Since Asana rolled out
custom types for projects and portfolios on 2026-08-18, `GET /tasks`, `GET /projects` and
`GET /portfolios` have hidden objects whose custom type was created by an Asana product (Command
tickets, Service queues, and so on). On **2027-01-13** that default flips and those objects start
appearing in bulk collections.

- To see them today: `$client->enableFeatureFlag(HttpClientInterface::FLAG_INCLUDE_ASANA_CREATED_CUSTOM_TYPES);`
- To keep them out after the flip: `$client->disableFeatureFlag(HttpClientInterface::FLAG_INCLUDE_ASANA_CREATED_CUSTOM_TYPES);`

Either way, an explicit `custom_type` filter always returns matching objects:

```php
// Only projects of one custom type
$client->projects()->getProjects('12345', null, ['custom_type' => '67890']);

// Only projects with no custom type assigned
$client->projects()->getProjects('12345', null, ['custom_type' => '']);
```

See the [Asana announcement](https://forum.asana.com/t/upcoming-enhanced-custom-type-support-for-projects-and-portfolios-plus-new-custom-type-filtering/1153530)
for the full deprecation timeline.

### Client Configuration

Timeouts, retries, headers and raw Guzzle options live in an immutable `AsanaClientConfig`, accepted by
every factory:

```php
use BrightleafDigital\Config\AsanaClientConfig;

$config = new AsanaClientConfig(
    timeout: 60,              // seconds for the whole request; 0 (the default) means no limit
    connectTimeout: 5,        // seconds to connect (default 10)
    idleTimeout: 120,         // abort after this many seconds without data moving (default 120; 0 = never)
    maxRetries: 5,            // retries after a 429, and after transient failures (default 3)
    initialBackoff: 1,        // seconds before the first retry without Retry-After; doubles each time
    maxRetryWait: 60,         // longest wait before a retry (default 60; 0 = no cap)
    retryServerErrors: true,  // retry idempotent requests on 500/502/503/504 and connection errors
    userAgent: 'my-app/1.0',
    headers: ['X-Request-Source' => 'nightly-sync'],
    httpOptions: ['proxy' => 'http://proxy.internal:3128'], // any Guzzle request option
);

$client = AsanaClient::withPAT($pat, config: $config);

// Or from an array, e.g. loaded from your own config files
$config = AsanaClientConfig::fromArray(['timeout' => 60, 'max_retries' => 5]);

// Or by modifying a copy
$config = (new AsanaClientConfig())->withTimeout(60)->withMaxRetries(5);
```

Requests with a 429 response are always retried (up to `maxRetries`), honouring `Retry-After`; when Asana asks for
a longer wait than `maxRetryWait`, the client does not sleep but throws a `RateLimitException` whose
`getRetryAfter()` is the requested wait. The total timeout defaults to none so large uploads and exports are not cut
off; `idleTimeout` stops a request that has stalled. Transient failures
(a 500, 502, 503 or 504 response, or a dropped connection) are retried only for idempotent methods (GET, HEAD,
OPTIONS, PUT, DELETE), so a POST is never sent twice. Set `retryServerErrors: false` to turn that off. Connections
use TCP keep-alive when the cURL extension is available.

A `handler` in `httpOptions` becomes the base of the client's handler stack, which makes the whole client testable
with Guzzle's `MockHandler`:

```php
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;

$mock = new MockHandler([new Response(200, [], '{"data":{"gid":"1","name":"Test"}}')]);
$client = AsanaClient::withPAT('test', false, config: new AsanaClientConfig(httpOptions: ['handler' => $mock]));
```

### Pagination

Collection endpoints return 100 items at most per request. `paginate()`, available on every service, follows the
`next_page` offsets for you and fetches pages only as you consume them. Pass the method name, the arguments that come
before `$options`, then the options:

```php
// Every task in a project
foreach ($client->tasks()->paginate('getTasksByProject', [$projectGid], ['opt_fields' => 'name']) as $task) {
    echo $task['name'], PHP_EOL;
}

// At most 500 projects of a workspace, as one array
$projects = $client->projects()->paginate('getProjects', [$workspaceGid], [], 500)->toArray();

// Page by page
foreach ($client->users()->paginate('getUsers', [$workspaceGid])->pages() as $page) {
    saveBatch($page);
}
```

The page size defaults to 100; pass `limit` in the options to change it. Each `foreach` starts again from the first
page. After stopping early, `getNextOffset()` gives the offset to pass back as the `offset` option to carry on later.
Offsets mark page boundaries, so after a `break` part-way through a page the rest of that page is skipped on resume;
iterate `pages()` when you need to resume exactly. `getNextOffset()` and `getPagesFetched()` describe the latest walk
of that `Paginator` instance, so don't rely on them while iterating one instance twice at once.
For a custom endpoint, build a `BrightleafDigital\Pagination\Paginator` directly from any callable that takes the
options and returns the full response body. Only Asana collections (a list under `data`, with `next_page`) can be
paginated; any other response, such as a single resource or the SCIM lists (which page with `startIndex`/`count`),
throws an `UnexpectedValueException` rather than yielding nothing.

### Batch Requests

`$client->batch()->builder()` collects any number of actions, sends them through Asana's batch endpoint 10 at a time
(Asana's limit), and returns one result per action:

```php
$batch = $client->batch()->builder();
$batch->get("/tasks/$taskGid", ['opt_fields' => 'name,completed'], key: 'task');
$batch->get("/projects/$projectGid", key: 'project');
$batch->post('/tasks', ['name' => 'Follow up', 'workspace' => $workspaceGid], key: 'created');
$batch->put("/tasks/$otherGid", ['completed' => true]);   // keyed 0
$batch->delete("/tasks/$oldGid");                          // keyed 1

$results = $batch->execute();

if ($results['task']->isSuccessful()) {
    echo $results['task']->getData()['name'];
}
$results['created']->throwIfFailed();  // ApiException if that action failed
```

A batch can succeed while single actions fail, so check each `BatchActionResult` (`isSuccessful()`,
`getStatusCode()`, `getErrorMessage()`). More than 10 actions are sent as several calls, one after another, so a
large batch is not atomic: if a later call fails as a whole, the earlier calls' actions have already run. That
failure, whatever its cause, is thrown as a `BatchException` (an `ApiException`) whose `getResults()`,
`getFailedKeys()` and `getUnsentKeys()` say what ran, what was in the failed call, and what was never sent.
`getCause()` is the original exception: usually an `ApiException` or `RateLimitException`, but also, for example, a
`TokenInvalidException` when the token expires between calls and cannot be refreshed. Catch `BatchException` and
inspect `getCause()` rather than catching those types directly around `execute()`. `opt_fields` and, for GET actions, `limit` and `offset` may be passed with
the other parameters as usual; the builder moves them into the action's `options`, where the batch endpoint expects
them. The low-level `createBatchRequest()` is still available.

### Asynchronous Requests

Every service method that makes one request can run asynchronously through `async()`. It takes the same arguments
and returns a Guzzle promise for the same result, so independent requests run concurrently:

```php
use GuzzleHttp\Promise\Utils;

$results = Utils::unwrap([
    'task'    => $client->tasks()->async()->getTask($taskGid, ['opt_fields' => 'name']),
    'project' => $client->projects()->async()->getProject($projectGid),
    'me'      => $client->users()->async()->getCurrentUser(),
]);
echo $results['task']['name'];

// call() does the same with the method name as a string, which PHPStan and IDEs can check
$promise = $client->tasks()->async()->call('getTask', $taskGid);
```

The service method's own code runs when you call it, and only the HTTP request is deferred. So validation errors are
thrown immediately, and file-based uploads open their file at call time and keep it open until the promise settles:
wait on every promise you create. API errors reject the promise with `ApiException` or `RateLimitException`. Retries happen inside the promise chain without blocking other requests. To cap concurrency,
use `GuzzleHttp\Promise\Each::ofLimit()`. The underlying `requestAsync()` is available on `AsanaApiClient` through
`AsyncHttpClientInterface`.

### Event Streams

`$client->events()->stream()` follows the events on a resource and takes care of sync tokens: the first poll obtains
a token, later polls return what happened since, `has_more` is followed, and an expired token is replaced (with
`wasReset()` telling you events were missed).

```php
$stream = $client->events()->stream($projectGid, $savedSyncToken);
$stream->onSyncToken(fn (string $token) => file_put_contents('sync-token.txt', $token));

// Once: process the events, then commit them
foreach ($stream->poll() as $event) {
    handle($event);
}
$stream->commit();

// Or continuously: poll every 30 seconds until the handler returns false; each poll is committed once all
// of its events were handled
$stream->listen(function (array $event) {
    echo $event['action'], ' ', $event['resource']['resource_type'], PHP_EOL;
}, intervalSeconds: 30);
```

Delivery is at least once. The token passed to `onSyncToken` (and returned by `getSyncToken()`) only moves past
events once they are committed, so a run that stops part-way, whether a handler throws or the process dies, leaves
the saved token before the unprocessed events and the next run receives them again. Handlers should therefore
tolerate duplicates. One poll follows `has_more` for at most `EventStream::MAX_PAGES_PER_POLL` (1000) pages; the
rest comes with the next poll.

`workspaceStream($workspaceGid)` does the same for workspace events (service accounts in Enterprise+ domains). For
push delivery instead of polling, use `webhooks()` together with the webhook verification helpers.

### Model Classes

Services keep returning arrays. When typed access helps, wrap them in model classes:

```php
use BrightleafDigital\Models\ModelFactory;
use BrightleafDigital\Models\Task;

$task = Task::fromArray($client->tasks()->getTask($taskGid));
$task->getName();
$task->isCompleted();
$task->getAssignee()?->getName();          // User model
$task->getDateTime('due_at');              // DateTimeImmutable|null
$task->getCustomFieldValue('Priority');    // by name or GID; EnumOption for enum fields
$task['notes'];                            // any field, through array access

// Pick the class from resource_type
$models = ModelFactory::collection($client->tasks()->getTasksByProject($projectGid));

// Straight from a paginator
foreach ($client->tasks()->paginate('getTasksByProject', [$projectGid])->models() as $task) { ... }
```

Models exist for tasks, projects, sections, tags, users, workspaces, teams, custom fields, enum options, stories,
attachments, portfolios, goals, status updates, webhooks, events and jobs; anything else becomes a generic
`AsanaResource`. Getters return `null` for fields the response did not include (see `opt_fields`). Models are
read-only. Register your own subclass with `ModelFactory::register('task', MyTask::class)`.

### Examples
More examples are available in the `examples` folder, including:
- OAuth flow setup with PKCE and state validation
- OAuth flow without additional security measures
- Using Personal Access Tokens
- Basic API usage examples
- Pagination, batch, asynchronous and model helpers (`examples/helpers.php`)
- All examples can be run directly in a browser

## Documentation Gaps

If you find something that isn't clear from either this library's documentation or the official Asana API documentation, the Asana developer forum is a valuable resource. There are often details or workarounds discussed there that aren't covered in the official documentation.

For example, creating a task in a specific section isn't documented in the API reference but can be found in forum discussions. If you discover such gaps:

1. Check the [Asana Developer Forum](https://forum.asana.com/c/developers/13)
2. Open an issue in this repository
3. Feel free to link to relevant forum or Stack Overflow posts

## 📘 Project Planning and Improvements

This library is actively developed with long-term maintainability in mind.  
For design decisions, planned features, and deferred items, see the following documentation:

- [Code Architecture Improvements](./docs/tasks/code-architecture-improvements.md)
- [Feature Additions](./docs/tasks/feature-additions.md)
- [Performance Improvements](./docs/tasks/performance-improvements.md)
- [Testing Improvements](./docs/tasks/testing-improvements.md)
- See [Task Summary & Prioritization](docs/tasks/roadmap.md) for a categorized and ranked view of all planned improvements.

Have an idea or want to help implement one of these? Open a [GitHub issue](https://github.com/Eitan-brightleaf/asana-client/issues/new) or submit a pull request.


## Contributing

Contributions are welcome! Please feel free to submit a Pull Request.
