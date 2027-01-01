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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Owners;

use LogicException;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverReport;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InstalledCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;

/**
 * one owner to each extension id for the installation,
 * whose networks share its code: the plugin, must-use plugin
 * or theme whose code first ran a migrate, rollback or repair of it,
 * since the ledger's rows of the id hold what that code applied,
 * or the one a hand-over named.
 * code that registers the id from elsewhere is refused while the owner kept
 * is installed, two products sharing one id, and while it is gone,
 * the same product moved or another reusing the id of a removed one,
 * until a hand-over on a site where that code is active names it the owner
 * (`handOver()`), or the rows of the removed one are forgotten
 * with their owner (`refusalToForget()`, `forget()`).
 * a refusal names the site whose code registers the id:
 * the site of the process, which sees the code of its own site alone,
 * or the site whose record of that code another process reads
 *
 * @internal
 */
final readonly class Ownership
{
    /**
     * an extension id that code of the process registers, whose rows a forget
     * would leave to that code to apply again: `extension`, `address`,
     * that of the site whose process refused it
     */
    public const string REGISTERED
        = Area::NAMESPACE_NAME . '/extension registered';

    /**
     * an extension id whose owner kept is installed, and is none
     * of the owners that leave: `extension`, `ownerKind`, `ownerLocation`
     */
    public const string OWNER_INSTALLED = Area::NAMESPACE_NAME
        . '/extension owner installed';

    public function __construct(
        private Owners $owners,
        private InstalledCode $installedCode,
        private Sites $sites,
        private SiteDirectory $siteDirectory,
    ) {}

    /**
     * the extensions that code other than their owner registers,
     * and those whose code is not installed where wordpress loads it from
     *
     * @param list<Extension> $extensions
     * @param SiteId|null $registeringSite the site whose code registers
     *                                     them, null for the site
     *                                     of the process
     *
     * @return array<string, Refusal> by extension id, in the order given
     *
     * @throws DatabaseException
     */
    public function refusals(
        array $extensions,
        ?SiteId $registeringSite = null,
    ): array {
        return self::refused(
            $this->checked($extensions, $registeringSite)[1],
        );
    }

    /**
     * the refusals of `refusals()`, the owner of every other extension
     * that has none kept recorded first; a write of the ledger's rows
     * of the extensions comes after it. processes of two networks may claim
     * one id at once: the one that comes second is told by the owner kept
     *
     * @param list<Extension> $extensions
     *
     * @return array<string, Refusal> by extension id, in the order given
     *
     * @throws DatabaseException
     */
    public function claim(array $extensions): array
    {
        [$unkept, $failures] = $this->checked($extensions);
        $isSettled           = true;

        foreach ($unkept as [$extension, $owner]) {
            $isSettled = $this->owners->add($extension->id, $owner)
                && $isSettled;
        }

        return $isSettled
            ? self::refused($failures)
            : $this->claim($extensions);
    }

    /**
     * hands the id of the extension over to the code that registers it,
     * the operator stating that code is the same product, moved:
     * from an owner kept that is gone, or to it where none is kept.
     * it refuses code that is not installed, and an owner kept
     * that is installed and is other code, two products sharing one id;
     * an id that already belongs to that code is left as it is.
     * call it under the lock of the installation (`InstallationLock`)
     *
     * @throws DatabaseException
     */
    public function handOver(Extension $extension): HandOverReport
    {
        try {
            $owner = $extension->owner($this->installedCode);
        } catch (InvalidExtensionException $exception) {
            return HandOverReport::refused(
                $extension->id,
                Refusal::ofExtension(
                    $extension->id,
                    $exception->reason,
                ),
            );
        }

        $keptOwner = $this->keptUnlessAdded($extension, $owner);

        if (null !== $keptOwner && ! $keptOwner->equals($owner)) {
            if ($this->installedCode->isInstalled($keptOwner)) {
                return HandOverReport::refused(
                    $extension->id,
                    Refusal::ofExtension(
                        $extension->id,
                        InvalidExtensionException::ownedByAnother(
                            $extension->id,
                            $keptOwner,
                            $owner,
                            $this->siteAddress($this->sites->servedId()),
                        )->reason,
                    ),
                );
            }

            $this->owners->handOver($extension->id, $keptOwner, $owner);
        }

        return new HandOverReport($extension->id, $keptOwner, $owner, []);
    }

    /**
     * @throws InvalidExtensionException when code other than the extension's
     *                                   owner registers it, or its code
     *                                   is not installed where wordpress
     *                                   loads it from
     * @throws DatabaseException
     */
    public function check(Extension $extension): void
    {
        $failures = $this->checked([$extension])[1];

        if ([] !== $failures) {
            throw $failures[0][1];
        }
    }

    /**
     * why the rows and the owner of an extension id may not be forgotten,
     * null where they may: no code of the process registers it
     * but the plugin that leaves, and its owner kept is gone or is that plugin
     *
     * @param Extension|null $registrant the extension the code
     *                                   of the process registers under the id,
     *                                   null where none does
     * @param Owner|null $leavingOwner the plugin that leaves as the rows
     *                                 are forgotten, as it uninstalls itself;
     *                                 null where none leaves
     *
     * @throws DatabaseException
     */
    public function refusalToForget(
        ExtensionId $extensionId,
        ?Extension $registrant,
        ?Owner $leavingOwner,
    ): ?Refusal {
        if (null !== $registrant) {
            try {
                $isLeaving = $leavingOwner?->equals(
                    $registrant->owner($this->installedCode),
                ) ?? false;
            } catch (InvalidExtensionException $exception) {
                return Refusal::ofExtension(
                    $extensionId,
                    $exception->reason,
                );
            }

            if (! $isLeaving) {
                return Refusal::ofExtension(
                    $extensionId,
                    new Reason(
                        self::REGISTERED,
                        [
                            'extension' => $extensionId->value,
                            'address'   => $this->siteAddress(
                                $this->sites->servedId(),
                            ),
                        ],
                    ),
                );
            }
        }

        $keptOwner = $this->owners->load([$extensionId])[$extensionId->value]
            ?? null;

        if (
            null === $keptOwner
            || ! $this->installedCode->isInstalled($keptOwner)
            || ($leavingOwner?->equals($keptOwner) ?? false)
        ) {
            return null;
        }

        return self::ownerInstalled($extensionId, $keptOwner);
    }

    /**
     * why the tables of the core may not be dropped: an owner kept
     * that is installed and is none of the owners that leave, whose code
     * would apply its migrations again over what they made, once
     * the ledger comes back empty
     *
     * @param list<Owner> $leavingOwners the plugins, must-use plugins
     *                                   and themes that leave
     *                                   after the drop
     *
     * @return list<Refusal> in the order of the extension ids
     *
     * @throws DatabaseException
     */
    public function refusalsToDrop(array $leavingOwners): array
    {
        $refusals = [];

        foreach ($this->allKept() as [$extensionId, $keptOwner]) {
            if (
                ! $this->installedCode->isInstalled($keptOwner)
                || self::isAmong($keptOwner, $leavingOwners)
            ) {
                continue;
            }

            $refusals[] = self::ownerInstalled($extensionId, $keptOwner);
        }

        return $refusals;
    }

    /**
     * @return list<string> the extension ids whose owner kept is gone,
     *                      in their order
     *
     * @throws DatabaseException
     */
    public function goneExtensionIds(): array
    {
        $ids = [];

        foreach ($this->allKept() as [$extensionId, $keptOwner]) {
            if (! $this->installedCode->isInstalled($keptOwner)) {
                $ids[] = $extensionId->value;
            }
        }

        return $ids;
    }

    /**
     * @param list<Owner> $owners
     *
     * @return list<ExtensionId> the extensions whose owner kept
     *                           is one of them and is installed,
     *                           in the order of their ids
     *
     * @throws DatabaseException
     */
    public function installedExtensionIds(array $owners): array
    {
        $ids = [];

        foreach ($this->allKept() as [$extensionId, $keptOwner]) {
            if (
                $this->installedCode->isInstalled($keptOwner)
                && self::isAmong($keptOwner, $owners)
            ) {
                $ids[] = $extensionId;
            }
        }

        return $ids;
    }

    /**
     * drops the owner kept of an extension id,
     * the last of what the ledger keeps of it.
     * call it under the lock of the installation (`InstallationLock`)
     *
     * @return Owner|null the owner it dropped, null where none was kept
     *
     * @throws DatabaseException
     */
    public function forget(ExtensionId $extensionId): ?Owner
    {
        $keptOwner = $this->owners->load([$extensionId])[$extensionId->value]
            ?? null;

        if (null !== $keptOwner) {
            $this->owners->remove($extensionId);
        }

        return $keptOwner;
    }

    /**
     * @param list<Extension> $extensions
     * @param SiteId|null $registeringSite the site whose code registers
     *                                     them, null for the site
     *                                     of the process
     *
     * @return array{
     *     list<array{Extension, Owner}>,
     *     list<array{Extension, InvalidExtensionException}>,
     * } the extensions with no owner kept, each with its own,
     *   and each refused one with its failure
     *
     * @throws DatabaseException
     */
    private function checked(
        array $extensions,
        ?SiteId $registeringSite = null,
    ): array {
        $kept     = $this->kept($extensions);
        $unkept   = [];
        $failures = [];
        $siteId   = $registeringSite ?? $this->sites->servedId();

        foreach ($extensions as $extension) {
            try {
                $owner = $extension->owner($this->installedCode);
            } catch (InvalidExtensionException $exception) {
                $failures[] = [$extension, $exception];

                continue;
            }

            $keptOwner = $kept[$extension->id->value] ?? null;

            if (null === $keptOwner) {
                $unkept[] = [$extension, $owner];
            } elseif (! $keptOwner->equals($owner)) {
                $failures[] = [
                    $extension,
                    $this->ownerFailure(
                        $extension->id,
                        $keptOwner,
                        $owner,
                        $siteId,
                    ),
                ];
            }
        }

        return [$unkept, $failures];
    }

    /**
     * the failure of an extension registered by code other than its owner:
     * owned by another while the owner kept is installed,
     * its owner gone while it is not
     *
     * @param Owner $registrant the code that registers the extension
     * @param SiteId $registeringSite the site whose code that is
     *
     * @throws DatabaseException
     */
    private function ownerFailure(
        ExtensionId $extensionId,
        Owner $keptOwner,
        Owner $registrant,
        SiteId $registeringSite,
    ): InvalidExtensionException {
        if ($this->installedCode->isInstalled($keptOwner)) {
            return InvalidExtensionException::ownedByAnother(
                $extensionId,
                $keptOwner,
                $registrant,
                $this->siteAddress($registeringSite),
            );
        }

        return InvalidExtensionException::ownerGone(
            $extensionId,
            $keptOwner,
            $registrant,
            $this->siteAddress($registeringSite),
        );
    }

    /**
     * @param list<Extension> $extensions
     *
     * @return array<string, Owner> the owner the ledger keeps
     *                              for each extension that has one, by its id
     *
     * @throws DatabaseException
     */
    private function kept(array $extensions): array
    {
        return $this->owners->load(
            array_map(
                static fn(Extension $extension): ExtensionId => $extension->id,
                $extensions,
            ),
        );
    }

    /**
     * the owner kept of the extension, null where none was,
     * which leaves the one given kept
     *
     * @throws DatabaseException
     */
    private function keptUnlessAdded(
        Extension $extension,
        Owner $owner,
    ): ?Owner {
        do {
            $keptOwner = $this->kept([$extension])[$extension->id->value]
                ?? null;
        } while (
            null === $keptOwner
            && ! $this->owners->add($extension->id, $owner)
        );

        return $keptOwner;
    }

    /**
     * the address of the site, as WP-CLI's `--url` takes it
     *
     * @throws DatabaseException
     */
    private function siteAddress(SiteId $siteId): string
    {
        $site = $this->siteDirectory->load([$siteId])[$siteId->value] ?? null;

        if (null === $site) {
            throw new LogicException(
                sprintf(
                    'the site %d, whose code registers an extension, is not in the directory',
                    $siteId->value,
                ),
            );
        }

        return $site->url;
    }

    /**
     * @return list<array{ExtensionId, Owner}> each extension
     *                                         with its owner kept,
     *                                         in the order of the ids
     *
     * @throws DatabaseException
     */
    private function allKept(): array
    {
        $kept = [];

        // PHP keeps an id of digits alone as an integer key
        foreach ($this->owners->all() as $extensionId => $owner) {
            $kept[] = [new ExtensionId((string) $extensionId), $owner];
        }

        usort(
            $kept,
            static fn(array $one, array $other): int
                => strcmp($one[0]->value, $other[0]->value),
        );

        return $kept;
    }

    /**
     * @param list<Owner> $owners
     */
    private static function isAmong(Owner $keptOwner, array $owners): bool
    {
        return array_any(
            $owners,
            static fn(Owner $owner): bool => $owner->equals($keptOwner),
        );
    }

    private static function ownerInstalled(
        ExtensionId $extensionId,
        Owner $keptOwner,
    ): Refusal {
        return Refusal::ofExtension(
            $extensionId,
            new Reason(
                self::OWNER_INSTALLED,
                [
                    'extension'     => $extensionId->value,
                    'ownerKind'     => $keptOwner->kind->value,
                    'ownerLocation' => $keptOwner->location,
                ],
            ),
        );
    }

    /**
     * @param list<array{Extension, InvalidExtensionException}> $failures
     *
     * @return array<string, Refusal> by extension id
     */
    private static function refused(array $failures): array
    {
        $refusals = [];

        foreach ($failures as [$extension, $failure]) {
            $refusals[$extension->id->value] = Refusal::ofExtension(
                $extension->id,
                $failure->reason,
            );
        }

        return $refusals;
    }
}
