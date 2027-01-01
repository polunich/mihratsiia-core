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

namespace Polunich\Mihratsiia\Core;

/*
 * the autoloader of this copy of the core, before every other one
 * of the process, so that no class of the core comes from another copy.
 * a site requires it for the one copy that runs,
 * and `testing.php` for tests without wordpress.
 * a class with a name of its own would be declared twice in a process
 * that requires the files of two copies
 */
spl_autoload_register(
    new class {
        /**
         * the classes of the core from this copy's `source/`,
         * as PSR-4 maps them
         */
        public function __invoke(string $class): void
        {
            $prefix = __NAMESPACE__ . '\\';

            if (! str_starts_with($class, $prefix)) {
                return;
            }

            $file = __DIR__ . '/source/'
                . str_replace('\\', '/', substr($class, strlen($prefix)))
                . '.php';

            if (is_file($file)) {
                require $file;
            }
        }
    },
    true,
    true,
);

// the libraries come from this directory, or from the autoloader
// of the plugin or theme that prefixed them
if (is_file(__DIR__ . '/vendor-prefixed/autoload.php')) {
    require_once __DIR__ . '/vendor-prefixed/autoload.php';
}
