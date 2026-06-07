# Changelog

All notable changes to `flametrench/flags` are recorded here.
Spec-level changes live in [`spec/CHANGELOG.md`](https://github.com/flametrench/spec/blob/main/CHANGELOG.md).

## [v0.4.0] — 2026-06-07

### Added
- Initial release — `flametrench/flags` v0.4.0 (ADR 0021 / spec v0.4).
- `Flag` value object: `id` (`flag_<32hex>`), `scope`, `key`, `enabled`, `defaultVariant`, `rules`, `createdAt`, `updatedAt`.
- `AuthzFlagRule` and `PercentageFlagRule` value objects.
- `FlagPage` value object.
- `FlagStore` interface: `createFlag`, `getFlag`, `getFlagByKey`, `listFlags`, `updateFlag`, `deleteFlag`, `evaluate`.
- `InMemoryFlagStore`: spec-conformant reference implementation.
- Deterministic SHA-256 bucketing per ADR 0021: `bucket(key, subject_id) = uint32_be(SHA-256(utf8(key) || 0x00 || utf8(subject_id))[0..4]) mod 10000`. All 7 conformance vectors pass.
- `evaluate` hot path: disabled flag → `defaultVariant`; rules in order (first match wins); unknown key → `false`.
- `evaluate` is NOT audited (hot path, per ADR 0021).
- Config changes (`createFlag`/`updateFlag`/`deleteFlag`) emit audit events via optional hook.
- Input validation: `InvalidFormatException` (field: `scope`, `key`, `rules[n].basis_points`, `rules[n].relation`), `PreconditionException` (duplicate key within scope).
- Requires `flametrench/ids ^0.4.0`.
