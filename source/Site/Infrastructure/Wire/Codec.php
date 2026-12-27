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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure\Wire;

use Closure;
use LogicException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Site\Application\ServeHere;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Domain\SentCall;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use Throwable;
use UnexpectedValueException;

/**
 * a call to the process of a site and its answer as plain arrays,
 * for JSON, and back: one protocol whichever way the call travels,
 * a loopback request or a child process.
 * a call is `{"kind": ..., "network": ..., "site": ..., "call": ...}`,
 * the network the one the sender acts for, the site the one the call is for,
 * the members of the call written by the codec of its kind (`CallCodec`);
 * the answer is one envelope, `{"result": ...}`
 * or `{"error": {"code": ..., "message": ..., "reason": ...}}`,
 * the result written by the same codec,
 * the code of an error the kind of failure the process met (`Failures`),
 * and the reason why where it explains one,
 * so the caller throws what the process threw,
 * as it would serving the call itself (`Processes`).
 * it is spoken only between processes of one installation running one copy
 * of the core, so a value it does not know is an error, never a default
 *
 * @internal
 */
final class Codec
{
    /**
     * each codec by its kind, as closures that hand it a call and an answer
     * of its classes alone: a codec of one class is no codec of every call,
     * so the registry keeps no codec typed as one
     *
     * @var array<string, array{
     *     encodeCall: Closure(Call<object>): array<string, mixed>,
     *     decodeCall: Closure(array<string, mixed>): Call<object>,
     *     encodeAnswer: Closure(Call<object>, object): mixed,
     *     decodeAnswer: Closure(mixed): object,
     * }>
     */
    private array $codecs = [];

    /**
     * @var array<string, class-string> the class of the calls of each kind
     */
    private array $callClasses = [];

    public function __construct(
        public readonly Failures $failures = new Failures(),
    ) {}

    /**
     * @template C of Call<A>
     * @template A of object
     *
     * @param CallCodec<C, A> $codec
     *
     * @throws LogicException when the kind is no qualified name
     *                        (`QualifiedName`), or a codec of the kind
     *                        is registered already
     */
    public function register(CallCodec $codec): void
    {
        $kind  = $codec->kind();
        $class = $codec->callClass();

        QualifiedName::check($kind);

        if (isset($this->codecs[$kind])) {
            throw new LogicException(
                sprintf(
                    'a codec of the calls of the kind "%s" is registered already',
                    $kind,
                ),
            );
        }

        $this->callClasses[$kind] = $class;
        $this->codecs[$kind]      = [
            'encodeCall' => static fn(Call $call): array
                => $codec->encodeCall(self::narrowed($kind, $class, $call)),
            'decodeCall'   => $codec->decodeCall(...),
            'encodeAnswer' => static fn(Call $call, object $answer): mixed
                => self::encodedAnswer(
                    $codec,
                    $kind,
                    $class,
                    $call,
                    $answer,
                ),
            'decodeAnswer' => $codec->decodeAnswer(...),
        ];
    }

    /**
     * the call as one of the class the codec of the kind writes
     *
     * @template C of Call<object>
     *
     * @param class-string<C> $class
     * @param Call<object> $call
     *
     * @return C
     *
     * @throws LogicException when the call is of another class
     */
    private static function narrowed(
        string $kind,
        string $class,
        Call $call,
    ): Call {
        if (! $call instanceof $class) {
            throw new LogicException(
                sprintf(
                    'a %s reached the codec of the kind "%s", which writes %s',
                    $call::class,
                    $kind,
                    $class,
                ),
            );
        }

        return $call;
    }

    /**
     * @template C of Call<A>
     * @template A of object
     *
     * @param CallCodec<C, A> $codec
     * @param class-string<C> $class
     * @param Call<object> $call
     *
     * @throws LogicException when the call is of another class
     *                        than the codec writes,
     *                        or the answer of another than the call's
     */
    private static function encodedAnswer(
        CallCodec $codec,
        string $kind,
        string $class,
        Call $call,
        object $answer,
    ): mixed {
        $answerClass = self::narrowed($kind, $class, $call)->answerClass();

        if (! $answer instanceof $answerClass) {
            throw new LogicException(
                sprintf(
                    'a %s is no answer of a %s',
                    $answer::class,
                    $call::class,
                ),
            );
        }

        return $codec->encodeAnswer($answer);
    }

    /**
     * fails where a class of call served in this process has no codec
     * to travel to the process of another site by, or a codec writes calls
     * that no handler serves, once every module registered
     *
     * @throws LogicException naming the classes with no codec
     *                        and the kinds with no handler
     */
    public function verify(ServeHere $serveHere): void
    {
        $served     = $serveHere->callClasses();
        $unwritten  = array_diff($served, $this->callClasses);
        $unanswered = array_keys(array_diff($this->callClasses, $served));
        $defects    = [];

        if ([] !== $unwritten) {
            $defects[] = sprintf(
                'no codec writes the calls of %s',
                implode(', ', $unwritten),
            );
        }

        if ([] !== $unanswered) {
            $defects[] = sprintf(
                'no handler serves the calls of the kind %s',
                implode(', ', array_map(
                    static fn(string $kind): string => '"' . $kind . '"',
                    $unanswered,
                )),
            );
        }

        if ([] !== $defects) {
            throw new LogicException(implode('; ', $defects));
        }
    }

