# Contributing

Thanks for taking the time to help.

* Open an issue before large changes so the direction can be agreed first.
* Every behaviour change needs a test. Concurrency-related changes need a
  test that holds the lock and shows the resulting status code.
* Keep behaviour aligned with the IETF Idempotency-Key draft
  (draft-ietf-httpapi-idempotency-key-header); explain any deviation in the
  pull request.

## Local checks

```bash
composer install
composer test      # PHPUnit
composer analyse   # PHPStan level 8 with Larastan
composer lint      # PHP_CodeSniffer, PSR-12
```

CI runs the same commands on PHP 8.2, 8.3 and 8.4 against Laravel 11 and 12.
