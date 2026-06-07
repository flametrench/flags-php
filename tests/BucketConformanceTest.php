<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

use Flametrench\Flags\InMemoryFlagStore;

/**
 * Conformance vectors from spec/conformance/fixtures/flags/assign-bucket.json
 *
 * bucket(key, subject_id) = uint32_be(SHA-256(utf8(key) || 0x00 || utf8(subject_id))[0..4]) mod 10000
 * subject_id is the FULL wire-format id string — not bare hex, not hyphenated UUID, not decoded bytes.
 */
describe('flags.assign_bucket [MUST]', function () {
    it('[bucket.new-checkout.usr-0002] Canonical vector: new-checkout + usr wire string → 9557', function () {
        expect(InMemoryFlagStore::bucket('new-checkout', 'usr_0190f2a81b3c7abc8123000000000002'))->toBe(9557);
    });

    it('[bucket.new-checkout.usr-0099] Same key, different subject → 6848', function () {
        expect(InMemoryFlagStore::bucket('new-checkout', 'usr_0190f2a81b3c7abc8123000000000099'))->toBe(6848);
    });

    it('[bucket.dark-mode.usr-0002] Same subject, different key → 2859', function () {
        expect(InMemoryFlagStore::bucket('dark-mode', 'usr_0190f2a81b3c7abc8123000000000002'))->toBe(2859);
    });

    it('[bucket.empty-key.usr-0002] Empty key hashed as empty string, NUL-separated → 1263', function () {
        expect(InMemoryFlagStore::bucket('', 'usr_0190f2a81b3c7abc8123000000000002'))->toBe(1263);
    });

    it('[bucket.beta-gate.org-0004] Non-usr subject (org wire string) → 9985', function () {
        expect(InMemoryFlagStore::bucket('beta-gate', 'org_0190f2a81b3c7abc8123000000000004'))->toBe(9985);
    });

    it('[bucket.determinism.repeat] Same inputs yield same bucket as new-checkout/usr-0002 → 9557', function () {
        expect(InMemoryFlagStore::bucket('new-checkout', 'usr_0190f2a81b3c7abc8123000000000002'))->toBe(9557);
    });

    it('[bucket.range.upper-bound] Result near top of range 9985 is not clamped or wrapped', function () {
        expect(InMemoryFlagStore::bucket('beta-gate', 'org_0190f2a81b3c7abc8123000000000004'))->toBe(9985);
    });
});
