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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Wire;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Members;
use UnexpectedValueException;

/**
 * the values that the calls of several modules carry, as the wire has them,
 * and back: the ids of extensions, targets and refusals
 *
 * @internal
 */
final class Shapes
{
    private function __construct() {}

    /**
     * @param list<ExtensionId>|null $extensionIds null for every extension
     *
     * @return list<string>|null
     */
    public static function encodeExtensionIds(?array $extensionIds): ?array
    {
        if (null === $extensionIds) {
            return null;
        }

        return array_map(
            static fn(ExtensionId $extensionId): string => $extensionId->value,
            $extensionIds,
        );
    }

    /**
     * @param string $what the member, named in a failure
     *
     * @return list<ExtensionId>|null null for every extension
     *
     * @throws UnexpectedValueException
     */
    public static function decodeExtensionIds(
        mixed $value,
        string $what,
    ): ?array {
        if (null === $value) {
            return null;
        }

        return array_map(
            static fn(string $id): ExtensionId
                => self::decodeExtensionId($id, $what),
            Members::strings($value, $what),
        );
    }

    /**
     * @param string $what the member, named in a failure
     *
     * @throws UnexpectedValueException
     */
    public static function decodeExtensionId(
        string $value,
        string $what,
    ): ExtensionId {
        try {
            return new ExtensionId($value);
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                $what . ': ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * @return array{
     *     subject: string,
     *     reason: array{code: string, parameters: array<string, string|int>},
     *     targetKinds: list<string>,
     * }
     */
    public static function encodeRefusal(Refusal $refusal): array
    {
        return [
            'subject'     => $refusal->subject,
            'reason'      => Members::encodeReason($refusal->reason),
            'targetKinds' => array_map(
                static fn(TargetKind $kind): string => $kind->value,
                $refusal->targetKinds,
            ),
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function decodeRefusal(mixed $value): Refusal
    {
        $fields = Members::of($value, 'refusal');

        try {
            return Refusal::ofSubject(
                Members::string($fields, 'subject'),
                Members::decodeReason(
                    $fields['reason'] ?? null,
                    'refusal.reason',
                ),
                Members::enums(
                    TargetKind::class,
                    $fields['targetKinds'] ?? null,
                    'refusal.targetKinds',
                ),
            );
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                'refusal.subject: ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * @return array{targetKind: string, targetId: int}
     */
    public static function encodeTarget(Target $target): array
    {
        return [
            'targetKind' => $target->kind()->value,
            'targetId'   => $target->id(),
        ];
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function decodeTarget(array $fields): Target
    {
        $kind = Members::enum(TargetKind::class, $fields, 'targetKind');
        $id   = Members::integer($fields, 'targetId');

        try {
            return Target::of($kind, $id);
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                'targetId: ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }
}
