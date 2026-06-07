<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Flametrench\Flags;

use Flametrench\Flags\Exceptions\InvalidFormatException;
use Flametrench\Flags\Exceptions\NotFoundException;
use Flametrench\Flags\Exceptions\PreconditionException;

interface FlagStore
{
    /**
     * Create a flag in a scope.
     *
     * @param FlagRule[] $rules
     * @throws InvalidFormatException For invalid field values.
     * @throws PreconditionException  If the key already exists in the scope.
     */
    public function createFlag(
        string $scope,
        string $key,
        bool $enabled = true,
        bool $defaultVariant = false,
        array $rules = [],
    ): Flag;

    /**
     * Fetch a flag by id.
     *
     * @throws NotFoundException If not found.
     */
    public function getFlag(string $id): Flag;

    /**
     * Fetch a flag by (scope, key).
     *
     * @throws NotFoundException If not found.
     */
    public function getFlagByKey(string $scope, string $key): Flag;

    /**
     * Cursor-paginated list of flags in a scope.
     */
    public function listFlags(
        string $scope,
        ?string $cursor = null,
        int $limit = 50,
    ): FlagPage;

    /**
     * Update mutable fields on a flag. key and scope are immutable.
     *
     * @param FlagRule[]|null $rules If null, rules are not changed.
     * @throws NotFoundException If not found.
     */
    public function updateFlag(
        string $id,
        ?bool $enabled = null,
        ?bool $defaultVariant = null,
        ?array $rules = null,
    ): Flag;

    /**
     * Delete a flag.
     *
     * @throws NotFoundException If not found.
     */
    public function deleteFlag(string $id): void;

    /**
     * Evaluate a flag for a subject. Hot path — not audited.
     *
     * Returns false for unknown keys (safe default). Never throws for an
     * unknown flag key.
     */
    public function evaluate(string $key, string $subjectId, string $scope): bool;
}