    /**
     * @param SentCall<object> $sent
     *
     * @return array{
     *     kind: string,
     *     network: int,
     *     site: int,
     *     call: array<string, mixed>,
     * }
     *
     * @throws LogicException when no codec writes the kind
     */
    public function encodeCall(SentCall $sent): array
    {
        $kind = $sent->call->kind();

        return [
            'kind'    => $kind,
            'network' => $sent->networkId->value,
            'site'    => $sent->siteId->value,
            'call'    => $this->codec($kind)['encodeCall']($sent->call),
        ];
    }

    /**
     * @return SentCall<object>
     *
     * @throws UnexpectedValueException when the value is no call of a kind
     *                                  a codec writes
     */
    public function decodeCall(mixed $value): SentCall
    {
        $fields = Members::of($value, 'call');
        $kind   = Members::string($fields, 'kind');

        if (! isset($this->codecs[$kind])) {
            throw new UnexpectedValueException(
                sprintf('kind "%s" is not known', $kind),
            );
        }

        return new SentCall(
            Members::networkId($fields, 'network'),
            Members::siteId($fields, 'site'),
            $this->codecs[$kind]['decodeCall'](
                Members::of($fields['call'] ?? null, 'call.call'),
            ),
        );
    }

    /**
     * the envelope of what the process answered the call
     *
     * @param Call<object> $call
     *
     * @return array{result: mixed}
     *
     * @throws LogicException when no codec writes the kind,
     *                        or the answer is not of the call's class
     */
    public function result(Call $call, object $answer): array
    {
        return [
            'result' => $this->codec($call->kind())['encodeAnswer'](
                $call,
                $answer,
            ),
        ];
    }

    /**
     * the envelope of why the process did not answer: the kind of its failure,
     * its words, and its reason where it explains one (`Explained`)
     *
     * @return array{error: array<string, mixed>}
     */
    public function failure(Throwable $exception): array
    {
        return ['error' => [
            'code'    => $this->failures->code($exception),
            'message' => $exception->getMessage(),
            ...self::reasonMember($exception),
        ]];
    }

    /**
     * whether the value is an envelope at all, a result or a failure
     * with the code of its kind, rather than JSON another source answered
     * in place of the site, as a proxy does
     */
    public static function isEnvelope(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        $error = $value['error'] ?? null;

        return array_key_exists('result', $value)
            || (is_array($error) && is_string($error['code'] ?? null));
    }

    /**
     * the answer an envelope holds for the call
     *
     * @template A of object
     *
     * @param Call<A> $call
     * @param string $address where the answer came from, named in a failure
     *
     * @return A
     *
     * @throws Explained what the work explained in the process,
     *                   a held lock among it
     * @throws LockUnavailableException when the lock failed the process
     * @throws DatabaseException when the core's tables failed the process
     * @throws ListenerFailedException when a listener of the core's actions
     *                                 failed the process
     * @throws UnreachedException when it answered with nothing this reads
     * @throws LogicException when the process met a defect,
     *                        or the codec read another class
     */
    public function answer(Call $call, mixed $envelope, string $address): object
    {
        try {
            $fields = Members::of($envelope, 'answer');

            if (array_key_exists('error', $fields)) {
                $error = Members::of($fields['error'], 'error');

                throw $this->failures->rebuild(
                    Members::string($error, 'code'),
                    Members::string($error, 'message'),
                    Members::nullableReason($error, 'reason'),
                    $address,
                );
            }

            $answer = $this->codec($call->kind())['decodeAnswer'](
                $fields['result'] ?? null,
            );
        } catch (UnexpectedValueException $exception) {
            throw UnreachedException::malformed(
                $address,
                $exception->getMessage(),
                $exception,
            );
        }

        $answerClass = $call->answerClass();

        if (! $answer instanceof $answerClass) {
            throw new LogicException(
                sprintf(
                    'an answer read as %s is a %s',
                    $answerClass,
                    $answer::class,
                ),
            );
        }

        return $answer;
    }

    /**
     * @return array{
     *     encodeCall: Closure(Call<object>): array<string, mixed>,
     *     decodeCall: Closure(array<string, mixed>): Call<object>,
     *     encodeAnswer: Closure(Call<object>, object): mixed,
     *     decodeAnswer: Closure(mixed): object,
     * }
     *
     * @throws LogicException when no codec writes the kind
     */
    private function codec(string $kind): array
    {
        $codec = $this->codecs[$kind] ?? null;

        if (null === $codec) {
            throw new LogicException(
                sprintf('no codec writes the calls of the kind "%s"', $kind),
            );
        }

        return $codec;
    }

    /**
     * the member of the error that holds the reason the failure explains,
     * none where it explains none
     *
     * @return array<string, mixed>
     */
    private static function reasonMember(Throwable $exception): array
    {
        if ($exception instanceof Explained) {
            return ['reason' => Members::encodeReason($exception->reason)];
        }

        return [];
    }
}
