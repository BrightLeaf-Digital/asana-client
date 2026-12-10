<?php

namespace BrightleafDigital;

use BrightleafDigital\Api\AgentApiService;
use BrightleafDigital\Api\AllocationsApiService;
use BrightleafDigital\Api\AuditLogApiService;
use BrightleafDigital\Api\BudgetsApiService;
use BrightleafDigital\Api\RulesApiService;
use BrightleafDigital\Api\ScimApiService;
use BrightleafDigital\Api\AttachmentApiService;
use BrightleafDigital\Api\BatchApiService;
use BrightleafDigital\Api\CustomFieldApiService;
use BrightleafDigital\Api\EventsApiService;
use BrightleafDigital\Api\GoalsApiService;
use BrightleafDigital\Api\MembershipApiService;
use BrightleafDigital\Api\PortfolioMembershipsApiService;
use BrightleafDigital\Api\PortfoliosApiService;
use BrightleafDigital\Api\ProjectStatusesApiService;
use BrightleafDigital\Api\ProjectMembershipsApiService;
use BrightleafDigital\Api\ReactionsApiService;
use BrightleafDigital\Api\TeamMembershipsApiService;
use BrightleafDigital\Api\WorkspaceMembershipsApiService;
use BrightleafDigital\Api\ProjectApiService;
use BrightleafDigital\Api\ProjectTemplatesApiService;
use BrightleafDigital\Api\SectionApiService;
use BrightleafDigital\Api\StatusUpdatesApiService;
use BrightleafDigital\Api\StoriesApiService;
use BrightleafDigital\Api\TagsApiService;
use BrightleafDigital\Api\TaskApiService;
use BrightleafDigital\Api\TeamsApiService;
use BrightleafDigital\Api\TimeTrackingEntriesApiService;
use BrightleafDigital\Api\UserApiService;
use BrightleafDigital\Api\UserTaskListsApiService;
use BrightleafDigital\Api\WebhooksApiService;
use BrightleafDigital\Api\WorkspaceApiService;
use BrightleafDigital\Api\TaskTemplatesApiService;
use BrightleafDigital\Api\OrganizationExportsApiService;
use BrightleafDigital\Api\AccessRequestsApiService;
use BrightleafDigital\Api\ProjectBriefsApiService;
use BrightleafDigital\Api\GoalRelationshipsApiService;
use BrightleafDigital\Api\CustomTypesApiService;
use BrightleafDigital\Api\ExportsApiService;
use BrightleafDigital\Api\JobsApiService;
use BrightleafDigital\Api\RatesApiService;
use BrightleafDigital\Api\TimePeriodsApiService;
use BrightleafDigital\Api\TypeaheadApiService;
use BrightleafDigital\Api\CustomFieldSettingsApiService;
use BrightleafDigital\Api\OooEntriesApiService;
use BrightleafDigital\Api\ProjectPortfolioSettingsApiService;
use BrightleafDigital\Api\RolesApiService;
use BrightleafDigital\Api\TimesheetApprovalStatusesApiService;
use BrightleafDigital\Api\TimeTrackingCategoriesApiService;
use BrightleafDigital\Api\TablesApiService;
use BrightleafDigital\Api\RecordsApiService;
use BrightleafDigital\Api\NotificationsApiService;
use BrightleafDigital\Api\AiStudioApiService;
use BrightleafDigital\Auth\AsanaOAuthHandler;
use BrightleafDigital\Auth\AuthHandlerInterface;
use BrightleafDigital\Exceptions\AuthException;
use BrightleafDigital\Exceptions\TokenInvalidException;
use BrightleafDigital\Auth\TokenManager;
use BrightleafDigital\Config\AsanaClientConfig;
use BrightleafDigital\Container\ServiceContainer;
use BrightleafDigital\Http\AsanaApiClient;
use BrightleafDigital\Http\HttpClientInterface;
use BrightleafDigital\Storage\FileTokenStorage;
use BrightleafDigital\Storage\MemoryTokenStorage;
use BrightleafDigital\Storage\TokenStorageInterface;
use Exception;
use League\OAuth2\Client\Token\AccessToken;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The main client for interacting with the Asana API.
 * This class acts as a facade for all Asana API services and handles authentication and configuration.
 */
class AsanaClient implements AsanaClientInterface
{
    private ContainerInterface $container;

