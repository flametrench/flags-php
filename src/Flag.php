<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Flametrench\Flags;

final readonly class Flag
{
    /**
     * @param FlagRule[] $rules Ordered; first match wins.
     */
    public function __construct(
        public string $id,
        public string $scope,
        public string $key,
        public bool $enabled,
        public bool $defaultVariant,
        public array $rules,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {}

    private static function fmtTs(\DateTimeImmutable $dt): string
    {
        return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    public function toArray(): array
    {
        return [
            'id'              => $this->id,
            'scope'           => $this->scope,
            'key'             => $this->key,
            'enabled'         => $this->enabled,
            'default_variant' => $this->defaultVariant,
            'rules'           => array_map(fn(FlagRule $r) => $r->toArray(), $this->rules),
            'created_at'      => self::fmtTs($this->createdAt),
            'updated_at'      => self::fmtTs($this->updatedAt),
        ];
    }
}
