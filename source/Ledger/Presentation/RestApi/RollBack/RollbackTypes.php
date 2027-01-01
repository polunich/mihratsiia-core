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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\RollBack;

use Closure;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\ReadJobRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\ReadRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\AppliedMigration;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Wording;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\MigrationIdFields;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\RefusalFields;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\TargetFields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\NumberedRecords;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResourceType;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToOne;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;

/**
 * @internal what a rollback would undo, and why it would refuse
 */
final class RollbackTypes
{
    private function __construct() {}

    /**
     * what a rollback would undo, as a process of the site tells it
     * (`RollbackPlanStore`)
     *
     * @param Closure(): ReadRollbackPlan $readRollbackPlan
     * @param Closure(): ReadJobRollbackPlan $readJobRollbackPlan
     */
    public static function rollbackMigrations(
        Closure $readRollbackPlan,
        Closure $readJobRollbackPlan,
    ): ResourceType {
        $migrations = static fn(RollbackPlan $plan): array => $plan->migrations;

        $names = new MigrationIdFields(NumberedRecord::reading(
            static fn(AppliedMigration $applied): MigrationId
                => $applied->migrationId,
        ));

        return NumberedRecords::type('rollbackMigrations')
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute($names->extensionId())
            ->attribute($names->migrationName())
            ->attribute(TargetFields::kind(NumberedRecord::reading(
                static fn(AppliedMigration $applied): TargetKind
                    => $applied->target->kind(),
            )))
            ->relationship(ToOne::make('run', 'migrationRuns')
                ->relatedId(
                    NumberedRecord::reading(
                        static fn(AppliedMigration $applied): string
                            => (string) $applied->runId->value,
                    ),
                )
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notIncludable()
                ->notFilterable()
                ->notSortable()
                ->description('the migrate run that applied it'))
            ->relationship(ToOne::make('site', 'sites')
                ->relatedId(NumberedRecord::reading(
                    static fn(AppliedMigration $applied): ?string
                        => TargetFields::siteId($applied->target),
                ))
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notIncludable()
                ->notFilterable()
                ->notSortable()
                ->description(
                    'the site of the target, null for the installation'
                        . ' and for a network',
                ))
            ->reader(Implementation::factory(
                static fn(): RollbackPlanStore
                    => new RollbackPlanStore(
                        $readRollbackPlan,
                        $readJobRollbackPlan,
                        $migrations,
                    ),
            ))
            ->description(
                'a versioned migration of a migrate run, applied still, that'
                    . ' a rollback of the run would undo, numbered in the order'
                    . ' of the rollback, the last applied first; read below'
                    . ' the run, below a site for the latest migrate run'
                    . ' that applied a migration of an extension the site'
                    . ' registers, or below a site of a job for the runs of'
                    . ' the job there, through the relationship'
                    . ' `rollbackMigrations`. where `rollbackRefusals` holds'
                    . ' one refusal, the rollback undoes none of them',
            );
    }

    /**
     * why a rollback would refuse, read as what it would undo is
     *
     * @param Closure(): ReadRollbackPlan $readRollbackPlan
     * @param Closure(): ReadJobRollbackPlan $readJobRollbackPlan
     */
    public static function rollbackRefusals(
        Closure $readRollbackPlan,
        Closure $readJobRollbackPlan,
    ): ResourceType {
        $fields = new RefusalFields(
            NumberedRecord::reading(
                static fn(Refusal $refusal): Refusal => $refusal,
            ),
            Wording::of(...),
        );
        $refusals = static fn(RollbackPlan $plan): array => $plan->refusals;

        return NumberedRecords::type('rollbackRefusals')
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute($fields->subject()
                ->description(
                    'the id of the extension refused, or the migration'
                        . ' refused as `<extension id>/<migration name>`',
                ))
            ->attribute($fields->reason())
            ->reader(Implementation::factory(
                static fn(): RollbackPlanStore
                    => new RollbackPlanStore(
                        $readRollbackPlan,
                        $readJobRollbackPlan,
                        $refusals,
                    ),
            ))
            ->description(
                'an extension or a migration that a rollback would refuse;'
                    . ' one refusal keeps it from undoing any migration.'
                    . ' read as `rollbackMigrations` is, through'
                    . ' the relationship `rollbackRefusals`, and numbered'
                    . ' in the order the process refused them',
            );
    }
}
