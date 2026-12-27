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

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\ForgottenTarget;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Members;
use UnexpectedValueException;

/**
 * the values of the ledger as the wire carries them, and back:
 * selections, statuses and their entries, reports and their outcomes, refusals,
 * the owners of a hand-over, and the summary of a check.
 * the location of an owner goes as base64, since JSON holds no byte
 * of a path that is no UTF-8, and the ledger compares owners byte for byte
 *
 * @internal
 */
final class Shapes
{
    private function __construct() {}

    /**
     * @return array<string, mixed>
     */
    public static function encodeSelection(Selection $selection): array
    {
        return [
            'extensionIds' => self::encodeExtensionIds(
                $selection->extensions,
            ),
            'includesNetwork' => $selection->includesNetwork,
            'siteIds'         => self::encodeSiteIds($selection->sites),
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function decodeSelection(mixed $value): Selection
    {
        $fields    = Members::of($value, 'selection');
        $selection = Selection::everything()->withExtensions(
            self::decodeExtensionIds(
                $fields['extensionIds'] ?? null,
                'selection.extensionIds',
            ),
        );

        if (null !== ($fields['siteIds'] ?? null)) {
            try {
                $selection = $selection->withSites(
                    ...array_map(
                        static fn(int $id): SiteId => new SiteId($id),
                        Members::integers(
                            $fields['siteIds'],
                            'selection.siteIds',
                        ),
                    ),
                );
            } catch (InvalidArgumentException $exception) {
                throw new UnexpectedValueException(
                    'selection.siteIds: ' . $exception->getMessage(),
                    previous: $exception,
                );
            }
        }

        if (false === Members::boolean($fields, 'includesNetwork')) {
            $selection = $selection->withoutNetwork();
        }

        return $selection;
    }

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
     * @return array<string, mixed>
     */
    public static function encodeStatus(Status $status): array
    {
        return [
            'entries'  => array_map(self::encodeEntry(...), $status->entries),
            'refusals' => array_map(
                self::encodeRefusal(...),
                $status->refusals,
            ),
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function decodeStatus(mixed $value): Status
    {
        $fields = Members::of($value, 'status');

        return new Status(
            array_map(
                self::decodeEntry(...),
                Members::list($fields['entries'] ?? null, 'status.entries'),
            ),
            array_map(
                self::decodeRefusal(...),
                Members::list($fields['refusals'] ?? null, 'status.refusals'),
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function encodeStatusSummary(StatusSummary $status): array
    {
        return [
            'siteId'           => $status->siteId->value,
            'outstandingCount' => $status->outstandingCount,
            'failedCount'      => $status->failedCount,
            'invalidCount'     => $status->invalidCount,
            'refusalCount'     => $status->refusalCount,
            'checkTime'        => $status->checkTime?->getTimestamp(),
            'error'            => self::encodeNullableReason($status->error),
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function decodeStatusSummary(mixed $value): StatusSummary
    {
        $fields = Members::of($value, 'site status');

        return new StatusSummary(
            Members::siteId($fields, 'siteId'),
            Members::nullableInteger($fields, 'outstandingCount'),
            Members::nullableInteger($fields, 'failedCount'),
            Members::nullableInteger($fields, 'invalidCount'),
            Members::nullableInteger($fields, 'refusalCount'),
            Members::nullableMoment($fields, 'checkTime'),
            Members::nullableReason($fields, 'error'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function encodeMigrateReport(MigrateReport $report): array
    {
        return [
            'runId'      => $report->runId->value,
            'isComplete' => $report->isComplete(),
            'outcomes'   => array_map(
                self::encodeOutcome(...),
                $report->outcomes(),
            ),
            'refusals' => array_map(
                self::encodeRefusal(...),
                $report->refusals(),
            ),
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function decodeMigrateReport(mixed $value): MigrateReport
    {
        $fields = Members::of($value, 'report');

        return new MigrateReport(
            self::runId(Members::integer($fields, 'runId'), 'runId'),
            self::outcomes($fields),
            self::outcomeRefusals($fields),
            isComplete: Members::boolean($fields, 'isComplete'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function encodeRollBackReport(RollBackReport $report): array
    {
        return [
            'undoneRunId' => $report->undoneRunId?->value,
            'outcomes'    => array_map(
                self::encodeOutcome(...),
                $report->outcomes(),
            ),
            'refusals' => array_map(
                self::encodeRefusal(...),
                $report->refusals(),
            ),
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function decodeRollBackReport(mixed $value): RollBackReport
    {
        $fields = Members::of($value, 'report');

        return new RollBackReport(
            self::nullableRunId($fields, 'undoneRunId'),
            self::outcomes($fields),
            self::outcomeRefusals($fields),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function encodeRepair(RepairReport $repair): array
    {
        return [
            'realignedMigrationIds' => array_map(
                self::encodeMigrationId(...),
                $repair->realignedMigrationIds,
            ),
            'deletedMigrationIds' => array_map(
                self::encodeMigrationId(...),
                $repair->deletedMigrationIds,
            ),
            'forgottenTargets' => array_map(
                self::encodeForgottenTarget(...),
                $repair->forgottenTargets,
            ),
            'refusals' => array_map(
                self::encodeRefusal(...),
                $repair->refusals(),
            ),
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function decodeRepair(mixed $value): RepairReport
    {
        $fields = Members::of($value, 'repair');

        return new RepairReport(
            self::migrationIds($fields, 'realignedMigrationIds', 'repair'),
            self::migrationIds($fields, 'deletedMigrationIds', 'repair'),
            array_map(
                self::decodeForgottenTarget(...),
                Members::list(
                    $fields['forgottenTargets'] ?? null,
                    'repair.forgottenTargets',
                ),
            ),
            array_map(
                self::decodeRefusal(...),
                Members::list($fields['refusals'] ?? null, 'repair.refusals'),
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function encodeHandOver(HandOverReport $report): array
    {
        return [
            'extensionId'   => $report->extensionId->value,
            'previousOwner' => self::encodeOwner($report->previousOwner),
            'owner'         => self::encodeOwner($report->owner),
            'refusals'      => array_map(
                self::encodeRefusal(...),
                $report->refusals(),
            ),
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function decodeHandOver(mixed $value): HandOverReport
    {
        $fields = Members::of($value, 'handOver');

        return new HandOverReport(
            self::decodeExtensionId(
                Members::string($fields, 'extensionId'),
                'handOver.extensionId',
            ),
            self::decodeOwner(
                $fields['previousOwner'] ?? null,
                'handOver.previousOwner',
            ),
            self::decodeOwner($fields['owner'] ?? null, 'handOver.owner'),
            array_map(
                self::decodeRefusal(...),
                Members::list(
                    $fields['refusals'] ?? null,
                    'handOver.refusals',
                ),
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function encodeForget(ForgetReport $report): array
    {
        return [
            'extensionId'           => $report->extensionId->value,
            'forgottenMigrationIds' => array_map(
                self::encodeMigrationId(...),
                $report->forgottenMigrationIds,
            ),
            'forgottenOwner' => self::encodeOwner($report->forgottenOwner),
            'refusals'       => array_map(
                self::encodeRefusal(...),
                $report->refusals(),
            ),
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function decodeForget(mixed $value): ForgetReport
    {
        $fields = Members::of($value, 'forget');

        return new ForgetReport(
            self::decodeExtensionId(
                Members::string($fields, 'extensionId'),
                'forget.extensionId',
            ),
            self::migrationIds($fields, 'forgottenMigrationIds', 'forget'),
            self::decodeOwner(
                $fields['forgottenOwner'] ?? null,
                'forget.forgottenOwner',
            ),
            array_map(
                self::decodeRefusal(...),
                Members::list($fields['refusals'] ?? null, 'forget.refusals'),
            ),
        );
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function nullableRunId(array $fields, string $name): ?RunId
    {
        $value = Members::nullableInteger($fields, $name);

        return null === $value ? null : self::runId($value, $name);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    public static function nullableMigrationName(
        array $fields,
        string $name,
    ): ?MigrationName {
        $value = Members::nullableString($fields, $name);

        try {
            return null === $value ? null : new MigrationName($value);
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                $name . ': ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * the sites of a selection as the wire carries them
     *
     * @param list<SiteId>|null $siteIds null where no site is named
     *
     * @return list<int>|null null where no site is named
     */
    private static function encodeSiteIds(?array $siteIds): ?array
    {
        if (null === $siteIds) {
            return null;
        }

        return array_map(
            static fn(SiteId $siteId): int => $siteId->value,
            $siteIds,
        );
    }

    /**
     * @return array{
     *     code: string,
     *     parameters: array<string, string|int>,
     * }|null
     */
    private static function encodeNullableReason(?Reason $reason): ?array
    {
        return null === $reason ? null : Members::encodeReason($reason);
    }

    /**
     * @return array<string, mixed>
     */
    private static function encodeEntry(StatusEntry $entry): array
    {
        return [
            ...self::encodeMigrationId($entry->id->migrationId),
            ...self::encodeTarget($entry->id->target),
            'state'                => $entry->recordedState?->value,
            'isOnDisk'             => $entry->isOnDisk,
            'checksumMatches'      => $entry->checksumMatches,
            'runId'                => $entry->runId?->value,
            'startTime'            => $entry->startTime?->getTimestamp(),
            'finishTime'           => $entry->finishTime?->getTimestamp(),
            'durationMilliseconds' => $entry->durationMilliseconds,
            'error'                => self::encodeNullableReason($entry->error),
            'fileChecksum'         => $entry->fileChecksum?->value,
            'fileFailure'          => self::encodeNullableReason(
                $entry->fileFailure,
            ),
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    private static function decodeEntry(mixed $value): StatusEntry
    {
        $fields = Members::of($value, 'entry');

        return new StatusEntry(
            new EntryId(
                self::migrationId($fields, 'entry'),
                self::target($fields),
            ),
            self::recordedState($fields),
            isOnDisk: Members::boolean($fields, 'isOnDisk'),
            checksumMatches: Members::nullableBoolean(
                $fields,
                'checksumMatches',
            ),
            runId: self::nullableRunId($fields, 'runId'),
            startTime: Members::nullableMoment($fields, 'startTime'),
            finishTime: Members::nullableMoment($fields, 'finishTime'),
            durationMilliseconds: Members::nullableInteger(
                $fields,
                'durationMilliseconds',
            ),
            error: Members::nullableReason($fields, 'error'),
            fileChecksum: self::nullableChecksum($fields, 'fileChecksum'),
            fileFailure: Members::nullableReason($fields, 'fileFailure'),
        );
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    private static function nullableChecksum(
        array $fields,
        string $name,
    ): ?Checksum {
        $value = Members::nullableString($fields, $name);

        try {
            return null === $value ? null : new Checksum($value);
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                $name . ': ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function encodeForgottenTarget(
        ForgottenTarget $forgotten,
    ): array {
        return [
            ...self::encodeTarget($forgotten->target),
            'migrationCount' => $forgotten->migrationCount,
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    private static function decodeForgottenTarget(mixed $value): ForgottenTarget
    {
        $fields = Members::of($value, 'forgottenTarget');

        return new ForgottenTarget(
            self::target($fields),
            Members::integer($fields, 'migrationCount'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function encodeOutcome(Outcome $outcome): array
    {
        return [
            ...self::encodeMigrationId($outcome->migrationId),
            ...self::encodeTarget($outcome->target),
            'result'               => $outcome->result->value,
            'durationMilliseconds' => $outcome->durationMilliseconds,
            'error'                => self::encodeNullableReason($outcome->error),
            'messages'             => $outcome->messages,
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    private static function decodeOutcome(mixed $value): Outcome
    {
        $fields = Members::of($value, 'outcome');

        return new Outcome(
            self::migrationId($fields, 'outcome'),
            self::target($fields),
            Members::enum(Result::class, $fields, 'result'),
            Members::integer($fields, 'durationMilliseconds'),
            Members::nullableReason($fields, 'error'),
            Members::strings($fields['messages'] ?? null, 'outcome.messages'),
        );
    }

    /**
     * @return array{
     *     subject: string,
     *     reason: array{code: string, parameters: array<string, string|int>},
     *     targetKinds: list<string>,
     * }
     */
    private static function encodeRefusal(Refusal $refusal): array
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
    private static function decodeRefusal(mixed $value): Refusal
    {
        $fields = Members::of($value, 'refusal');

        return new Refusal(
            Members::string($fields, 'subject'),
            Members::decodeReason($fields['reason'] ?? null, 'refusal.reason'),
            Members::enums(
                TargetKind::class,
                $fields['targetKinds'] ?? null,
                'refusal.targetKinds',
            ),
        );
    }

    /**
     * @return array{targetKind: string, targetId: int}
     */
    private static function encodeTarget(Target $target): array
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
    private static function target(array $fields): Target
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

    /**
     * @return array{kind: string, location: string}|null
     */
    public static function encodeOwner(?Owner $owner): ?array
    {
        if (null === $owner) {
            return null;
        }

        return [
            'kind'     => $owner->kind->value,
            'location' => base64_encode($owner->location),
        ];
    }

    /**
     * @param string $what the member the owner is, as a refusal names it
     *
     * @throws UnexpectedValueException
     */
    public static function decodeOwner(mixed $value, string $what): ?Owner
    {
        if (null === $value) {
            return null;
        }

        $fields   = Members::of($value, $what);
        $kind     = Members::enum(OwnerKind::class, $fields, 'kind');
        $location = base64_decode(Members::string($fields, 'location'), true);

        if (false === $location) {
            throw new UnexpectedValueException(
                sprintf('%s.location: no base64', $what),
            );
        }

        return new Owner($kind, $location);
    }

    /**
     * @throws UnexpectedValueException
     */
    private static function runId(int $value, string $name): RunId
    {
        try {
            return new RunId($value);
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
    private static function recordedState(array $fields): ?State
    {
        if (null === ($fields['state'] ?? null)) {
            return null;
        }

        $state = Members::enum(State::class, $fields, 'state');

        if (! $state->isRecorded()) {
            throw new UnexpectedValueException(
                sprintf(
                    'state: a row of the ledger records no state %s',
                    $state->value,
                ),
            );
        }

        return $state;
    }

    /**
     * the outcomes of a report, in their order
     *
     * @param array<string, mixed> $fields
     *
     * @return list<Outcome>
     *
     * @throws UnexpectedValueException
     */
    private static function outcomes(array $fields): array
    {
        return array_map(
            self::decodeOutcome(...),
            Members::list($fields['outcomes'] ?? null, 'report.outcomes'),
        );
    }

    /**
     * the refusals of a report that tells its outcomes, in their order
     *
     * @param array<string, mixed> $fields
     *
     * @return list<Refusal>
     *
     * @throws UnexpectedValueException
     */
    private static function outcomeRefusals(array $fields): array
    {
        return array_map(
            self::decodeRefusal(...),
            Members::list($fields['refusals'] ?? null, 'report.refusals'),
        );
    }

    /**
     * @return array{extensionId: string, migrationName: string}
     */
    private static function encodeMigrationId(MigrationId $migrationId): array
    {
        return [
            'extensionId'   => $migrationId->extensionId->value,
            'migrationName' => $migrationId->migrationName->value,
        ];
    }

    /**
     * the migrations a member of a report lists, in their order
     *
     * @param array<string, mixed> $fields
     *
     * @return list<MigrationId>
     *
     * @throws UnexpectedValueException
     */
    private static function migrationIds(
        array $fields,
        string $name,
        string $report,
    ): array {
        $what = $report . '.' . $name;

        return array_map(
            static fn(mixed $id): MigrationId
                => self::migrationId(Members::of($id, $what), $what),
            Members::list($fields[$name] ?? null, $what),
        );
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws UnexpectedValueException
     */
    private static function migrationId(
        array $fields,
        string $what,
    ): MigrationId {
        try {
            return new MigrationId(
                new ExtensionId(Members::string($fields, 'extensionId')),
                new MigrationName(Members::string($fields, 'migrationName')),
            );
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                $what . ': ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }
}
