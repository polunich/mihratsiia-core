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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure\Cli;

use Closure;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\Json;
use Polunich\Mihratsiia\Core\Site\Application\ServeSentCall;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Codec;
use Throwable;
use UnexpectedValueException;

/**
 * `wp mihratsiia serve`, the side of a child process that answers the WP-CLI
 * process which started it for its site (`ChildProcesses`); not for operators.
 * it reads the call on its standard input and writes the envelope of the answer
 * as the last line of its standard output, a failure as much as a result,
 * so the parent reads why. what the work printed goes to the standard error,
 * which the parent passes on to the operator, and leaves the answer readable
 *
 * @internal
 */
final readonly class ServeCommand
{
    /**
     * the word WP-CLI knows the command by, below the namespace
     * of the core's commands: it is registered by this word,
     * and a parent process starts it by the same (`ChildProcesses`)
     */
    public const string NAME = 'serve';

    /**
     * @param Closure(): ServeSentCall $serveSentCall resolved
     *                                                when the command runs,
     *                                                after wordpress loaded
     * @param Closure(): Codec $codec resolved when the command runs,
     *                                with the kinds registered
     * @param resource $input
     * @param resource $output
     * @param resource $errors
     */
    public function __construct(
        private Closure $serveSentCall,
        private Closure $codec,
        private mixed $input = STDIN,
        private mixed $output = STDOUT,
        private mixed $errors = STDERR,
    ) {}

    /**
     * serves one call of another WP-CLI process, which started it for its site
     *
     * ## EXAMPLES
     *
     *     echo '{"kind":"<kind>","network":1,"site":1,"call":{}}' \
     *         | wp mihratsiia serve
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $input = (string) stream_get_contents($this->input);
        $codec = ($this->codec)();

        try {
            $sent = $codec->decodeCall(Json::decodeIfValid($input));
        } catch (UnexpectedValueException $exception) {
            $this->answer(
                $codec->failure(
                    new UnexpectedValueException(
                        'the call on the standard input is not one the Mihratsiia core reads: '
                            . $exception->getMessage(),
                    ),
                ),
            );

            return;
        }

        ob_start();

        try {
            $answer = $codec->result(
                $sent->call,
                ($this->serveSentCall)()($sent),
            );
        } catch (Throwable $exception) {
            $answer = $codec->failure($exception);
        } finally {
            $printed = trim((string) ob_get_clean());
        }

        if ('' !== $printed) {
            // the standard error of a child process, no file, written
            // as WP-CLI's own `WP_CLI::warning()` writes it
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
            fwrite(
                $this->errors,
                'Warning: printed while serving: ' . $printed . "\n",
            );
        }

        $this->answer($answer);
    }

    /**
     * a byte of no character, as code outside the core may put
     * in the message of a failure, is replaced rather than costing the answer
     *
     * @param array<string, mixed> $envelope
     */
    private function answer(array $envelope): void
    {
        // the standard output of a child process, no file, written
        // as WP-CLI's own `WP_CLI::out()` writes it
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        fwrite(
            $this->output,
            Json::encode($envelope, JSON_INVALID_UTF8_SUBSTITUTE) . "\n",
        );
    }
}
