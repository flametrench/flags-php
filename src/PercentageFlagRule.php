<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Flametrench\Flags;

final readonly class PercentageFlagRule extends FlagRule
{
    /**
     * @param int  $basisPoints 0–10000 (10000 = 100%)
     * @param bool $variant     Value to return when this rule matches
     */
    public function __construct(
        public int $basisPoints,
        public bool $variant,
    ) {}

    public function toArray(): array
    {
        return [
            'kind'         => 'percentage',
            'basis_points' => $this->basisPoints,
            'variant'      => $this->variant,
        ];
    }
}
