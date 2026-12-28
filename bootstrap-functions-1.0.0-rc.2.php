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
 * the functions that register this copy of the core;
 * the file runs none of them, the registration beside it calls the first.
 * every copy adds itself to the filter `mihratsiia_core_copies`;
 * at `after_setup_theme`, once the theme has loaded,
 * the newest copy chooses the one copy that runs, the newest the site can run,
 * and that copy alone loads its classes and boots.
 * each function carries the version in its name,
 * so the copies of two versions declare functions of their own;
 * a second copy of this version declares none and registers nothing,
 * as its code is the same.
 * the file loads no class of the core: a class would be shared by every copy,
 * or prefixed apart from the others.
 * it runs on the lowest PHP that a version of this major version
 * of the core requires, as the registration does:
 * the newest copy chooses for every copy,
 * also on a site whose PHP is below the minimum of that copy.
 * the version and the minimums are literals,
 * which the repository of the core keeps in step with the code,
 * as it does the names of the functions and of the two files
 */
if (! function_exists(__NAMESPACE__ . '\register_1_0_0_rc_2')) {
    /**
     * adds this copy to the copies of the core and hooks the decision,
     * once in a process:
     * a second copy of this version shares these functions and adds nothing
     */
    function register_1_0_0_rc_2(): void
    {
        static $isRegistered = false;

        if ($isRegistered) {
            return;
        }

        $isRegistered = true;

        // hooked by its name, not as a closure of it,
        // so code outside the core takes it off the filter by that name
        hook_1_0_0_rc_2(
            'mihratsiia_core_copies',
            __NAMESPACE__ . '\with_this_copy_1_0_0_rc_2',
        );

        // a prefixed copy is seen and refused, and never selects
        if (__NAMESPACE__ !== unprefixed_namespace_1_0_0_rc_2()) {
            return;
        }

        // a copy loaded after the theme, as on the request that activates
        // or uninstalls a plugin, selects at once where no copy has booted
        if (
            function_exists('did_action')
            && did_action('after_setup_theme') > 0
        ) {
            decide_1_0_0_rc_2();

            return;
        }

        hook_1_0_0_rc_2(
            'after_setup_theme',
            __NAMESPACE__ . '\decide_1_0_0_rc_2',
            PHP_INT_MIN,
        );
    }

    /**
     * adds a callback to a filter, also before wordpress has loaded
     */
    function hook_1_0_0_rc_2(
        string $name,
        callable $callback,
        int $priority = 10,
    ): void {
        if (function_exists('add_filter')) {
            add_filter($name, $callback, $priority);

            return;
        }

        // an install of the site through composer requires its autoloader
        // before wordpress, from `wp-config.php`: wordpress turns the filters
        // set up before it into hooks (`WP_Hook::build_preinitialized_hooks`)
        $filters   = $GLOBALS['wp_filter'] ?? [];
        $filters   = is_array($filters) ? $filters : [];
        $hooked    = is_array($filters[$name] ?? null) ? $filters[$name] : [];
        $callbacks = is_array($hooked[$priority] ?? null)
            ? $hooked[$priority]
            : [];

        $callbacks[] = [
            'function'      => $callback,
            'accepted_args' => 1,
        ];
        $hooked[$priority]    = $callbacks;
        $filters[$name]       = $hooked;
        $GLOBALS['wp_filter'] = $filters;
    }

    /**
     * the copies of the core with this one
     *
     * @param array<mixed> $copies
     *
     * @return array<mixed>
     */
    function with_this_copy_1_0_0_rc_2(array $copies): array
    {
        return [
            ...$copies,
            [
                'version'                  => '1.0.0-rc.2',
                'namespace'                => __NAMESPACE__,
                'directory'                => __DIR__,
                'requiredPhpVersion'       => '8.4',
                'requiredWordPressVersion' => '6.8',
                'select'                   => select_1_0_0_rc_2(...),
                'init'                     => boot_1_0_0_rc_2(...),
            ],
        ];
    }

    /**
     * the namespace of a copy no tool rewrote, built from its parts:
     * strauss rewrites every string literal of it in a prefixed copy
     * and leaves these parts as they are
     */
    function unprefixed_namespace_1_0_0_rc_2(): string
    {
        return implode('\\', ['Polunich', 'Mihratsiia', 'Core']);
    }

    /**
     * the first decider to run, while no copy has booted,
     * hands every copy to the newest copy no tool rewrote
     */
    function decide_1_0_0_rc_2(): void
    {
        if (did_action('mihratsiia_core_loaded') > 0) {
            return;
        }

        $copies = apply_filters('mihratsiia_core_copies', []);
        $newest = null;

        foreach (is_array($copies) ? $copies : [] as $copy) {
            if (
                is_unprefixed_copy_1_0_0_rc_2($copy)
                && is_callable($copy['select'] ?? null)
                && is_newer_1_0_0_rc_2($copy, $newest)
            ) {
                $newest = $copy;
            }
        }

        if (null !== $newest) {
            ($newest['select'])($copies);
        }
    }

    /**
     * the rules of the newest copy: a copy no tool rewrote,
     * whose PHP and wordpress minimums the site meets, the newest of them
     *
     * @param array<mixed> $copies
     */
    function select_1_0_0_rc_2(array $copies): void
    {
        $chosen = null;

        foreach ($copies as $copy) {
            if (
                is_unprefixed_copy_1_0_0_rc_2($copy)
                && is_callable($copy['init'] ?? null)
                && runs_here_1_0_0_rc_2($copy)
                && is_newer_1_0_0_rc_2($copy, $chosen)
            ) {
                $chosen = $copy;
            }
        }

        if (null !== $chosen) {
            ($chosen['init'])();
        }
    }

    /**
     * whether an entry of the copies is a copy of the core no tool rewrote,
     * with its version, as `with_this_copy_*()` of each version adds one
     *
     * @phpstan-assert-if-true array{
     *     namespace: string,
     *     version: string,
     *     ...
     * } $copy
     */
    function is_unprefixed_copy_1_0_0_rc_2(mixed $copy): bool
    {
        return is_array($copy)
            && unprefixed_namespace_1_0_0_rc_2() === ($copy['namespace'] ?? null)
            && is_string($copy['version'] ?? null);
    }

    /**
     * whether the copy is newer than the one chosen so far, where one is
     *
     * @param array{version: string} $copy
     * @param array{version: string}|null $chosen
     */
    function is_newer_1_0_0_rc_2(array $copy, ?array $chosen): bool
    {
        return null === $chosen
            || version_compare($copy['version'], $chosen['version'], '>');
    }

    /**
     * whether the site meets the PHP and wordpress minimums the copy states
     *
     * @param array<mixed> $copy
     */
    function runs_here_1_0_0_rc_2(array $copy): bool
    {
        $php       = $copy['requiredPhpVersion'] ?? null;
        $wordPress = $copy['requiredWordPressVersion'] ?? null;

        return is_string($php)
            && is_string($wordPress)
            && version_compare(PHP_VERSION, $php, '>=')
            && version_compare(get_bloginfo('version'), $wordPress, '>=');
    }

    /**
     * loads the classes of this copy and boots it
     */
    function boot_1_0_0_rc_2(): void
    {
        spl_autoload_register(load_class_1_0_0_rc_2(...), true, true);

        if (is_file(__DIR__ . '/vendor-prefixed/autoload.php')) {
            require_once __DIR__ . '/vendor-prefixed/autoload.php';
        }

        App\Infrastructure\CompositionRoot::boot();
    }

    /**
     * the classes of the core from this copy's `source/`, as PSR-4 maps them;
     * the libraries it bundles under `Vendor\` from its `vendor-prefixed/`,
     * or from the autoloader of the plugin or theme that prefixed them
     */
    function load_class_1_0_0_rc_2(string $class): void
    {
        $prefix = __NAMESPACE__ . '\\';

        if (
            ! str_starts_with($class, $prefix)
            || str_starts_with($class, $prefix . 'Vendor\\')
        ) {
            return;
        }

        $file = __DIR__ . '/source/'
            . str_replace('\\', '/', substr($class, strlen($prefix)))
            . '.php';

        if (is_file($file)) {
            require $file;
        }
    }
}
