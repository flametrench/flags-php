<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Flametrench\Flags;

use Flametrench\Ids\Id;
use Flametrench\Flags\Exceptions\InvalidFormatException;
use Flametrench\Flags\Exceptions\NotFoundException;
use Flametrench\Flags\Exceptions\PreconditionException;

final class InMemoryFlagStore implements FlagStore
{
    /** @var array<string, Flag> keyed by id */
    private array $flags = [];

    /** @var callable|null Signature: (subjectId: string, relation: string, objectType: string, objectId: string): bool */
    private readonly mixed $authzChecker;

    /** @var callable|null Audit emitter. Signature: (action: string, flagId: string, outcome: string): void */
    private readonly mixed $auditEmitter;

    public function __construct(
        ?callable $authzChecker = null,
        ?callable $auditEmitter = null,
    ) {
        $this->authzChecker = $authzChecker;
        $this->auditEmitter = $auditEmitter;
    }

    public function createFlag(
        string $scope,
        string $key,
        bool $enabled = true,
        bool $defaultVariant = false,
        array $rules = [],
    ): Flag {
        $this->validateScope($scope);
        $this->validateKey($key);
        $this->validateRules($rules);

        // key must be unique within scope
        foreach ($this->flags as $existing) {
            if ($existing->scope === $scope && $existing->key === $key) {
                throw new PreconditionException("Flag key '{$key}' already exists in scope '{$scope}'.");
            }
        }

        $now = new \DateTimeImmutable();
        $id  = Id::generate('flag');

        $flag = new Flag(
            id: $id,
            scope: $scope,
            key: $key,
            enabled: $enabled,
            defaultVariant: $defaultVariant,
            rules: $rules,
            createdAt: $now,
            updatedAt: $now,
        );

        $this->flags[$id] = $flag;

        if ($this->auditEmitter !== null) {
            ($this->auditEmitter)('flag.create', $id, 'success');
        }

        return $flag;
    }

    public function getFlag(string $id): Flag
    {
        return $this->flags[$id] ?? throw new NotFoundException("Flag not found: {$id}");
    }

    public function getFlagByKey(string $scope, string $key): Flag
    {
        foreach ($this->flags as $flag) {
            if ($flag->scope === $scope && $flag->key === $key) {
                return $flag;
            }
        }
        throw new NotFoundException("Flag '{$key}' not found in scope '{$scope}'.");
    }

    public function listFlags(
        string $scope,
        ?string $cursor = null,
        int $limit = 50,
    ): FlagPage {
        $limit = max(1, min(200, $limit));

        $all = array_values(array_filter(
            $this->flags,
            fn(Flag $f) => $f->scope === $scope,
        ));

        usort($all, fn(Flag $a, Flag $b) => strcmp($a->id, $b->id));

        if ($cursor !== null) {
            $all = array_values(array_filter($all, fn(Flag $f) => $f->id > $cursor));
        }

        $page       = array_slice($all, 0, $limit);
        $nextCursor = count($all) > $limit ? end($page)->id : null;

        return new FlagPage(data: $page, nextCursor: $nextCursor);
    }

    public function updateFlag(
        string $id,
        ?bool $enabled = null,
        ?bool $defaultVariant = null,
        ?array $rules = null,
    ): Flag {
        $existing = $this->getFlag($id);

        if ($rules !== null) {
            $this->validateRules($rules);
        }

        $updated = new Flag(
            id: $existing->id,
            scope: $existing->scope,
            key: $existing->key,
            enabled: $enabled ?? $existing->enabled,
            defaultVariant: $defaultVariant ?? $existing->defaultVariant,
            rules: $rules ?? $existing->rules,
            createdAt: $existing->createdAt,
            updatedAt: new \DateTimeImmutable(),
        );

        $this->flags[$id] = $updated;

        if ($this->auditEmitter !== null) {
            ($this->auditEmitter)('flag.update', $id, 'success');
        }

        return $updated;
    }

    public function deleteFlag(string $id): void
    {
        if (! isset($this->flags[$id])) {
            throw new NotFoundException("Flag not found: {$id}");
        }

        unset($this->flags[$id]);

        if ($this->auditEmitter !== null) {
            ($this->auditEmitter)('flag.delete', $id, 'success');
        }
    }

    public function evaluate(string $key, string $subjectId, string $scope): bool
    {
        // Unknown key → false (safe default, per ADR 0021)
        try {
            $flag = $this->getFlagByKey($scope, $key);
        } catch (NotFoundException) {
            return false;
        }

        if (! $flag->enabled) {
            return $flag->defaultVariant;
        }

        foreach ($flag->rules as $rule) {
            if ($rule instanceof AuthzFlagRule) {
                if ($this->authzChecker !== null &&
                    ($this->authzChecker)($subjectId, $rule->relation, $rule->objectType, $rule->objectId)) {
                    return $rule->variant;
                }
            } elseif ($rule instanceof PercentageFlagRule) {
                if (self::bucket($key, $subjectId) < $rule->basisPoints) {
                    return $rule->variant;
                }
            }
        }

        return $flag->defaultVariant;
    }

    /**
     * Deterministic bucket function per ADR 0021 §Deterministic bucketing.
     *
     * bucket(key, subject_id) = uint32_be(SHA-256(utf8(key) || 0x00 || utf8(subject_id))[0..4]) mod 10000
     */
    public static function bucket(string $key, string $subjectId): int
    {
        $payload  = $key . "\x00" . $subjectId;
        $hash     = hash('sha256', $payload, binary: true);
        $uint32be = unpack('N', substr($hash, 0, 4))[1];
        return $uint32be % 10000;
    }

    private function validateScope(string $scope): void
    {
        if (preg_match('/^org_[0-9a-f]{32}$/', $scope) !== 1) {
            throw new InvalidFormatException('scope', "scope must be org_<32hex>, got: {$scope}");
        }
    }

    private function validateKey(string $key): void
    {
        if (preg_match('/^[a-z0-9._-]{1,128}$/', $key) !== 1) {
            throw new InvalidFormatException('key', "key must match ^[a-z0-9._-]{1,128}\$, got: {$key}");
        }
    }

    /**
     * @param FlagRule[] $rules
     */
    private function validateRules(array $rules): void
    {
        foreach ($rules as $i => $rule) {
            if ($rule instanceof PercentageFlagRule) {
                if ($rule->basisPoints < 0 || $rule->basisPoints > 10000) {
                    throw new InvalidFormatException(
                        "rules[{$i}].basis_points",
                        "basis_points must be in [0, 10000], got: {$rule->basisPoints}"
                    );
                }
            } elseif ($rule instanceof AuthzFlagRule) {
                if (preg_match('/^[a-z_]{2,32}$/', $rule->relation) !== 1) {
                    throw new InvalidFormatException(
                        "rules[{$i}].relation",
                        "relation must match ^[a-z_]{2,32}\$, got: {$rule->relation}"
                    );
                }
            }
        }
    }
}
