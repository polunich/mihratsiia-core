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
 * the registration of this copy of the core,
 * which composer requires with every autoloader that installs it:
 * each plugin and theme of a site may bundle a copy of its own.
 * the name of the file carries the version,
 * as composer requires a file of a package once per name.
 * it declares nothing: the functions it calls are in the file it requires
 */
require_once __DIR__ . '/bootstrap-functions-1.0.0-rc.3.php';

register_1_0_0_rc_3();
