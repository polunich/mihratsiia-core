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

namespace Polunich\Mihratsiia\Core\Seed\Domain;

use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;

/**
 * what a seed is told about the one run of it.
 * for a site target the runner has already switched to that site,
 * so `$wpdb->prefix` and the options are the site's; a seed reads its site
 * from here, never from state its plugin or theme computed while loading
 * for another site.
 * a text is translated to the language the site is set to,
 * not to that of the user who started the job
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
     * @internal built by the core
     */
    public function __construct(
        public readonly Target $target,
    ) {}

    /**
     * keeps a line the seed logs with its outcome, as long as its job.
     * no export or erasure of personal data reaches it,
     * so a line names no person
     */
    public function log(string $message): void
    {
        $this->messages[] = $message;
    }

    /**
     * the lines the seed logged so far, in their order
     *
     * @return list<string>
     */
    public function messages(): array
    {
        return $this->messages;
    }
}
