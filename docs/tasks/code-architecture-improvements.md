 # Code Architecture Improvements
 
 [← Back to Roadmap](roadmap.md)

This document outlines architectural enhancements needed for the Asana Client PHP library. Each item includes detailed explanations, code examples, and validation against API specifications.

<!-- links:items:start -->
 Links to items:
 - [1. Implement interfaces for all major components](#1-implement-interfaces-for-all-major-components) (Roadmap Item 10)
 - [2. Separate configuration from implementation](#2-separate-configuration-from-implementation) (Roadmap Item 18)
 - [3. Implement proper service container/dependency injection](#3-implement-proper-service-containerdependency-injection) (Roadmap Item 11)
<!-- links:items:end -->

## ~~1. Implement interfaces for all major components~~

## ~~2. Separate configuration from implementation~~

Completed. `BrightleafDigital\Config\AsanaClientConfig` holds every HTTP client setting; the `OAuth()`, `withPAT()` and `withAccessToken()` factories accept it and register it in the container. See the Client Configuration section of the readme.

## ~~3. Implement proper service container/dependency injection~~
