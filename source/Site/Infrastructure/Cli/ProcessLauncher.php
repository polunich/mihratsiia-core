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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure\Cli;

use Override;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use WP_CLI;
use WP_CLI\Utils;

/**
 * starts the same WP-CLI the current process runs (`Utils\get_php_binary()`
 * and the script in `$argv[0]`, as `WP_CLI::runcommand()` does),
 * with the runtime arguments of the current process such as `--path`
 * or `--allow-root`, and `--url` of the given site in place of the current one.
 *
 * `WP_CLI::runcommand()` is not used: it prepends the current runtime arguments
 * and drops one only when the command consists of that argument alone,
 * so a second `--url` would follow the first,
 * and it hands the child its own standard input. `WP_CLI::launch()`
 * and `launch_self()` start the child with an empty environment,
 * where a `wp-config.php` that reads its database from the environment connects
 * nowhere; `Utils\proc_open_compat()` refuses an argument list on windows.
 * so this calls `proc_open()` itself, which plugin check forbids:
 * the class runs under WP-CLI alone, whose commands the core registers
 * only there. the process gets an argument list, not a shell line,
 * so no argument is ever interpreted
 */
final readonly class ProcessLauncher implements Launcher
{
    /**
     * the input is written whole and closed before the output is read:
     * the process reads it all before it answers,
     * so neither side waits on the other. what can keep a process from starting
     * is checked before WP-CLI is asked anything
     */
    #[Override]
    public function launch(
        string $siteUrl,
        array $arguments,
        string $input,
    ): Launch {
        // PHP 8 treats a function its configuration disables
        // as one that does not exist
        if (! function_exists('proc_open')) {
            throw UnreachedException::processesDisabled($siteUrl);
        }

        $script  = self::script($siteUrl);
        $command = [
            Utils\get_php_binary(),
            $script,
            ...self::runtimeArguments(),
            '--url=' . $siteUrl,
            ...$arguments,
        ];

        $pipes = [];
        // runs under WP-CLI alone,
        // to start WP-CLI for another site with an argument list
        // and its environment; WP-CLI offers no other way (see the class)
        // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found
        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR],
            $pipes,
        );

        if (! is_resource($process) || ! isset($pipes[0], $pipes[1])) {
            throw UnreachedException::processNotStarted($siteUrl);
        }

        // the pipes of a child process, no files WP_Filesystem could write
        // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fwrite($pipes[0], $input);
        fclose($pipes[0]);

        $output = (string) stream_get_contents($pipes[1]);

        fclose($pipes[1]);
        // phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        // phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fclose

        return new Launch(proc_close($process), $output);
    }

    /**
     * @throws UnreachedException when `$argv[0]` names no script
     */
    private static function script(string $siteUrl): string
    {
        $argv = $GLOBALS['argv'] ?? null;

        if (! is_array($argv) || ! isset($argv[0]) || ! is_string($argv[0])) {
            throw UnreachedException::programUnknown($siteUrl);
        }

        return $argv[0];
    }

    /**
     * @return list<string> every runtime argument of the current
     *                      process but `--url`
     */
    private static function runtimeArguments(): array
    {
        $argv = $GLOBALS['argv'] ?? [];

        if (! is_array($argv)) {
            return [];
        }

        $words = array_values(
            array_filter(array_slice($argv, 1), is_string(...)),
        );

        return self::asArguments(
            WP_CLI::get_configurator()->parse_args($words)[2],
        );
    }

    /**
     * the runtime configuration as WP-CLI parsed it,
     * whose values it does not type: a flag comes back as true or false,
     * so every value is checked
     *
     * @param array<string, mixed> $runtime
     *
     * @return list<string>
     */
    private static function asArguments(array $runtime): array
    {
        $arguments = [];

        foreach ($runtime as $key => $value) {
            if ('url' === $key || 'blog' === $key) {
                continue;
            }

            foreach (is_array($value) ? $value : [$value] as $single) {
                $arguments[] = self::asArgument($key, $single);
            }
        }

        return $arguments;
    }

    private static function asArgument(string $key, mixed $value): string
    {
        if (is_bool($value)) {
            return ($value ? '--' : '--no-') . $key;
        }

        return sprintf('--%s=%s', $key, is_scalar($value) ? (string) $value : '');
    }
}
