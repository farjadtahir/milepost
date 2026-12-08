# Contributing

Thank you for helping. Bug reports with a failing test are the most useful thing you can send.

## Setup

```bash
composer install
composer check
```

`composer check` runs three things, and all three must pass before a pull request is merged:

* `composer format` runs Pint. Use `vendor/bin/pint` to fix style problems.
* `composer analyse` runs PHPStan with Larastan.
* `composer test` runs the Pest tests.

`composer bench` runs the optional throughput benchmarks.

## Pull requests

* Add or update tests for every change in behavior. A bug fix starts with a test that fails.
* Update the documentation in `docs/` and add a line to `CHANGELOG.md` under Unreleased.
* Keep a pull request to one topic.
* Do not weaken a guarantee that the docs promise: final states stay final, keyed calls stay retry safe, and tracking never breaks the work it tracks.

## Reporting a bug

Say which versions of PHP, Laravel and your database you use, what you did, what you expected and what happened. For anything that touches security, follow SECURITY.md instead of opening a public issue.
