---
paths:
    - 'src/**'
---

# Source

## One rule, one place

A wire rule, a mapping or a default is written once, and every other site calls it. The error codes the API sends are one generated list; a clamp is one constant.

## Code earns its place

Every class, method and parameter has a reader and owns behaviour its caller couldn't write in a line. A value object that only carries data between steps makes the code harder to read. Inline a wrapper that only passes through, a helper that serves one call site, and an override that only calls its parent.

## Delete what nothing reads

A constant, parameter, method, class or default that no caller reads is deleted, not kept for later. A constructor default kept so an old positional call still works is one of these: the parameter is required and every construction site passes it.

## Read what the server sent

When the server sends a fact, the DTO reads that field instead of working it out again. A status, a count, a URL or a retry hint comes from the wire, not from other fields. A field the spec always sends is typed without `null`. If the server leaves it out, it reads as the type's empty value; the call does not fail.

## Every line reads once

A reader understands each line on one read. One callback per line; name intent instead of arithmetic tricks; prefer `=== null` checks that state the wire rule. A choice between cases is `match ($value)` or plain `if` statements, never `match (true)`. A sort gets a named comparator method, one `if` per ordering rule, not an inline closure of spaceship operators.

## Siblings do it one way

Requests, resources and DTOs for different endpoints do the same job the same way: a request names its endpoint and hydrates its DTO, a resource sends through `sendFor()`, a DTO reads the wire through `fromJsonApi()` or `fromArray()`.

## Handle the states that can happen

Checks, catches and fallbacks exist only for a state the server or the caller can produce: a missing optional field, a hostile retry hint, an expired presigned URL.

## The public API is a contract

Every public class, method, constructor parameter and property is used by callers outside this repo. Removing, renaming, finalizing or narrowing one is a breaking change: it needs `feat!` and a major-version note, never `refactor:`.
