 # Performance Improvements
 
 [← Back to Roadmap](roadmap.md)

This document outlines performance enhancements needed for the Asana Client PHP library. Each item includes detailed explanations, code examples, and validation against API specifications.

<!-- links:items:start -->
 Links to items:
 - [1. Implement request batching](#1-implement-request-batching) (Roadmap Item 13)
 - [2. Optimize HTTP client configuration](#2-optimize-http-client-configuration) (Roadmap Item 19)
 - [3. Implement asynchronous requests](#3-implement-asynchronous-requests) (Roadmap Item 24)
<!-- links:items:end -->


## ~~1. Implement request batching~~

Completed. `$client->batch()->builder()` returns a `BrightleafDigital\Batch\BatchRequest` that takes any number of actions, sends them 10 per call, and returns a `BatchActionResult` per action. See the Batch Requests section of the readme.

## ~~2. Optimize HTTP client configuration~~

Completed. `AsanaApiClient` takes its settings from `AsanaClientConfig`: connect and request timeouts, TCP keep-alive, User-Agent and default headers, raw Guzzle options, and retries of idempotent requests after 500/502/503/504 responses or connection failures, with exponential backoff. See the Client Configuration section of the readme.

## ~~3. Implement asynchronous requests~~

Completed. `AsanaApiClient::requestAsync()` (from the new `AsyncHttpClientInterface`) returns Guzzle promises with non-blocking retries, and every service exposes its methods asynchronously through `async()`, without duplicating any service class. See the Asynchronous Requests section of the readme.

