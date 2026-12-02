# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [v1.5.0] - 2026-12-02

### Security

- `rateLimit()` counts every attempt atomically before running the rest of the flow, including attempts that end with an exception. See [GHSA-2qxf-497h-58f2](https://github.com/Grazulex/laravel-flowpipe/security/advisories/GHSA-2qxf-497h-58f2).
- In a group, a step that does not call `$next` stops the group and the rest of the flow.
- Definition names containing `..`, an absolute path or a NUL byte are rejected.
- `StepResolver` refuses a class that is not a `FlowStep` without building it.

### Added

- `DatabaseTracer` redacts sensitive payload keys (`flowpipe.tracing.redact`; set it to `[]` to store raw payloads).

### Fixed

- Export format match no longer has an unreachable default arm.

## [v1.4.0] - 2026-10-08

### Changed

- **Minimum PHP version is now 8.4**: PHP 8.3 is no longer supported (#60)
- CI test matrix now runs PHP 8.4 and 8.5 (#60)

## [v1.3.0] - 2026-09-17

### Added

- Laravel 13 support (`illuminate/support` and `illuminate/contracts` `^12.19|^13.0`, `symfony/yaml` `^7.3|^8.0`).
- CI test matrix now covers PHP 8.3 and 8.4 against Laravel 12 (Testbench 10) and Laravel 13 (Testbench 11), with `prefer-lowest` and `prefer-stable` dependency sets.

### Changed

- PHP 8.3 is the minimum supported version.
- Development dependencies updated: Pest `^3.8|^4.0`, Pest Laravel plugin `^3.2|^4.0`, Orchestra Testbench `^10.0|^11.0`.
- Release workflow now runs its pre-release checks against Laravel 13; code quality workflow runs Pint alongside PHPStan.

## [v1.2.0] - 2025-12-22

### Fixed

- `Flowpipe::send()` and `resolveInitialPayload()` now accept `string|array` payloads (#55).

[Unreleased]: https://github.com/Grazulex/laravel-flowpipe/compare/v1.4.0...HEAD
[v1.4.0]: https://github.com/Grazulex/laravel-flowpipe/compare/v1.3.0...v1.4.0
[v1.3.0]: https://github.com/Grazulex/laravel-flowpipe/compare/v1.2.0...v1.3.0
[v1.2.0]: https://github.com/Grazulex/laravel-flowpipe/compare/v1.1.0...v1.2.0
