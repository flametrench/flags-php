<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

use Flametrench\Flags\AuthzFlagRule;
use Flametrench\Flags\Exceptions\InvalidFormatException;
use Flametrench\Flags\Exceptions\NotFoundException;
use Flametrench\Flags\Exceptions\PreconditionException;
use Flametrench\Flags\Flag;
use Flametrench\Flags\FlagPage;
use Flametrench\Flags\InMemoryFlagStore;
use Flametrench\Flags\PercentageFlagRule;

const ORG = 'org_0190f2a81b3c7abc8123000000000004';
const USR = 'usr_0190f2a81b3c7abc8123000000000002';

describe('InMemoryFlagStore', function () {
    beforeEach(function () {
        $this->store = new InMemoryFlagStore();
    });

    // ── createFlag ──────────────────────────────────────────────────────────

    it('createFlag returns a Flag with flag_ prefixed id', function () {
        $flag = $this->store->createFlag(scope: ORG, key: 'new-checkout');
        expect($flag)->toBeInstanceOf(Flag::class);
        expect($flag->id)->toMatch('/^flag_[0-9a-f]{32}$/');
        expect($flag->scope)->toBe(ORG);
        expect($flag->key)->toBe('new-checkout');
        expect($flag->enabled)->toBeTrue();
        expect($flag->defaultVariant)->toBeFalse();
        expect($flag->rules)->toBe([]);
    });

    it('createFlag sets created_at and updated_at', function () {
        $flag = $this->store->createFlag(scope: ORG, key: 'my-flag');
        expect($flag->createdAt)->toEqual($flag->updatedAt);
    });

    it('toArray produces snake_case keys with correct shape', function () {
        $flag = $this->store->createFlag(
            scope: ORG,
            key: 'checkout.v2',
            enabled: true,
            defaultVariant: false,
            rules: [new PercentageFlagRule(basisPoints: 1000, variant: true)],
        );
        $arr = $flag->toArray();
        expect($arr['id'])->toMatch('/^flag_[0-9a-f]{32}$/');
        expect($arr['scope'])->toBe(ORG);
        expect($arr['key'])->toBe('checkout.v2');
        expect($arr['enabled'])->toBeTrue();
        expect($arr['default_variant'])->toBeFalse();
        expect($arr['rules'])->toBe([['kind' => 'percentage', 'basis_points' => 1000, 'variant' => true]]);
        expect($arr['created_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/');
        expect($arr['updated_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/');
    });

    it('createFlag rejects duplicate key within same scope', function () {
        $this->store->createFlag(scope: ORG, key: 'my-flag');
        expect(fn() => $this->store->createFlag(scope: ORG, key: 'my-flag'))
            ->toThrow(PreconditionException::class);
    });

    it('createFlag allows same key in different scopes', function () {
        $other = 'org_0190f2a81b3c7abc8123000000000099';
        $this->store->createFlag(scope: ORG, key: 'my-flag');
        $flag2 = $this->store->createFlag(scope: $other, key: 'my-flag');
        expect($flag2->scope)->toBe($other);
    });

    // ── getFlag / getFlagByKey ────────────────────────────────────────────

    it('getFlag retrieves by id', function () {
        $created = $this->store->createFlag(scope: ORG, key: 'x');
        $fetched = $this->store->getFlag($created->id);
        expect($fetched->id)->toBe($created->id);
    });

    it('getFlag throws NotFoundException for unknown id', function () {
        expect(fn() => $this->store->getFlag('flag_' . str_repeat('0', 32)))
            ->toThrow(NotFoundException::class);
    });

    it('getFlagByKey retrieves by scope + key', function () {
        $created = $this->store->createFlag(scope: ORG, key: 'beta-gate');
        $fetched = $this->store->getFlagByKey(ORG, 'beta-gate');
        expect($fetched->id)->toBe($created->id);
    });

    it('getFlagByKey throws NotFoundException for unknown key', function () {
        expect(fn() => $this->store->getFlagByKey(ORG, 'nonexistent'))
            ->toThrow(NotFoundException::class);
    });

    // ── listFlags ───────────────────────────────────────────────────────────

    it('listFlags returns only flags in the requested scope', function () {
        $other = 'org_0190f2a81b3c7abc8123000000000099';
        $this->store->createFlag(scope: ORG, key: 'f1');
        $this->store->createFlag(scope: $other, key: 'f2');

        $page = $this->store->listFlags(ORG);
        expect(count($page->data))->toBe(1);
        expect($page->data[0]->scope)->toBe(ORG);
    });

    it('listFlags paginates correctly', function () {
        for ($i = 0; $i < 5; $i++) {
            $this->store->createFlag(scope: ORG, key: "flag-{$i}");
        }
        $first  = $this->store->listFlags(ORG, limit: 3);
        expect(count($first->data))->toBe(3);
        expect($first->nextCursor)->not->toBeNull();

        $second = $this->store->listFlags(ORG, cursor: $first->nextCursor, limit: 3);
        expect(count($second->data))->toBe(2);
        expect($second->nextCursor)->toBeNull();
    });

    // ── updateFlag ──────────────────────────────────────────────────────────

    it('updateFlag mutates enabled, default_variant, and rules', function () {
        $flag = $this->store->createFlag(scope: ORG, key: 'toggle', enabled: true, defaultVariant: false);
        $updated = $this->store->updateFlag(
            $flag->id,
            enabled: false,
            defaultVariant: true,
            rules: [new PercentageFlagRule(100, true)],
        );
        expect($updated->enabled)->toBeFalse();
        expect($updated->defaultVariant)->toBeTrue();
        expect(count($updated->rules))->toBe(1);
        expect($updated->updatedAt >= $flag->updatedAt)->toBeTrue();
    });

    it('updateFlag preserves key and scope', function () {
        $flag = $this->store->createFlag(scope: ORG, key: 'immutable-key');
        $updated = $this->store->updateFlag($flag->id, enabled: false);
        expect($updated->key)->toBe('immutable-key');
        expect($updated->scope)->toBe(ORG);
    });

    it('updateFlag throws NotFoundException for unknown id', function () {
        expect(fn() => $this->store->updateFlag('flag_' . str_repeat('0', 32), enabled: false))
            ->toThrow(NotFoundException::class);
    });

    // ── deleteFlag ──────────────────────────────────────────────────────────

    it('deleteFlag removes the flag', function () {
        $flag = $this->store->createFlag(scope: ORG, key: 'to-delete');
        $this->store->deleteFlag($flag->id);
        expect(fn() => $this->store->getFlag($flag->id))->toThrow(NotFoundException::class);
    });

    it('deleteFlag throws NotFoundException for unknown id', function () {
        expect(fn() => $this->store->deleteFlag('flag_' . str_repeat('0', 32)))
            ->toThrow(NotFoundException::class);
    });

    // ── evaluate ────────────────────────────────────────────────────────────

    it('evaluate returns false for unknown key (safe default)', function () {
        expect($this->store->evaluate('nonexistent', USR, ORG))->toBeFalse();
    });

    it('evaluate returns default_variant when flag is disabled', function () {
        $flag = $this->store->createFlag(scope: ORG, key: 'disabled-flag', enabled: false, defaultVariant: true);
        expect($this->store->evaluate('disabled-flag', USR, ORG))->toBeTrue();
    });

    it('evaluate returns default_variant when no rules match', function () {
        $this->store->createFlag(scope: ORG, key: 'no-rules', enabled: true, defaultVariant: false);
        expect($this->store->evaluate('no-rules', USR, ORG))->toBeFalse();
    });

    it('evaluate percentage rule: bucket < basis_points matches', function () {
        // USR bucket for 'pct-test' — compute expected
        $bucket = InMemoryFlagStore::bucket('pct-test', USR);
        $aboveBucket = $bucket + 1; // set threshold above computed bucket → should match
        $this->store->createFlag(
            scope: ORG,
            key: 'pct-test',
            enabled: true,
            defaultVariant: false,
            rules: [new PercentageFlagRule(basisPoints: $aboveBucket, variant: true)],
        );
        expect($this->store->evaluate('pct-test', USR, ORG))->toBeTrue();
    });

    it('evaluate percentage rule: bucket >= basis_points does not match', function () {
        $bucket = InMemoryFlagStore::bucket('pct-miss', USR);
        $belowBucket = $bucket; // exact basis_points == bucket → does NOT match (strict <)
        $this->store->createFlag(
            scope: ORG,
            key: 'pct-miss',
            enabled: true,
            defaultVariant: false,
            rules: [new PercentageFlagRule(basisPoints: $belowBucket, variant: true)],
        );
        expect($this->store->evaluate('pct-miss', USR, ORG))->toBeFalse();
    });

    it('evaluate authz rule matches when checker returns true', function () {
        $store = new InMemoryFlagStore(
            authzChecker: fn($sub, $rel, $objType, $objId) => $rel === 'editor' && $objType === 'org',
        );
        $store->createFlag(
            scope: ORG,
            key: 'editor-flag',
            enabled: true,
            defaultVariant: false,
            rules: [new AuthzFlagRule('editor', 'org', ORG, true)],
        );
        expect($store->evaluate('editor-flag', USR, ORG))->toBeTrue();
    });

    it('evaluate authz rule does not match when no checker is provided', function () {
        $this->store->createFlag(
            scope: ORG,
            key: 'authz-no-checker',
            enabled: true,
            defaultVariant: false,
            rules: [new AuthzFlagRule('editor', 'org', ORG, true)],
        );
        // No checker → authz rules never match → falls through to defaultVariant
        expect($this->store->evaluate('authz-no-checker', USR, ORG))->toBeFalse();
    });

    it('evaluate first-match-wins: authz rule before percentage', function () {
        $store = new InMemoryFlagStore(
            authzChecker: fn() => true, // always passes authz
        );
        $store->createFlag(
            scope: ORG,
            key: 'first-match',
            enabled: true,
            defaultVariant: false,
            rules: [
                new AuthzFlagRule('editor', 'org', ORG, true),   // matches first → true
                new PercentageFlagRule(10000, false),             // would return false, but unreachable
            ],
        );
        expect($store->evaluate('first-match', USR, ORG))->toBeTrue();
    });

    // ── audit emission ───────────────────────────────────────────────────────

    it('audit emitter is called on createFlag, updateFlag, deleteFlag (not evaluate)', function () {
        $emitted = [];
        $store = new InMemoryFlagStore(
            auditEmitter: function (string $action, string $id, string $outcome) use (&$emitted) {
                $emitted[] = $action;
            }
        );
        $flag = $store->createFlag(scope: ORG, key: 'audited');
        $store->updateFlag($flag->id, enabled: false);
        $store->deleteFlag($flag->id);
        $store->evaluate('audited', USR, ORG); // evaluate must NOT emit

        expect($emitted)->toBe(['flag.create', 'flag.update', 'flag.delete']);
    });

    // ── input validation ─────────────────────────────────────────────────────

    it('createFlag rejects invalid scope', function () {
        $ex = null;
        try {
            $this->store->createFlag(scope: 'not-an-org', key: 'x');
        } catch (InvalidFormatException $e) {
            $ex = $e;
        }
        expect($ex)->not->toBeNull();
        expect($ex->field)->toBe('scope');
    });

    it('createFlag rejects invalid key (uppercase)', function () {
        $ex = null;
        try {
            $this->store->createFlag(scope: ORG, key: 'My-Flag');
        } catch (InvalidFormatException $e) {
            $ex = $e;
        }
        expect($ex)->not->toBeNull();
        expect($ex->field)->toBe('key');
    });

    it('createFlag rejects basis_points out of range', function () {
        $ex = null;
        try {
            $this->store->createFlag(scope: ORG, key: 'bad-rule', rules: [
                new PercentageFlagRule(basisPoints: 10001, variant: true),
            ]);
        } catch (InvalidFormatException $e) {
            $ex = $e;
        }
        expect($ex)->not->toBeNull();
        expect(str_contains($ex->field, 'basis_points'))->toBeTrue();
    });
});
