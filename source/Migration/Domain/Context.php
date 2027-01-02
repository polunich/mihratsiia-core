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

namespace Polunich\Mihratsiia\Core\Migration\Domain;

use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\EventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;

/**
 * what a migration is told about the one application it performs.
 * for a site target the runner has already switched to that site,
 * so `$wpdb->prefix` and the options are the site's; a migration reads its site
 * from here, never from state its plugin or theme computed while loading
 * for another site.
 * a text is translated to the language the site is set to,
 * not to that of the user who started the run
 *
 * @api
 */
final class Context
{
    /**
     * @var list<string>
     */
    private array $messages = [];

    /**
     * @internal built by the core, for a run and for a test alike
     */
    public function __construct(
        public readonly MigrationId $migrationId,
        public readonly Target $target,
        private readonly Direction $direction,
        private readonly EventBus $eventBus,
    ) {}

    /**
     * keeps a line the migration logs in this application and publishes
     * it as it is logged. the history keeps the line with the outcome
     * of the run, as long as the run; no export or erasure of personal data
     * reaches it, so a line names no person
     *
     * @throws ListenerFailedException when a listener of the line throws;
     *                                 a migration lets it through
     */
    public function log(string $message): void
    {
        $this->messages[] = $message;

        $this->eventBus->publish(
            new MigrationLogged(
                $this->migrationId,
                $this->target,
                $this->direction,
                $message,
            ),
        );
    }

    /**
     * the lines the migration logged so far, in their order
     *
     * @return list<string>
     */
    public function messages(): array
    {
        return $this->messages;
    }
}