    /**
     * Initializes the Asana client with a dependency injection container.
     *
     * @param ContainerInterface $container
     */
    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    /**
     * Bootstraps a default AsanaClient with OAuth configuration.
     *
     * @param string|null $clientId
     * @param string|null $clientSecret
     * @param string|null $redirectUri
     * @param string|TokenStorageInterface|bool|null $tokenStorage
     * @param LoggerInterface|null $logger
     * @param string|null $salt Optional salt/password for encrypting tokens.
     * @param AsanaClientConfig|null $config HTTP client configuration (timeouts, retries, headers, Guzzle
     *                                       options). Defaults to `new AsanaClientConfig()`.
     *
     * @return AsanaClient
     */
    public static function OAuth(
        ?string $clientId = null,
        ?string $clientSecret = null,
        ?string $redirectUri = null,
        string|TokenStorageInterface|bool|null $tokenStorage = null,
        ?LoggerInterface $logger = null,
        ?string $salt = null,
        ?AsanaClientConfig $config = null
    ): self {
        $container = new ServiceContainer();
        $logger = $logger ?? new NullLogger();
        $container->set(LoggerInterface::class, $logger);
        $container->set(AsanaClientConfig::class, $config ?? new AsanaClientConfig());

        if ($tokenStorage instanceof TokenStorageInterface) {
            $container->set(TokenStorageInterface::class, $tokenStorage);
        } elseif ($tokenStorage === false) {
            $container->set(TokenStorageInterface::class, new MemoryTokenStorage());
        } else {
            $path = $tokenStorage ?? getcwd() . '/token.json';
            $container->set(TokenStorageInterface::class, new FileTokenStorage($path, $salt));
        }

        if ($clientId && $clientSecret) {
            $container->set(
                AuthHandlerInterface::class,
                new AsanaOAuthHandler($clientId, $clientSecret, (string)$redirectUri, $logger)
            );
        }

        $container->set(TokenManager::class, function ($c) {
            return new TokenManager(
                $c->get(TokenStorageInterface::class),
                $c->has(AuthHandlerInterface::class) ? $c->get(AuthHandlerInterface::class) : null,
                $c->get(LoggerInterface::class)
            );
        });

        $container->set(HttpClientInterface::class, function ($c) {
            return AsanaApiClient::fromConfig(
                [$c->get(TokenManager::class), 'getAccessTokenString'],
                $c->get(AsanaClientConfig::class),
                $c->get(LoggerInterface::class)
            );
        });

        // Register all services
        self::registerServices($container);

        return new self($container);
    }

    /**
     * Bootstraps a default AsanaClient with a Personal Access Token (PAT).
     * The token will be automatically saved to the configured storage. Storage implementations are free to
     * treat a save of an unchanged token as a no-op, so repeatedly constructing a client from the same PAT
     * need not mean repeatedly writing it (FileTokenStorage does not).
     *
     * @param string $personalAccessToken The Personal Access Token (PAT) to use for authentication.
     * @param string|TokenStorageInterface|bool|null $tokenStorage
     * @param LoggerInterface|null $logger Optional logger instance for logging.
     * @param string|null $salt Optional salt for token storage encryption.
     * @param AsanaClientConfig|null $config HTTP client configuration (timeouts, retries, headers, Guzzle options).
     *
     * @return self The configured AsanaClient instance.
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws Exception If token encryption fails while saving the token to storage
     */
    public static function withPAT(
        string $personalAccessToken,
        string|TokenStorageInterface|bool|null $tokenStorage = null,
        ?LoggerInterface $logger = null,
        ?string $salt = null,
        ?AsanaClientConfig $config = null
    ): self {
        $client = self::OAuth(null, null, null, $tokenStorage, $logger, $salt, $config);
        $tokenManager = $client->getContainer()->get(TokenManager::class);
        $tokenManager->setAccessToken(new AccessToken(['access_token' => $personalAccessToken]));
        return $client;
    }

