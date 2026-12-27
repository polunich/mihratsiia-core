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

namespace Polunich\Mihratsiia\Core\App\Domain;

/**
 * a copy of the core on the site, as its bootstrap registers it
 * on the filter `mihratsiia_core_copies`: each plugin and theme
 * that installs the core through composer bundles one
 */
final readonly class Copy
{
    /**
     * @param string $namespace the namespace of its classes,
     *                          another where a tool prefixed them
     * @param string $directory the directory of the copy,
     *                          inside the plugin or theme that bundles it
     */
    public function __construct(
        public string $version,
        public string $namespace,
        public string $directory,
        public string $requiredPhpVersion,
        public string $requiredWordPressVersion,
    ) {}

    /**
     * the copy an entry of the filter registers;
     * null for an entry without one of the fields, which no copy adds
     *
     * @param array<mixed> $entry
     */
    public static function fromArray(array $entry): ?self
    {
        $fields = [
            'version',
            'namespace',
            'directory',
            'requiredPhpVersion',
            'requiredWordPressVersion',
        ];

        foreach ($fields as $field) {
            if (! is_string($entry[$field] ?? null)) {
                return null;
            }
        }

        return new self(
            $entry['version'],
            $entry['namespace'],
            $entry['directory'],
            $entry['requiredPhpVersion'],
            $entry['requiredWordPressVersion'],
        );
    }
}
