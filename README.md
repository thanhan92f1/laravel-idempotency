# laravel-idempotency

Middleware for Laravel that implements the `Idempotency-Key` HTTP request
header described in the IETF draft
[draft-ietf-httpapi-idempotency-key-header](https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/).

> Work in progress. The first release (v0.1.0) is being prepared.

Planned for v0.1: replay of stored responses, 409 for concurrent duplicates,
422 when a key is reused with a different payload, per-user or per-IP key
scoping, configurable TTL and cache store.

## License

MIT, see [LICENSE](LICENSE).