    /**
     * Bootstraps a default AsanaClient with an existing access token.
     *
     * The token is only hydrated into the client, not written to storage: callers typically pass a token they
     * just read out of that same storage, so saving it again would be a redundant write on every request and
     * could overwrite a fresher token that another request refreshed in the meantime. Tokens the library
     * obtains itself (handleCallback(), a refresh) are still persisted, as are tokens passed to
     * setAccessToken() - use that if you do want a token written to storage immediately.
     *
     * @param string $clientId The client ID for the OAuth application.
     * @param string $clientSecret The client secret for the OAuth application.
     * @param array $token The access token to use for authentication.
     * @param string|TokenStorageInterface|bool|null $tokenStorage
     * @param LoggerInterface|null $logger Optional logger instance for logging.
     * @param string|null $salt Optional salt for token storage encryption.
     * @param AsanaClientConfig|null $config HTTP client configuration (timeouts, retries, headers, Guzzle options).
     *
     * @return self The configured AsanaClient instance.
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public static function withAccessToken(
        string $clientId,
        string $clientSecret,
        array $token,
        string|TokenStorageInterface|bool|null $tokenStorage = null,
        ?LoggerInterface $logger = null,
        ?string $salt = null,
        ?AsanaClientConfig $config = null
    ): self {
        $client = self::OAuth($clientId, $clientSecret, '', $tokenStorage, $logger, $salt, $config);
        $tokenManager = $client->getContainer()->get(TokenManager::class);
        $tokenManager->setAccessToken(new AccessToken($token), false);
        return $client;
    }

    private static function registerServices(ServiceContainer $container): void
    {
        $services = [
            AgentApiService::class,
            TaskApiService::class,
            AllocationsApiService::class,
            AuditLogApiService::class,
            BudgetsApiService::class,
            RulesApiService::class,
            ScimApiService::class,
            ProjectApiService::class,
            UserApiService::class,
            TagsApiService::class,
            SectionApiService::class,
            MembershipApiService::class,
            PortfolioMembershipsApiService::class,
            ProjectMembershipsApiService::class,
            ReactionsApiService::class,
            TeamMembershipsApiService::class,
            WorkspaceMembershipsApiService::class,
            AttachmentApiService::class,
            BatchApiService::class,
            CustomFieldApiService::class,
            EventsApiService::class,
            GoalsApiService::class,
            PortfoliosApiService::class,
            ProjectStatusesApiService::class,
            ProjectTemplatesApiService::class,
            StatusUpdatesApiService::class,
            StoriesApiService::class,
            TeamsApiService::class,
            TimeTrackingEntriesApiService::class,
            UserTaskListsApiService::class,
            WebhooksApiService::class,
            WorkspaceApiService::class,
            TaskTemplatesApiService::class,
            OrganizationExportsApiService::class,
            AccessRequestsApiService::class,
            ProjectBriefsApiService::class,
            GoalRelationshipsApiService::class,
            CustomTypesApiService::class,
            ExportsApiService::class,
            JobsApiService::class,
            RatesApiService::class,
            TimePeriodsApiService::class,
            TypeaheadApiService::class,
            CustomFieldSettingsApiService::class,
            RolesApiService::class,
            TimesheetApprovalStatusesApiService::class,
            TimeTrackingCategoriesApiService::class,
            OooEntriesApiService::class,
            ProjectPortfolioSettingsApiService::class,
            TablesApiService::class,
            RecordsApiService::class,
            NotificationsApiService::class,
            AiStudioApiService::class,
        ];

        foreach ($services as $service) {
            $container->set($service, function ($c) use ($service) {
                return new $service($c->get(HttpClientInterface::class));
            });
        }
    }

    /**
     * Returns the underlying container.
     */
    public function getContainer(): ContainerInterface
    {
        return $this->container;
    }

