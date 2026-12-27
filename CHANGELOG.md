# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-27

### Added

- `idempotency` route middleware implementing the `Idempotency-Key` header
  (draft-ietf-httpapi-idempotency-key-header): optional or required header,
  Structured Field String parsing, per-user / per-IP / global key scoping.
- Request fingerprinting (method, path, query, body hash) with 422 on key
  reuse for a different request; pluggable via the `Fingerprinter` contract.
- Atomic cache locks: 409 with `Retry-After` for concurrent duplicates.
- Replay of stored responses (status, allowlisted headers, body) with
  `Idempotent-Replayed: true`; configurable TTL, cache store, key length and
  maximum stored response size; 5xx responses not stored by default.
- Problem Details (`application/problem+json`) error responses.

[Unreleased]: https://github.com/thanhan92f1/laravel-idempotency/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/thanhan92f1/laravel-idempotency/releases/tag/v0.1.0
