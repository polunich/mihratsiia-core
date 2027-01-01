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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Refusals;

use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Seed\Domain\Area;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedId;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * why the seeds of an extension are not run, beside a file of theirs
 * that cannot take part (`InvalidSeedFileException`)
 */
final readonly class UnseededReason
{
    /**
     * a migrate run refuses the extension or has migrations of it to apply,
     * or of one it builds on: `extension`, the one to migrate
     */
    public const string NOT_MIGRATED = Area::NAMESPACE_NAME
        . '/extension not migrated';

    /**
     * the extension runs after one whose seeds are not run whole: `extension`,
     * that one
     */
    public const string RUNS_AFTER_UNSEEDED = Area::NAMESPACE_NAME
        . '/extension runs after one not seeded';

    /**
     * a seed of the extension failed in the job, and those after it
     * may build on it: `seed`, `target`
     */
    public const string SEED_FAILED = Area::NAMESPACE_NAME . '/seed failed';

    /**
     * an extension asked for that registers no directory of seeds: `extension`
     */
    public const string NO_SEEDS = Area::NAMESPACE_NAME
        . '/extension without seeds';

    /**
     * a seed asked for that its extension does not ship: `seed`
     */
    public const string SEED_NOT_FOUND = Area::NAMESPACE_NAME
        . '/seed not found';

    private function __construct() {}

    /**
     * @internal
     */
    public static function notMigrated(ExtensionId $blocking): Reason
    {
        return new Reason(
            self::NOT_MIGRATED,
            ['extension' => $blocking->value],
        );
    }

    /**
     * @internal
     */
    public static function runsAfterUnseeded(ExtensionId $before): Reason
    {
        return new Reason(
            self::RUNS_AFTER_UNSEEDED,
            ['extension' => $before->value],
        );
    }

    /**
     * @internal
     */
    public static function seedFailed(SeedId $seedId, Target $target): Reason
    {
        return new Reason(
            self::SEED_FAILED,
            ['seed' => $seedId->label(), 'target' => $target->label()],
        );
    }

    /**
     * @internal
     */
    public static function noSeeds(ExtensionId $id): Reason
    {
        return new Reason(self::NO_SEEDS, ['extension' => $id->value]);
    }

    /**
     * @internal
     */
    public static function seedNotFound(SeedId $seedId): Reason
    {
        return new Reason(
            self::SEED_NOT_FOUND,
            ['seed' => $seedId->label()],
        );
    }
}
