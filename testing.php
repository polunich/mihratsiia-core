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

/*
 * loads the classes of this copy of the core where wordpress is not loaded,
 * for the unit tests of a plugin or theme: their bootstrap requires it.
 * it boots nothing, so `Core` hands out nothing there.
 * a process that loads wordpress does without it:
 * the site chooses the newest copy of the core and loads the classes of that
 */
require_once __DIR__ . '/autoload.php';