    // --- Service Accessors ---

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function scim(): ScimApiService
    {
        return $this->container->get(ScimApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function agents(): AgentApiService
    {
        return $this->container->get(AgentApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function tasks(): TaskApiService
    {
        return $this->container->get(TaskApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function projects(): ProjectApiService
    {
        return $this->container->get(ProjectApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function users(): UserApiService
    {
        return $this->container->get(UserApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function tags(): TagsApiService
    {
        return $this->container->get(TagsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function sections(): SectionApiService
    {
        return $this->container->get(SectionApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function memberships(): MembershipApiService
    {
        return $this->container->get(MembershipApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function allocations(): AllocationsApiService
    {
        return $this->container->get(AllocationsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function budgets(): BudgetsApiService
    {
        return $this->container->get(BudgetsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function reactions(): ReactionsApiService
    {
        return $this->container->get(ReactionsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function portfolioMemberships(): PortfolioMembershipsApiService
    {
        return $this->container->get(PortfolioMembershipsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function projectMemberships(): ProjectMembershipsApiService
    {
        return $this->container->get(ProjectMembershipsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function teamMemberships(): TeamMembershipsApiService
    {
        return $this->container->get(TeamMembershipsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function workspaceMemberships(): WorkspaceMembershipsApiService
    {
        return $this->container->get(WorkspaceMembershipsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function auditLog(): AuditLogApiService
    {
        return $this->container->get(AuditLogApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function rules(): RulesApiService
    {
        return $this->container->get(RulesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function attachments(): AttachmentApiService
    {
        return $this->container->get(AttachmentApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function batch(): BatchApiService
    {
        return $this->container->get(BatchApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function customFields(): CustomFieldApiService
    {
        return $this->container->get(CustomFieldApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function events(): EventsApiService
    {
        return $this->container->get(EventsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function goals(): GoalsApiService
    {
        return $this->container->get(GoalsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function portfolios(): PortfoliosApiService
    {
        return $this->container->get(PortfoliosApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function projectStatuses(): ProjectStatusesApiService
    {
        return $this->container->get(ProjectStatusesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function projectTemplates(): ProjectTemplatesApiService
    {
        return $this->container->get(ProjectTemplatesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function statusUpdates(): StatusUpdatesApiService
    {
        return $this->container->get(StatusUpdatesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function stories(): StoriesApiService
    {
        return $this->container->get(StoriesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function teams(): TeamsApiService
    {
        return $this->container->get(TeamsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function timeTrackingEntries(): TimeTrackingEntriesApiService
    {
        return $this->container->get(TimeTrackingEntriesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function userTaskLists(): UserTaskListsApiService
    {
        return $this->container->get(UserTaskListsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function webhooks(): WebhooksApiService
    {
        return $this->container->get(WebhooksApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function workspaces(): WorkspaceApiService
    {
        return $this->container->get(WorkspaceApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function taskTemplates(): TaskTemplatesApiService
    {
        return $this->container->get(TaskTemplatesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function organizationExports(): OrganizationExportsApiService
    {
        return $this->container->get(OrganizationExportsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function accessRequests(): AccessRequestsApiService
    {
        return $this->container->get(AccessRequestsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function projectBriefs(): ProjectBriefsApiService
    {
        return $this->container->get(ProjectBriefsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function goalRelationships(): GoalRelationshipsApiService
    {
        return $this->container->get(GoalRelationshipsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function customTypes(): CustomTypesApiService
    {
        return $this->container->get(CustomTypesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function exports(): ExportsApiService
    {
        return $this->container->get(ExportsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function jobs(): JobsApiService
    {
        return $this->container->get(JobsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function rates(): RatesApiService
    {
        return $this->container->get(RatesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function timePeriods(): TimePeriodsApiService
    {
        return $this->container->get(TimePeriodsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function typeahead(): TypeaheadApiService
    {
        return $this->container->get(TypeaheadApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function customFieldSettings(): CustomFieldSettingsApiService
    {
        return $this->container->get(CustomFieldSettingsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function roles(): RolesApiService
    {
        return $this->container->get(RolesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function timesheetApprovalStatuses(): TimesheetApprovalStatusesApiService
    {
        return $this->container->get(TimesheetApprovalStatusesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function timeTrackingCategories(): TimeTrackingCategoriesApiService
    {
        return $this->container->get(TimeTrackingCategoriesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function oooEntries(): OooEntriesApiService
    {
        return $this->container->get(OooEntriesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function projectPortfolioSettings(): ProjectPortfolioSettingsApiService
    {
        return $this->container->get(ProjectPortfolioSettingsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function tables(): TablesApiService
    {
        return $this->container->get(TablesApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function records(): RecordsApiService
    {
        return $this->container->get(RecordsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function notifications(): NotificationsApiService
    {
        return $this->container->get(NotificationsApiService::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function aiStudio(): AiStudioApiService
    {
        return $this->container->get(AiStudioApiService::class);
    }

    // --- Feature Flags ---

    /**
     * Enable an Asana feature flag sent via the Asana-Enable header on every request.
     * Required for early-access features such as AI Teammates (ai_teammate_actors).
     *
     * @param string $flag The feature flag value (e.g., 'ai_teammate_actors').
     * @return $this
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function enableFeatureFlag(string $flag): static
    {
        $this->container->get(HttpClientInterface::class)->enableFeatureFlag($flag);
        return $this;
    }

    /**
     * Disable an Asana feature flag sent via the Asana-Disable header on every request.
     *
     * Used to opt out of a deprecation whose default has already flipped on, e.g.
     * `HttpClientInterface::FLAG_INCLUDE_ASANA_CREATED_CUSTOM_TYPES` after 2027-01-13 to keep
     * bulk collections free of objects carrying Asana-created custom types.
     *
     * @param string $flag The feature flag value (e.g., 'include_asana_created_custom_types').
     * @return $this
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function disableFeatureFlag(string $flag): static
    {
        $this->container->get(HttpClientInterface::class)->disableFeatureFlag($flag);
        return $this;
    }

    // --- Authentication & Helper Methods ---

    /**
     * Generates and returns the authorization URL.
     *
     * @param array $options Optional parameters for generating the authorization URL.
     *
     * @return string The generated authorization URL.
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function getAuthorizationUrl(array $options = []): string
    {
        return $this->container->get(AuthHandlerInterface::class)->getAuthorizationUrl($options);
    }

    /**
     * Returns authorization data like URL, state, and PKCE verifier (if enabled).
     *
     * @param array $options Optional parameters for generating the authorization URL.
     * @param bool $enableState Whether to enable CSRF protection using the state parameter.
     * @param bool $enablePKCE Whether to enable PKCE for enhanced security.
     *
     * @return array ['url' => string, 'state' => string|null, 'codeVerifier' => string|null]
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws Exception If secure parameter generation (random_bytes) fails
     */
    public function getSecureAuthorizationUrl(array $options, bool $enableState = true, bool $enablePKCE = true): array
    {
        return $this->container->get(AuthHandlerInterface::class)
            ->getSecureAuthorizationUrl($options, $enableState, $enablePKCE);
    }

    /**
     * Handles the callback process to retrieve and store an access token.
     *
     * @param string $code The authorization code received from the authentication flow.
     * @param string|null $codeVerifier An optional code verifier for PKCE (Proof Key for Code Exchange).
     *
     * @return AccessToken The retrieved access token.
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws AuthException If the OAuth callback fails to obtain a token
     * @throws Exception If token encryption fails while saving the token to storage
     */
    public function handleCallback(string $code, ?string $codeVerifier = null): AccessToken
    {
        $token = $this->container->get(AuthHandlerInterface::class)->handleCallback($code, $codeVerifier);
        $this->container->get(TokenManager::class)->setAccessToken($token);
        return $token;
    }

    /**
     * Sets the access token in the token manager.
     *
     * @param AccessToken $token The access token to be set.
     *
     * @return void
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws Exception If token encryption fails while saving the token to storage
     */
    public function setAccessToken(AccessToken $token): void
    {
        $this->container->get(TokenManager::class)->setAccessToken($token);
    }

    /**
     * Retrieves the access token.
     *
     * @return AccessToken|null The access token or null if not available.
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function getAccessToken(): ?AccessToken
    {
        return $this->container->get(TokenManager::class)->getAccessToken();
    }

    /**
     * Refreshes the authentication token by delegating the operation to the TokenManager.
     *
     * @return void
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws TokenInvalidException If no token is available or the refresh fails
     * @throws Exception If token encryption fails while saving the refreshed token to storage
     */
    public function refreshToken(): void
    {
        $this->container->get(TokenManager::class)->refreshToken();
    }

    /**
     * Subscribe to token refresh events.
     *
     * @param callable $callback
     * @param string|int|null $id
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function subscribeToTokenRefresh(callable $callback, $id = null): void
    {
        $this->container->get(TokenManager::class)->subscribeToRefresh($callback, $id);
    }

    /**
     * Webhook Handshake Helpers
     */
    public function isHandshake(array $headers): bool
    {
        return isset($headers['X-Hook-Secret']) || isset($headers['x-hook-secret']);
    }

    public function handleHandshake(array $headers): string
    {
        return $headers['X-Hook-Secret'] ?? $headers['x-hook-secret'] ?? '';
    }
}
