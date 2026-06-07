<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Flametrench\Flags;

final readonly class AuthzFlagRule extends FlagRule
{
    /**
     * @param string $relation  Authz relation (^[a-z_]{2,32}$)
     * @param string $objectType Object type
     * @param string $objectId   Object id (Flametrench wire id or opaque adopter id)
     * @param bool   $variant    Value to return when this rule matches
     */
    public function __construct(
        public string $relation,
        public string $objectType,
        public string $objectId,
        public bool $variant,
    ) {}

    public function toArray(): array
    {
        return [
            'kind'     => 'authz',
            'relation' => $this->relation,
            'object'   => ['type' => $this->objectType, 'id' => $this->objectId],
            'variant'  => $this->variant,
        ];
    }
}
