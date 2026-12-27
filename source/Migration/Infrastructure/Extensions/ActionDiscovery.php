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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Extensions;

use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Discovery;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Throwable;

/**
 * the plugins and themes register on the action
 * `mihratsiia_migration_register`, which hands them the registry itself.
 * wordpress loads the theme last, right before `after_setup_theme`:
 * asked earlier, the theme would not have registered, and its migrations
 * would look absent. a refused extension (`InvalidExtensionException`) passes
 * as it is; anything else a listener throws is a listener that failed,
 * as in `ActionEventBus`. the registry keeps what they register
 * for the rest of the process, so they are asked at the site of the process,
 * wherever the code that reads it first switched to: the directory
 * of a theme and the options a listener reads are those of that site
 */
final readonly class ActionDiscovery implements Discovery
{
    public function __construct(
        private Sites $sites,
    ) {}

    /**
     * whether the plugins and the theme of the process were loaded,
     * so that each of them could register
     */
    public static function isReady(): bool
    {
        return 0 !== did_action('after_setup_theme');
    }

    #[Override]
    public function discover(Registry $registry): void
    {
        if (! self::isReady()) {
            throw new LogicException(
                'the migration registry is read before after_setup_theme, so the theme has not registered yet',
            );
        }

        try {
            $this->sites->switchBack(static fn() => self::ask($registry));
        } catch (InvalidExtensionException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw ListenerFailedException::inAction(
                'mihratsiia_migration_register',
                $exception,
            );
        }
    }

    private static function ask(Registry $registry): void
    {
        /**
         * fires for the plugins and the theme of the process
         * to register the extensions of their migrations,
         * when the core first reads them, after `after_setup_theme`
         *
         * @param Registry $registry what an extension is registered with
         */
        do_action('mihratsiia_migration_register', $registry);
    }
}
