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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure;

use Override;
use Polunich\Mihratsiia\Core\Shared\Application\CurrentUser;

/**
 * the user wordpress logged in for this request,
 * and the capability that makes them the operator
 *
 * @internal
 */
final readonly class WordPressCurrentUser implements CurrentUser
{
    #[Override]
    public function isOperator(): bool
    {
        return current_user_can($this->operatorCapability());
    }

    /**
     * the capability wordpress grants the operator: `manage_network_options`,
     * which a network grants its administrators alone,
     * and on a single site `manage_options`, which its administrators hold
     */
    public function operatorCapability(): string
    {
        return is_multisite() ? 'manage_network_options' : 'manage_options';
    }
}
