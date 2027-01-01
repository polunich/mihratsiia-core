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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations;

use Closure;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\GatherStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\ChecksumState;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntryFields;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Wording;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\MigrationIdFields;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\RefusalFields;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\TargetFields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryableAttribute;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\NumberedRecords;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\BooleanCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DateTimeCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResourceType;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToOne;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;

/**
 * @internal the types a process of a site reads its status as:
 *           the migrations, what a migrate run would refuse
 *           and what it would apply
 */
final class MigrationTypes
{
    /**
     * the order of the migrations of a page where a request asks for none
     */
    public const string DEFAULT_ORDER = 'targetKind,extensionId,migrationName';

    private function __construct() {}

    /**
     * the migrations of a site, read below it alone by a process of that site
     *
     * @param Closure(): GatherStatus $gatherStatus
     */
    public static function migrations(Closure $gatherStatus): ResourceType
    {
        $moment = new NullableCodec(new DateTimeCodec());

        return ResourceType::make('migrations')
            ->id(new EntryIdCodec(), MigrationFields::id(...))
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'extensionId',
                    new StringCodec(1, ExtensionId::MAXIMUM_LENGTH),
                )
                    ->accessor(MigrationFields::accessor('extensionId'))
                    ->description(
                        'the plugin or theme the migration belongs to; the'
                            . ' filter `@containsi` finds it by a part of'
                            . ' its id',
                    ),
                StatusEntryFields::extensionId(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'migrationName',
                    new StringCodec(1, MigrationName::MAXIMUM_LENGTH),
                )
                    ->accessor(MigrationFields::accessor('migrationName'))
                    ->description(
                        sprintf(
                            'the file name without `.php`:'
                                . ' `<yyyy>_<mm>_<dd>_<name>` for a versioned'
                                . ' migration, applied once,'
                                . ' `%s<name>` for a repeatable one,'
                                . ' applied again whenever its file changes',
                            MigrationName::REPEATABLE_PREFIX,
                        ),
                    ),
                StatusEntryFields::migrationName(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'targetKind',
                    new EnumCodec(TargetKind::class),
                )
                    ->accessor(MigrationFields::accessor('targetKind'))
                    ->description(
                        'what the migration applies to, by the directory'
                            . ' of its file: the installation, once whatever'
                            . ' its networks; each network; or each site',
                    ),
                StatusEntryFields::targetKind(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('state', new EnumCodec(State::class))
                    ->accessor(MigrationFields::accessor('state'))
                    ->description(
                        'where the migration stands on its target;'
                            . ' `skipped` where its condition'
                            . ' does not hold there',
                    ),
                StatusEntryFields::state(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('isOutstanding', new BooleanCodec())
                    ->accessor(MigrationFields::accessor('isOutstanding'))
                    ->description(
                        'whether a migrate run would apply the migration:'
                            . ' its file is on disk, and it is not applied,'
                            . ' as one marked deleted whose file is back,'
                            . ' or is repeatable and changed since,'
                            . ' and its condition holds;'
                            . ' a sort puts false before true',
                    ),
                StatusEntryFields::isOutstanding(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('isAutomatic', new BooleanCodec())
                    ->accessor(MigrationFields::accessor('isAutomatic'))
                    ->description(
                        'whether a site applies the migration with no operator'
                            . ' asking for it: its extension switched that on,'
                            . ' the operator left it on, and the extension'
                            . ' does not declare the migration manual;'
                            . ' a sort puts false before true',
                    ),
                StatusEntryFields::isAutomatic(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'checksum',
                    new NullableCodec(new EnumCodec(ChecksumState::class)),
                )
                    ->accessor(MigrationFields::accessor('checksum'))
                    ->description(
                        'null while no applied row fixes the checksum,'
                            . ' and for a repeatable migration whose file'
                            . ' changed, which the state `outdated` tells;'
                            . ' mismatched once the file of an applied'
                            . ' versioned migration changed, or the file of'
                            . ' an applied migration is gone or cannot be read,'
                            . ' which a migrate run refuses',
                    ),
                StatusEntryFields::checksum(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('startTime', $moment)
                    ->accessor(MigrationFields::accessor('startTime'))
                    ->description(
                        'when the last attempt at the migration began'
                            . ' on the target, or when a baseline recorded it;'
                            . ' null where no row is kept',
                    ),
                StatusEntryFields::startTime(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('finishTime', $moment)
                    ->accessor(MigrationFields::accessor('finishTime'))
                    ->description(
                        'when the migration last finished on the target,'
                            . ' applied, paused or failed, or when a baseline'
                            . ' recorded it; null while an attempt at applying'
                            . ' it runs, and where no row is kept',
                    ),
                StatusEntryFields::finishTime(),
            ))
            ->attribute(Attribute::make(
                'durationMilliseconds',
                new NullableCodec(new IntegerCodec(0)),
            )
                ->accessor(MigrationFields::accessor('durationMilliseconds'))
                ->description(
                    'how long the last attempt ran; 0 while it runs'
                        . ' and for a baseline, null where no row is kept',
                ))
            ->attribute(Attribute::make(
                'error',
                new NullableCodec(new StringCodec()),
            )
                ->accessor(MigrationFields::accessor('error'))
                ->description(
                    'why the last attempt failed, in the locale of the request;'
                        . ' null where it did not fail',
                ))
            ->attribute(Attribute::make(
                'validationError',
                new NullableCodec(new StringCodec()),
            )
                ->accessor(MigrationFields::accessor('validationError'))
                ->description(
                    'why a migrate run refuses the extension over the migration'
                        . ' and what a repair does about it,'
                        . ' as the refusal of the migrate run says it,'
                        . ' in the locale of the request;'
                        . ' null where the checksum is not mismatched',
                ))
            ->attribute(Attribute::make(
                'earlyDependents',
                new ListCodec(new StringCodec()),
            )
                ->accessor(MigrationFields::earlyDependents(...))
                ->description(
                    'the migrations of other extensions that were asked'
                        . ' to wait for this one and were applied before it,'
                        . ' on its target or below it,'
                        . ' each as `<extension id>/<migration name>`',
                ))
            ->relationship(ToOne::make('site', 'sites')
                ->relatedId(MigrationFields::siteId(...))
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notIncludable()
                ->notFilterable()
                ->notSortable()
                ->description(
                    'the site the migration applies to, null for'
                        . ' the installation and for the network',
                ))
            ->relationship(ToOne::make('registeringSite', 'sites')
                ->relatedId(MigrationFields::registeringSiteId(...))
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notFilterable()
                ->notSortable()
                ->description(
                    'the site whose code registers the extension of the'
                        . ' migration as it is told here: below a site, that'
                        . ' site; below the overview of the network, the'
                        . ' lowest that registers it and does not refuse it, a'
                        . ' blocked or unreached one only where no other does',
                ))
            ->relationship(ToOne::make('run', 'migrationRuns')
                ->relatedId(MigrationFields::runId(...))
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notIncludable()
                ->notFilterable()
                ->description(
                    'the run of the last attempt at the migration'
                        . ' on the target, a migrate run or a rollback that'
                        . ' failed; null for a baseline and where no row is'
                        . ' kept; the runs sort by their id alone,'
                        . ' so `run.id` is the one sort through it',
                ))
            ->reader(Implementation::factory(
                static fn(): MigrationStore
                    => new MigrationStore($gatherStatus),
            ))
            ->description(
                'one migration on the installation, on the network or on one'
                    . ' site, as a process of that site sees it; read below'
                    . ' the site, through its relationship `migrations`,'
                    . ' and those of the installation and of the network,'
                    . ' whichever site registers them, below the overview'
                    . ' of the network (`GET '
                    . NetworkPaths::MIGRATIONS . '`).'
                    . ' the ledger of an extension is forgotten'
                    . ' (`wp mihratsiia migration forget`,'
                    . ' `Migrator::forget()`) or handed over'
                    . ' (`wp mihratsiia migration hand-over`,'
                    . ' `Migrator::handOver()`),'
                    . ' and every table of the core dropped'
                    . ' (`wp mihratsiia uninstall`, `Core::uninstall()`),'
                    . ' and the file of a new migration written'
                    . ' (`wp mihratsiia migration create`,'
                    . ' `Migrator::createMigration()`),'
                    . ' through WP-CLI and the public API alone:'
                    . ' a forgotten ledger has the migrations of the extension'
                    . ' apply again over the data they wrote, a hand-over gives'
                    . ' the rows of an id to other code for good, an uninstall'
                    . ' drops every record of the core, a new migration is'
                    . ' a PHP file the installation runs, and over the network'
                    . ' whoever holds the session of an operator could do it',
            );
    }

    /**
     * what the status of a site refuses, read below the site
     * by a process of it, as its migrations are
     *
     * @param Closure(): GatherStatus $gatherStatus
     */
    public static function refusals(Closure $gatherStatus): ResourceType
    {
        $fields = new RefusalFields(
            NumberedRecord::reading(
                static fn(Refusal $refusal): Refusal => $refusal,
            ),
            Wording::of(...),
        );
        $refusals = static fn(Status $status): array => $status->refusals;

        return NumberedRecords::type('migrationRefusals')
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
            ->attribute(
                $fields->targetKinds()
                    ->description(
                        'what the refusal holds back: `installation`,'
                            . ' `network` and `site` where a migration'
                            . ' of the installation, of the network'
                            . ' or of the site waits behind it',
                    ),
            )
            ->reader(Implementation::factory(
                static fn(): StatusListStore
                    => new StatusListStore($gatherStatus, $refusals),
            ))
            ->description(
                'an extension or a migration a migrate run of the site would'
                    . ' refuse, which holds back a migration'
                    . ' of the installation, of the network or of the site:'
                    . ' the extension cannot be read, is not installed where'
                    . ' WordPress loads it from, has an id the ledger keeps for'
                    . ' other code, has a baseline that cannot be read or'
                    . ' an applied migration that is invalid, or runs after'
                    . ' a refused one, or the migration needs one of another'
                    . ' extension that is not applied; read below the site, through its relationship'
                    . ' `migrationRefusals`, and numbered in the order'
                    . ' the process refused them. those every site that'
                    . ' registers the extension refuses, which hold back'
                    . ' a migration of the installation or of the network,'
                    . ' are read below the overview of the network'
                    . ' (`GET ' . NetworkPaths::REFUSALS . '`)',
            );
    }

    /**
     * what a migrate run of a site would apply, read below the site
     * by a process of it, as its migrations are
     *
     * @param Closure(): GatherStatus $gatherStatus
     */
    public static function plannedMigrations(
        Closure $gatherStatus,
    ): ResourceType {
        $planned = static fn(Status $status): array => $status->plannedEntries();

        $names = new MigrationIdFields(NumberedRecord::reading(
            static fn(StatusEntry $entry): MigrationId
                => $entry->id->migrationId,
        ));

        return NumberedRecords::type('plannedMigrations')
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute($names->extensionId())
            ->attribute($names->migrationName())
            ->attribute(TargetFields::kind(NumberedRecord::reading(
                static fn(StatusEntry $entry): TargetKind
                    => $entry->id->target->kind(),
            )))
            ->reader(Implementation::factory(
                static fn(): StatusListStore
                    => new StatusListStore($gatherStatus, $planned),
            ))
            ->description(
                'a migration a migrate run of the site would apply, numbered'
                    . ' in the order of the run; read below the site, through'
                    . ' its relationship `plannedMigrations`. where the request'
                    . ' names extensions, a migration of another one that they'
                    . ' need is among them, as the run applies it as well.'
                    . ' an outstanding migration that is missing is held back'
                    . ' by a refusal (`migrationRefusals`). those a run'
                    . ' of the installation and of the network alone would'
                    . ' apply are read below the overview of the network'
                    . ' (`GET ' . NetworkPaths::PLANNED . '`)',
            );
    }
}
