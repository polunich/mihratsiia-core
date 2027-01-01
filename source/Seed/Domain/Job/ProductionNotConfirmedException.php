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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Seed\Domain\Job;

use Polunich\Mihratsiia\Core\Seed\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use RuntimeException;

/**
 * seeds asked for on an installation of the environment `production`,
 * as wordpress calls every one that names no other
 * (`wp_get_environment_type()`), without the word that this is meant:
 * they write data for development beside what the site lives on
 *
 * @api
 */
final class ProductionNotConfirmedException extends RuntimeException implements
    Explained
{
    /**
     * no parameters
     */
    public const string NOT_CONFIRMED = Area::NAMESPACE_NAME
        . '/seeds on production not confirmed';

    public readonly Reason $reason;

    /**
     * @internal
     */
    public function __construct()
    {
        $this->reason = new Reason(self::NOT_CONFIRMED);

        parent::__construct($this->reason->summary());
    }
}
