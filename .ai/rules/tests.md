---
paths:
    - 'tests/**'
---

# Tests

## Test our rules, not Saloon's

A test covers behaviour the SDK owns: the endpoint and body a request sends, how a DTO reads the wire, which category an error code maps to, how polling and retries pace themselves. Saloon's own sending, Laravel's container and PHP's type checks get no test.

## One behaviour, one test

Before adding a test, grep for one that already covers the behaviour. Tests that differ only in their arrangement become one test with a dataset.

## Shared setup lives in tests/Pest.php

A helper two test files use lives in `tests/Pest.php` or `tests/Support/`, not copied into each file. A fixture builder for a wire resource lives in `tests/Support/` and has a row in `FixtureSchemaConformanceTest`, so the spec proves the fixture. A constant two files need is declared once.

## A test must be able to fail

Arrange nothing the code under test is meant to do. Break the line the test is about and the test goes red.

## Assert the thing the test is about

Assert the record the test is about: its id, the field the code read, the body the request sent. A count (`toHaveCount(1)`) passes when the wrong row comes back, so it is never the only assertion. A test that compares a constant with its own literal proves nothing; compare it with the spec.

## Two of each row in a list

A test of a list endpoint fakes at least two rows that differ, and asserts each one's id in order. One row cannot show a reader that returns the first row twice or drops the rest.

## Delete what nothing calls

A test helper, fixture builder or dataset no test calls is deleted with the test that used it.
