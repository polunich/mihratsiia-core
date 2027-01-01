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

namespace Polunich\Mihratsiia\Core\Migration\Domain;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * something a run would not touch, and why, for the operator to act on:
 * the subject as the code names it, an extension by its id,
 * a migration by its label, a target by its label; the why in no language,
 * worded where it is shown (`Reason`). a refusal that keeps the run
 * from some kinds of target names them
 *
 * @api
 */
final readonly class Refusal
{
    /**
     * @param string $subject the extension id,
     *                        the label of a migration or of a target,
     *                        empty where the refusal is of the run as a whole
     * @param ExtensionId|null $extensionId the extension the subject names,
     *                                      by itself or in the label
     *                                      of a migration of it;
     *                                      null where it names none
     * @param list<TargetKind> $targetKinds the kinds of target the refusal
     *                                      holds the run back on,
     *                                      among the targets of the status
     *                                      or the run that tells it;
     *                                      empty where it holds nothing back
     */
    private function __construct(
        public string $subject,
        public ?ExtensionId $extensionId,
        public Reason $reason,
        public array $targetKinds,
    ) {}

    /**
     * @param list<TargetKind> $targetKinds as the property holds them
     *
     * @internal
     */
    public static function ofExtension(
        ExtensionId $extensionId,
        Reason $reason,
        array $targetKinds = [],
    ): self {
        return new self(
            $extensionId->value,
            $extensionId,
            $reason,
            $targetKinds,
        );
    }

    /**
     * @param list<TargetKind> $targetKinds as the property holds them
     *
     * @internal
     */
    public static function ofMigration(
        MigrationId $migrationId,
        Reason $reason,
        array $targetKinds = [],
    ): self {
        return new self(
            $migrationId->label(),
            $migrationId->extensionId,
            $reason,
            $targetKinds,
        );
    }

    /**
     * @param list<TargetKind> $targetKinds as the property holds them
     *
     * @internal
     */
    public static function ofSite(
        SiteId $siteId,
        Reason $reason,
        array $targetKinds = [],
    ): self {
        return new self(
            Target::site($siteId)->label(),
            null,
            $reason,
            $targetKinds,
        );
    }

    /**
     * a refusal of the run as a whole
     *
     * @internal
     */
    public static function ofRun(Reason $reason): self
    {
        return new self('', null, $reason, []);
    }

    /**
     * the refusal whose subject was written as a text
     *
     * @param list<TargetKind> $targetKinds as the property holds them
     *
     * @internal
     *
     * @throws InvalidArgumentException when the text is no subject of a refusal
     */
    public static function ofSubject(
        string $subject,
        Reason $reason,
        array $targetKinds = [],
    ): self {
        return new self(
            $subject,
            self::extensionIdOf($subject),
            $reason,
            $targetKinds,
        );
    }

    /**
     * each refusal once: the processes of several sites, and several targets
     * of one, tell the same subject and reason, each with the kinds of target
     * it holds back there, and the one kept holds back those of all of them
     *
     * @param list<self> $refusals
     *
     * @return list<self> in the order first told
     *
     * @internal
     */
    public static function distinct(array $refusals): array
    {
        $distinct = [];

        foreach ($refusals as $refusal) {
            $key  = $refusal->subject . ' ' . $refusal->reason->summary();
            $told = $distinct[$key] ?? $refusal;

            $distinct[$key] = $told->holdingBackAlso($refusal->targetKinds);
        }

        return array_values($distinct);
    }

    /**
     * the refusal holding back these kinds of target as well:
     * every kind once, in the order of the cases
     *
     * @param list<TargetKind> $targetKinds
     *
     * @internal
     */
    public function holdingBackAlso(array $targetKinds): self
    {
        $held = [...$this->targetKinds, ...$targetKinds];

        return new self(
            $this->subject,
            $this->extensionId,
            $this->reason,
            array_values(
                array_filter(
                    TargetKind::cases(),
                    static fn(TargetKind $kind): bool
                        => in_array($kind, $held, true),
                ),
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function extensionIdOf(string $subject): ?ExtensionId
    {
        if (str_contains($subject, '/')) {
            return MigrationId::ofLabel($subject)->extensionId;
        }

        // the label of a site holds a space, which no extension id does
        if ('' === $subject || str_contains($subject, ' ')) {
            return null;
        }

        return new ExtensionId($subject);
    }
}
