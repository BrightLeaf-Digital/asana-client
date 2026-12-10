 # Feature Additions
 
 [← Back to Roadmap](roadmap.md)

This document outlines feature enhancements needed for the Asana Client PHP library. Each item includes detailed explanations, code examples, and validation against API specifications.

<!-- links:items:start -->
 Links to items:
 - [1. Complete Webhook support](#1-complete-webhook-support) (Roadmap Item 9)
 - [2. Implement cursor-based pagination helpers](#2-implement-cursor-based-pagination-helpers) (Roadmap Item 14)
 - [3. Create model classes for Asana resources](#3-create-model-classes-for-asana-resources) (Roadmap Item 22)
 - [4. Add event subscription management](#4-add-event-subscription-management) (Roadmap Item 23)
 - [6. Support full API coverage](#6-support-full-api-coverage) (Roadmap Item 12)
<!-- links:items:end -->


## ~~1. Complete Webhook support~~

## ~~2. Implement cursor-based pagination helpers~~

Completed. `BrightleafDigital\Pagination\Paginator` follows `next_page` offsets lazily; every service exposes it through `paginate()`. See the Pagination section of the readme.

## ~~3. Create model classes for Asana resources~~

Completed as an opt-in layer, so the services keep returning arrays (no breaking change). `BrightleafDigital\Models` holds read-only models for tasks, projects, sections, tags, users, workspaces, teams, custom fields, enum options, stories, attachments, portfolios, goals, status updates, webhooks, events and jobs, plus `ModelFactory` to pick the class by `resource_type`. See the Model Classes section of the readme.

## ~~4. Add event subscription management~~

Completed. `EventsApiService::stream()` and `workspaceStream()` return a `BrightleafDigital\Events\EventStream` that manages sync tokens, follows `has_more`, recovers from expired tokens and can listen in a loop. Webhook subscriptions were already covered by `WebhooksApiService`. See the Event Streams section of the readme.

## ~~6. Support full API coverage~~