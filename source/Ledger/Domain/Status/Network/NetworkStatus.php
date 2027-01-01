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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status\Network;

use LogicException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\RegisteredMigration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusPage;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * where every migration above the sites stands, those of the installation
 * and those of the network, whichever site registers its extension:
 * neither target belongs to a site, and a process loads the code of one.
 * each migration is told once, with a site that registers it.
 * an extension is refused where every site that registers it refuses it;
 * while one does not, a run of the two targets goes through that site,
 * and the status tells what that site brings.
 * a migration that waits for one of another extension is told
 * by a site whose run takes it, while there is one.
 * of several sites the lowest tells, and one that is blocked
 * or did not answer the last time only where there is no other
 *
 * @internal
 */
final readonly class NetworkStatus
{
    /**
     * @param array<string, RegisteredExtension> $telling by the key
     *                                                    of each entry
     *                                                    (`EntryId::key()`),
     *                                                    the extension
     *                                                    as the site that tells
     *                                                    it registers it
     * @param list<RegisteredExtension> $refused each extension whose refusal
     *                                           is told, as the site
     *                                           that tells it registers it
     * @param array<string, SiteId> $takingSites by the key of each entry
     *                                           a run takes, the site
     *                                           whose run takes it
     */
    private function __construct(
        public Status $status,
        private array $telling,
        private array $refused,
        private array $takingSites,
    ) {}

    /**
     * @param list<RegisteredExtension> $registered each extension
     *                                              as each site that registers
     *                                              it another way
     *                                              does; the status
     *                                              tells the extensions
     *                                              in the order first given
     */
    public static function of(array $registered): self
    {
        $byExtension = [];

        foreach ($registered as $extension) {
            $byExtension[$extension->extensionId->value][] = $extension;
        }

        $entries  = [];
        $refusals = [];
        $telling  = [];
        $refused  = [];
        $waits    = [];

        foreach ($byExtension as $forms) {
            usort($forms, self::bySite(...));

            $unrefused = array_values(
                array_filter(
                    $forms,
                    static fn(RegisteredExtension $form): bool
                        => ! $form->isRefused,
                ),
            );

            $isRefused = [] === $unrefused;

            foreach (self::told(
                $isRefused ? $forms : $unrefused,
            ) as [$entry, $form]) {
                $entries[]                  = $entry;
                $telling[$entry->id->key()] = $form;

                if ($form->holdsBack($entry)) {
                    array_push($waits, ...$form->waits);
                }
            }

            // the first site whose refusal holds a migration
            // above the sites back
            $refusing = array_find(
                $forms,
                static fn(RegisteredExtension $form): bool
                    => null !== $form->refusal,
            );

            if ($isRefused && null !== $refusing?->refusal) {
                $refusals[] = $refusing->refusal;
                $refused[]  = $refusing;
            }
        }

        [$taken, $takingSites] = self::taken(array_values($telling));

        return new self(
            new Status(
                $entries,
                [...$refusals, ...Refusal::distinct($waits)],
                $taken,
            ),
            $telling,
            $refused,
            $takingSites,
        );
    }

    /**
     * what a run of the two targets takes, going through the sites
     * that tell a migration, one after the other
     *
     * @param list<RegisteredExtension> $telling
     *
     * @return array{list<StatusEntry>, array<string, SiteId>} each once,
     *                                                         and by its key
     *                                                         the site
     *                                                         that takes it
     */
    private static function taken(array $telling): array
    {
        usort(
            $telling,
            static fn(
                RegisteredExtension $left,
                RegisteredExtension $right,
            ): int => $left->siteId->value <=> $right->siteId->value,
        );

        $taken = [];
        $sites = [];

        foreach ($telling as $form) {
            foreach ($form->taken as $entry) {
                $key = $entry->id->key();

                $taken[$key] ??= $entry;
                $sites[$key] ??= $form->siteId;
            }
        }

        return [array_values($taken), $sites];
    }

    /**
     * the migrations a query of their fields (`StatusEntryFields`) keeps,
     * each with the site that registers it
     *
     * @throws LogicException never: the status tells each entry of the page
     */
    public function page(Query $query): StatusPage
    {
        return $this->status->page($query, $this->registered(...));
    }

    /**
     * what a migrate run of the two targets takes where:
     * on the site that registers each migration the run considers
     * (`StatusEntry::isConsidered()`) of an extension that is not refused,
     * that extension with those that run before it there,
     * so that one of them that fails stops it as on any run;
     * a migration that waits is taken there as well,
     * and each extension refused on the site that tells why,
     * so that the run tells of both
     */
    public function migratePlan(): NetworkPlan
    {
        $taken = $this->refused;

        foreach ($this->status->consideredEntries() as $entry) {
            $form = $this->telling($entry);

            if (! $form->isRefused) {
                $taken[] = $form;
            }
        }

        $bySite = [];

        foreach ($taken as $form) {
            $siteId          = $form->siteId->value;
            $bySite[$siteId] = [
                ...$bySite[$siteId] ?? [],
                $form->extensionId,
                ...$form->precedingIds,
            ];
        }

        return new NetworkPlan($bySite);
    }

    /**
     * what a repair of the two targets takes where: each extension
     * on the site that registers an invalid migration of it. an extension
     * refused over files or an owner that keep its migrations from being read
     * is taken on the site that tells why, so that the repair tells it as well
     *
     * @param MigrationName|null $migrationName one migration,
     *                                          null for every one
     */
    public function repairPlan(?MigrationName $migrationName): NetworkPlan
    {
        $bySite = [];

        foreach ($this->status->invalidEntries() as $entry) {
            $name = $entry->id->migrationId->migrationName;

            if (null === $migrationName || $migrationName->equals($name)) {
                $form = $this->telling($entry);

                $bySite[$form->siteId->value][] = $form->extensionId;
            }
        }

        foreach ($this->refused as $form) {
            if (! $this->tells($form->extensionId)) {
                $bySite[$form->siteId->value][] = $form->extensionId;
            }
        }

        return new NetworkPlan($bySite);
    }

    /**
     * the site that tells the migration, or, for one the status leaves out,
     * the site whose run takes it: a run of some extensions takes
     * the migrations of others that they need
     *
     * @throws LogicException when the status tells no such migration
     */
    private function registered(StatusEntry $entry): RegisteredMigration
    {
        $key    = $entry->id->key();
        $siteId = isset($this->telling[$key])
            ? $this->telling[$key]->siteId
            : $this->takingSites[$key] ?? null;

        if (null === $siteId) {
            throw self::untold($entry);
        }

        return new RegisteredMigration($entry, $siteId);
    }

    /**
     * @throws LogicException when the status tells no such migration
     */
    private function telling(StatusEntry $entry): RegisteredExtension
    {
        $form = $this->telling[$entry->id->key()] ?? null;

        if (null === $form) {
            throw self::untold($entry);
        }

        return $form;
    }

    private static function untold(StatusEntry $entry): LogicException
    {
        return new LogicException(sprintf(
            'the status of the network tells no migration %s',
            $entry->id->label(),
        ));
    }

    /**
     * whether the status tells a migration of the extension
     */
    private function tells(ExtensionId $extensionId): bool
    {
        return array_any(
            $this->telling,
            static fn(RegisteredExtension $form): bool
                => $form->extensionId->equals($extensionId),
        );
    }

    /**
     * the lowest site first,
     * then those no process of which is expected to answer
     */
    private static function bySite(
        RegisteredExtension $left,
        RegisteredExtension $right,
    ): int {
        return [! $left->isReached, $left->siteId->value]
            <=> [! $right->isReached, $right->siteId->value];
    }

    /**
     * each migration once on each target:
     * told by the first site that has its file,
     * before one whose run leaves it out by one whose run takes it,
     * and one no site has the file of by the first that has a row of it
     *
     * @param list<RegisteredExtension> $forms those of one extension,
     *                                         in the order of `bySite()`
     *
     * @return list<array{StatusEntry, RegisteredExtension}> the installation
     *                                                       first,
     *                                                       on each target
     *                                                       the migrations
     *                                                       with a file,
     *                                                       then those without,
     *                                                       in the order
     *                                                       of the names,
     *                                                       as the status
     *                                                       of one site
     *                                                       tells them
     */
    private static function told(array $forms): array
    {
        $withFile = [];
        $gone     = [];

        foreach ($forms as $form) {
            foreach ($form->entries as $entry) {
                $name = $entry->id->migrationId->migrationName->value;

                if (! $entry->isOnDisk) {
                    $gone[$name][$entry->id->key()] ??= [$entry, $form];

                    continue;
                }

                if (self::isToldBy($form, $entry, $withFile[$name] ?? null)) {
                    $withFile[$name] = [$entry, $form];
                }
            }
        }

        $told = [
            ...array_values($withFile),
            ...array_merge(
                ...array_map(
                    array_values(...),
                    array_values(array_diff_key($gone, $withFile)),
                ),
            ),
        ];

        usort(
            $told,
            static fn(array $left, array $right): int
                => self::compared($left[0], $right[0]),
        );

        return $told;
    }

    /**
     * whether the site tells the migration, whose file it has, in place
     * of the one that told it before: its run takes it
     * where that of the other leaves it out
     *
     * @param array{StatusEntry, RegisteredExtension}|null $told null where
     *                                                           none did
     */
    private static function isToldBy(
        RegisteredExtension $form,
        StatusEntry $entry,
        ?array $told,
    ): bool {
        if (null === $told) {
            return true;
        }

        [$toldEntry, $toldForm] = $told;

        return $toldForm->holdsBack($toldEntry) && ! $form->holdsBack($entry);
    }

    /**
     * the names compare by their bytes, as a directory is listed
     */
    private static function compared(StatusEntry $left, StatusEntry $right): int
    {
        $order = [$left->id->target->kind()->depth(), ! $left->isOnDisk]
            <=> [$right->id->target->kind()->depth(), ! $right->isOnDisk];

        if (0 !== $order) {
            return $order;
        }

        return strcmp(
            $left->id->migrationId->migrationName->value,
            $right->id->migrationId->migrationName->value,
        );
    }
}
