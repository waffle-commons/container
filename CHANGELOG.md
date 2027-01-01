# Changelog — waffle-commons/container

All notable changes to this component are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
Released in lockstep with the Waffle Commons umbrella tag.

## [Unreleased]

### Security
- S-B1-02 (MEDIUM, queue).
- S-B1-07 (LOW, queue).
- S-B1-08 (LOW, queue).
- S-W1-02 (MEDIUM, container).
- S-A03-04 (LOW, container).
- Second audit, S-A03-01 (MEDIUM, skeleton).

### Fixed
- `Container::reset()` carries `#[\Override]`, and a reflection test holds every container class to it (M-kernel-01).
- `Container::CORE_SERVICES` is a typed `array` constant (M-kernel-02).
- `Autowire::load()` returns `object`, the only thing autowiring builds (M-kernel-04, Autowire part).
- Autowiring passes constructor arguments by name and leaves defaulted parameters to PHP, so no `mixed` value travels through it; a non-object entry for a class-typed parameter now throws `ContainerException` instead of a `TypeError` (M-kernel-03, container part).

### Deprecated
- `Container::classDefinitions()` and `Container::memoise()`, which only the compiled container calls: it is retired (2026-12-28). Both are removed in 1.0.0-RC1.

### Changed
- **The 0.1.0-beta8 container contract (FRZ-01).** `Container::get()` returns `object`, as `ContainerInterface::get()` now declares, and refuses a factory or definition that yields anything else (a string, `null`) with a `ContainerException`, every time it is asked for; `memoise()` still hands such a result back to a compiled container (D-074). A container compiled by 0.1.0-beta7 no longer loads: stop compiling it, and delete the file.
- `Container` implements `LockableContainerInterface` and `CompilableContainerInterface` directly (D-076, D-077): `lock()` is idempotent and `reset()` never unlocks it, and the new `classDefinitions()` returns the class-name definitions, by id, for the AOT compiler. `set()` takes `object|string`, a class name to autowire, a Closure factory or an instance (`@param object|class-string`, D-075).
- **Breaking:** requires PHP `^8.5.14` (was `^8.5`), the security release of December 2026.
- CI: TruffleHog v3.100.1 (pinned with its `version:` input), igor-php 0.11.0 (pinned for every step of the igor job), Composer 2.11.2 and the Codecov CLI v11.3.2, each a fixed release.
- Development dependencies: PHPUnit 12.5.45, psalm 6.21.4, igor-php `^0.11.0` and mago `^1.61`. `phpunit.xml` drops `cacheResult`, the PHPUnit 12.5 default.
- `composer igor` runs `scripts/igor-pinned.sh`: igor-php 0.11.0, the release pinned there, kept in `vendor/` after its first download.
- `composer mago` runs `scripts/mago-pinned.sh`: Mago 1.61.0, the release pinned there, checked against its SHA-256 before it runs, kept in `vendor/` after its first download.
- `igor.json`: `Psr\` is back among the safe namespaces, which igor's own defaults include.

## [0.1.0-beta7] — 2026-11

**Theme: one instance per service in AOT mode (CARRY-06).**

### Added
- `Container::memoise(string $id, Closure $build)` returns the instance the container holds for an id, building it with `$build` the first time, under the same circular-dependency guard as `get()`, which now builds through it. A compiled container (AOT, RFC-019) memoises the services it wires statically through it. Whichever path resolves an id first, the runtime and the compiled container then share one instance, and `reset()` covers it once. It memoises instances, not definitions, so it still works after `lock()`, but only for an id the container can resolve. An unknown id throws `NotFoundException`, as `get()` does, so `memoise()` cannot add a service after `lock()` (CARRY-06).

## [0.1.0-beta6] — 2026-09

**Theme: documentation.**

### Documentation
- The README now links into the central Diátaxis documentation tree (DOC-02).

## [0.1.0-beta5] — 2026-07-08

**Theme: sealed autowiring & complexity guard.**

### Changed
- `Autowire` is now `final` — sealing the reflection-based autowiring helper against subclassing and keeping the PSR-11 container surface closed (FINAL-04).
- Enabled the `cyclomatic-complexity` lint rule (`threshold = 50`) in [`mago.toml`](./mago.toml), ratcheting in a per-method complexity ceiling enforced on every CI run.

## [0.1.0-beta4] — 2026-06-13

**Theme: worker-mode diagnostics.**

### Added
- `Compliance\ComplianceScanner` + `Exception\ComplianceException` — a dev-only boot-time scan (new `Container` ctor flag `strictComplianceScan`) that halts the boot when a shared service holds mutable non-readonly state without implementing `ResettableInterface`, honouring `#[WorkerSafe]`, `readonly`, and virtual-hook exemptions (DIAG-02).

### Changed
- Worker-safety migration to igor-php 0.7 (`#[WorkerSafe]`).

## [0.1.0-beta3] — 2026-06-07

**Theme: identity federation & stateless persistence (ecosystem wave).**

### Changed
- `Container` memoizes built instances so the kernel reset loop reaches every `ResettableInterface` service between worker requests; lazy factory definitions remain unbuilt until first use (no eager side effects on reset).
- `Autowire` / `Container` internals refactored for dependency-injection clarity and readability.
- Lockstep version bump; `composer.lock` refreshed with the beta-3 dependency wave.

## [0.1.0-beta2.1] — 2026-05-30

### Changed
- Lockstep re-tag of `0.1.0-beta2` (umbrella housekeeping patch) — no source changes in this component.

## [0.1.0-beta2] — 2026-05-29

### Changed
- Lockstep version bump only. No behavioural changes since `0.1.0-beta1`.
- `composer.lock` refreshed to align with the ecosystem-wide dependency wave.

## [0.1.0-beta1]

See the umbrella [CHANGELOG](../CHANGELOG.md#010-beta1) for the full Beta-1 narrative — `get()` short-circuits on `has()` (no control-flow-by-exception); core services lock from override after boot; `ResettableInterface` for worker-mode reset.
