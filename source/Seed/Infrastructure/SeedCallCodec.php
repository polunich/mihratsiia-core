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

namespace Polunich\Mihratsiia\Core\Seed\Infrastructure;

use InvalidArgumentException;
use Override;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Wire\Shapes;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedId;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedName;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\SeedCall;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\SeedReport;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\State;
use Polunich\Mihratsiia\Core\Seed\Domain\Selection\SeedSelection;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\CallCodec;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Members;
use UnexpectedValueException;

/**
 * the call that runs what a job has left of its seeds, and its answer,
 * as the wire carries them
 *
 * @internal
 *
 * @implements CallCodec<SeedCall, SeedReport>
 */
final readonly class SeedCallCodec implements CallCodec
{
    #[Override]
    public function kind(): string
    {
        return SeedCall::KIND;
    }

    #[Override]
    public function callClass(): string
    {
        return SeedCall::class;
    }

    #[Override]
    public function encodeCall(Call $call): array
    {
        return [
            'siteId'       => $call->siteId->value,
            'extensionIds' => Shapes::encodeExtensionIds(
                $call->selection->extensions,
            ),
            'seedName' => $call->selection->seedName?->value,
            'limits'   => Members::encodeLimits($call->limits),
            'jobId'    => $call->jobId->value,
        ];
    }

    #[Override]
    public function decodeCall(array $fields): SeedCall
    {
        return new SeedCall(
            Members::siteId($fields, 'siteId'),
            self::selection($fields),
            Members::decodeLimits($fields['limits'] ?? null),
            Members::jobId($fields, 'jobId'),
        );
    }

    #[Override]
    public function encodeAnswer(object $answer): mixed
    {
        return [
            'isComplete' => $answer->isComplete,
            'outcomes'   => array_map(
                self::encodeOutcome(...),
                $answer->outcomes,
            ),
            'refusals' => array_map(
                Shapes::encodeRefusal(...),
                $answer->refusals,
            ),
        ];
    }

    #[Override]
    public function decodeAnswer(mixed $value): SeedReport
    {
        $fields = Members::of($value, 'report');

        return new SeedReport(
            array_map(
                self::decodeOutcome(...),
                Members::list($fields['outcomes'] ?? null, 'report.outcomes'),
            ),
            array_map(
                Shapes::decodeRefusal(...),
                Members::list($fields['refusals'] ?? null, 'report.refusals'),
            ),
            isComplete: Members::boolean($fields, 'isComplete'),
        );
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    private static function selection(array $fields): SeedSelection
    {
        $extensionIds = Shapes::decodeExtensionIds(
            $fields['extensionIds'] ?? null,
            'extensionIds',
        );
        $seedName = Members::nullableString($fields, 'seedName');

        try {
            return new SeedSelection(
                $extensionIds,
                null === $seedName ? null : new SeedName($seedName),
            );
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                'seedName: ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function encodeOutcome(Outcome $outcome): array
    {
        return [
            'extensionId' => $outcome->seedId->extensionId->value,
            'seedName'    => $outcome->seedId->seedName->value,
            ...Shapes::encodeTarget($outcome->target),
            'state'      => $outcome->state->value,
            'startTime'  => $outcome->startTime->getTimestamp(),
            'finishTime' => $outcome->finishTime?->getTimestamp(),
            'error'      => self::encodeError($outcome->error),
            'messages'   => $outcome->messages,
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    private static function decodeOutcome(mixed $value): Outcome
    {
        $fields = Members::of($value, 'outcome');

        return new Outcome(
            self::seedId($fields),
            Shapes::decodeTarget($fields),
            Members::enum(State::class, $fields, 'state'),
            Members::moment($fields, 'startTime'),
            Members::nullableMoment($fields, 'finishTime'),
            Members::nullableReason($fields, 'error'),
            Members::strings($fields['messages'] ?? null, 'outcome.messages'),
        );
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    private static function seedId(array $fields): SeedId
    {
        $extensionId = Shapes::decodeExtensionId(
            Members::string($fields, 'extensionId'),
            'outcome.extensionId',
        );

        try {
            return new SeedId(
                $extensionId,
                new SeedName(Members::string($fields, 'seedName')),
            );
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                'outcome.seedName: ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * @return array{code: string, parameters: array<string, string|int>}|null
     */
    private static function encodeError(?Reason $error): ?array
    {
        return null === $error ? null : Members::encodeReason($error);
    }
}
