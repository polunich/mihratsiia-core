<?php

/**
 * mihratsiia: versioned migrations for wordpress plugins and themes
 * Copyright (C) 2026  polunich
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along
 * with this program; if not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Polunich\Mihratsiia\Core\Migration\Presentation\RestApi;

use Closure;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;

/**
 * @internal the attributes of a resource that is a refusal
 *
 * @template T of object
 */
final readonly class RefusalFields
{
    /**
     * @param Closure(T): Refusal $refusal the refusal of a record
     * @param Closure(Reason): string $wording a reason in words
     */
    public function __construct(
        private Closure $refusal,
        private Closure $wording,
    ) {}

    public function subject(): Attribute
    {
        return Attribute::make('subject', new StringCodec())
            ->accessor($this->subjectOf(...));
    }

    public function reason(): Attribute
    {
        return Attribute::make('reason', new StringCodec())
            ->accessor($this->reasonOf(...))
            ->description('why, in the locale of the request');
    }

    public function targetKinds(): Attribute
    {
        return Attribute::make('targetKinds', Refusals::targetKindsCodec())
            ->accessor($this->targetKindsOf(...));
    }

    /**
     * @param T $record
     */
    private function subjectOf(object $record): string
    {
        return ($this->refusal)($record)->subject;
    }

    /**
     * @param T $record
     */
    private function reasonOf(object $record): string
    {
        return ($this->wording)(($this->refusal)($record)->reason);
    }

    /**
     * @param T $record
     *
     * @return list<TargetKind>
     */
    private function targetKindsOf(object $record): array
    {
        return ($this->refusal)($record)->targetKinds;
    }
}
