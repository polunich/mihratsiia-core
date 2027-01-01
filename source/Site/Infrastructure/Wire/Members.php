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

use BackedEnum;
use DateTimeImmutable;
use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use UnexpectedValueException;

/**
 * the members of a value as the wire writes it, read strictly,
 * and the values of the shared kernel a call or an answer of any kind carries:
 * a reason, the limits, the origin, the ids. the wire is spoken only
 * between processes of one installation running one copy of the core,
 * so a member it does not read as expected is an error, never a default
 *
 * @internal
 */
final class Members
{
    private function __construct() {}

    /**
     * @return array{code: string, parameters: array<string, string|int>}
     */
    public static function encodeReason(Reason $reason): array
    {
        return ['code' => $reason->code, 'parameters' => $reason->parameters];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function decodeReason(mixed $value, string $what): Reason
    {
        $fields     = self::of($value, $what);
        $parameters = [];

        foreach (self::of(
            $fields['parameters'] ?? null,
            $what . '.parameters',
        ) as $name => $parameter) {
            if (! is_string($parameter) && ! is_int($parameter)) {
                throw new UnexpectedValueException(
                    sprintf(
                        '%s.parameters.%s: text or a number expected',
                        $what,
                        $name,
                    ),
                );
            }

            $parameters[$name] = $parameter;
        }

        $code = self::string($fields, 'code');

        if (! QualifiedName::isQualified($code)) {
            throw new UnexpectedValueException(
                sprintf('%s.code: a qualified name expected', $what),
            );
        }

        return new Reason($code, $parameters);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function nullableReason(array $fields, string $name): ?Reason
    {
        return null === ($fields[$name] ?? null)
            ? null
            : self::decodeReason($fields[$name], $name);
    }

    /**
     * @return array{lockWaitSeconds: int, timeLimitSeconds: float|null}
     */
    public static function encodeLimits(Limits $limits): array
    {
        return [
            'lockWaitSeconds'  => $limits->lockWaitSeconds,
            'timeLimitSeconds' => $limits->timeLimitSeconds,
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function decodeLimits(mixed $value): Limits
    {
        $fields    = self::of($value, 'limits');
        $lockWait  = self::integer($fields, 'lockWaitSeconds');
        $timeLimit = $fields['timeLimitSeconds'] ?? null;

        if (
            null !== $timeLimit
            && ! is_int($timeLimit)
            && ! is_float($timeLimit)
        ) {
            throw new UnexpectedValueException(
                'timeLimitSeconds is not a number',
            );
        }

        try {
            return new Limits(
                $lockWait,
                null === $timeLimit ? null : (float) $timeLimit,
            );
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * @return array{
     *     entryPoint: string,
     *     userId: int,
     *     trigger: string|null,
     *     applicationPasswordUuid: string|null,
     * }
     */
    public static function encodeOrigin(Origin $origin): array
    {
        return [
            'entryPoint'              => $origin->entryPoint->value,
            'userId'                  => $origin->userId,
            'trigger'                 => $origin->trigger?->value,
            'applicationPasswordUuid' => $origin->applicationPasswordUuid,
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function decodeOrigin(mixed $value): Origin
    {
        $fields = self::of($value, 'origin');

        try {
            return new Origin(
                self::enum(EntryPoint::class, $fields, 'entryPoint'),
                self::integer($fields, 'userId'),
                self::nullableEnum(Trigger::class, $fields, 'trigger'),
                self::nullableString($fields, 'applicationPasswordUuid'),
            );
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function jobId(array $fields, string $name): JobId
    {
        try {
            return new JobId(self::integer($fields, $name));
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                $name . ': ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function siteId(array $fields, string $name): SiteId
    {
        try {
            return new SiteId(self::integer($fields, $name));
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                $name . ': ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function networkId(array $fields, string $name): NetworkId
    {
        try {
            return new NetworkId(self::integer($fields, $name));
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                $name . ': ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * the members of a JSON object
     *
     * @return array<string, mixed>
     *
     * @throws UnexpectedValueException
     */
    public static function of(mixed $value, string $what): array
    {
        if (! is_array($value) || (array_is_list($value) && [] !== $value)) {
            throw new UnexpectedValueException(
                sprintf('the %s is not an object', $what),
            );
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @return list<mixed>
     *
     * @throws UnexpectedValueException
     */
    public static function list(mixed $value, string $what): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new UnexpectedValueException(
                sprintf('%s is not a list', $what),
            );
        }

        return $value;
    }

    /**
     * @return list<string>
     *
     * @throws UnexpectedValueException
     */
    public static function strings(mixed $value, string $what): array
    {
        $items = self::list($value, $what);

        foreach ($items as $item) {
            if (! is_string($item)) {
                throw new UnexpectedValueException(
                    sprintf('%s holds a value that is not a string', $what),
                );
            }
        }

        /** @var list<string> $items */
        return $items;
    }

    /**
     * @return list<int>
     *
     * @throws UnexpectedValueException
     */
    public static function integers(mixed $value, string $what): array
    {
        $items = self::list($value, $what);

        foreach ($items as $item) {
            if (! is_int($item)) {
                throw new UnexpectedValueException(
                    sprintf('%s holds a value that is not an integer', $what),
                );
            }
        }

        /** @var list<int> $items */
        return $items;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function string(array $fields, string $name): string
    {
        $value = $fields[$name] ?? null;

        if (! is_string($value)) {
            throw new UnexpectedValueException(
                sprintf('%s is not a string', $name),
            );
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function nullableString(array $fields, string $name): ?string
    {
        return null === ($fields[$name] ?? null)
            ? null
            : self::string($fields, $name);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function integer(array $fields, string $name): int
    {
        $value = $fields[$name] ?? null;

        if (! is_int($value)) {
            throw new UnexpectedValueException(
                sprintf('%s is not an integer', $name),
            );
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function nullableInteger(array $fields, string $name): ?int
    {
        return null === ($fields[$name] ?? null)
            ? null
            : self::integer($fields, $name);
    }

    /**
     * a moment travels as its seconds since the epoch,
     * which only the core reads
     *
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function moment(
        array $fields,
        string $name,
    ): DateTimeImmutable {
        return DateTimeImmutable::createFromTimestamp(
            self::integer($fields, $name),
        );
    }

    /**
     * a moment travels as its seconds since the epoch,
     * which only the core reads
     *
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function nullableMoment(
        array $fields,
        string $name,
    ): ?DateTimeImmutable {
        return null === ($fields[$name] ?? null)
            ? null
            : self::moment($fields, $name);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function boolean(array $fields, string $name): bool
    {
        $value = $fields[$name] ?? null;

        if (! is_bool($value)) {
            throw new UnexpectedValueException(
                sprintf('%s is not a boolean', $name),
            );
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function nullableBoolean(array $fields, string $name): ?bool
    {
        return null === ($fields[$name] ?? null)
            ? null
            : self::boolean($fields, $name);
    }

    /**
     * @template E of BackedEnum
     *
     * @param class-string<E> $enum
     *
     * @return list<E>
     *
     * @throws UnexpectedValueException
     */
    public static function enums(
        string $enum,
        mixed $value,
        string $what,
    ): array {
        $cases = [];

        foreach (self::strings($value, $what) as $item) {
            $case = $enum::tryFrom($item);

            if (null === $case) {
                throw new UnexpectedValueException(
                    sprintf('%s holds "%s", which is not known', $what, $item),
                );
            }

            $cases[] = $case;
        }

        return $cases;
    }

    /**
     * @template E of BackedEnum
     *
     * @param class-string<E> $enum
     * @param array<string, mixed> $fields
     *
     * @return E
     *
     * @throws UnexpectedValueException
     */
    public static function enum(
        string $enum,
        array $fields,
        string $name,
    ): BackedEnum {
        $value = $fields[$name] ?? null;

        if (! is_string($value)) {
            throw new UnexpectedValueException(
                sprintf('%s is not a string', $name),
            );
        }

        $case = $enum::tryFrom($value);

        if (null === $case) {
            throw new UnexpectedValueException(
                sprintf('%s "%s" is not known', $name, $value),
            );
        }

        return $case;
    }

    /**
     * @template E of BackedEnum
     *
     * @param class-string<E> $enum
     * @param array<string, mixed> $fields
     *
     * @return E|null
     *
     * @throws UnexpectedValueException
     */
    public static function nullableEnum(
        string $enum,
        array $fields,
        string $name,
    ): ?BackedEnum {
        return null === ($fields[$name] ?? null)
            ? null
            : self::enum($enum, $fields, $name);
    }
}
