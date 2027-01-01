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

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database;

use DateTimeImmutable;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Fingerprint;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\RecordedRegistration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registrations;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Variant;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\NetworkScope;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;

/**
 * what the code of each site registers, one row per site and extension
 * (`Registration`). the registration is kept as JSON (`RegistrationCodec`);
 * its digest and its fingerprint have columns of their own under the key
 * `variant`, so the distinct registrations of an extension are read
 * one entry of the key each, however many sites share them.
 * a replacement creates the schema of the ledger where it is missing;
 * a read or a removal finds nothing
 */
final readonly class WpdbRegistrations implements Registrations
{
    public const string NAME = 'mihratsiia_migration_registrations';

    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private NetworkScope $networkScope,
    ) {}

    /**
     * the table as the schema of the ledger creates it
     */
    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`site_id` bigint(20) unsigned NOT NULL,'
            . ' `extension_id` varchar(' . ExtensionId::MAXIMUM_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `registration` mediumtext NOT NULL,'
            . ' `registration_digest` char(' . Registration::DIGEST_LENGTH
            . ') ' . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `fingerprint` char(' . Fingerprint::LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' PRIMARY KEY (`site_id`, `extension_id`),'
            . ' KEY `variant` (`extension_id`, `registration_digest`,'
            . ' `fingerprint`, `site_id`),'
            . ' CONSTRAINT %i CHECK (JSON_VALID(`registration`))'
            . ')',
            [$connection->checkName('mihratsiia_registration')],
        );
    }

    public function name(): string
    {
        return $this->connection->tableName(self::NAME);
    }

    /**
     * a row that holds what is given is left as it is, so a check
     * that found nothing changed writes nothing
     */
    #[Override]
    public function replace(SiteId $siteId, array $registrations): void
    {
        $this->schema->ensure();

        $kept = $this->keptOf($siteId);

        foreach ($registrations as $recorded) {
            $id   = $recorded->registration->extensionId->value;
            $json = self::fitted(
                RegistrationCodec::encoded($recorded->registration),
            );
            $held = [$json, $recorded->fingerprint->value];

            if ($held !== ($kept[$id] ?? null)) {
                $this->write($siteId, $recorded, $json);
            }

            unset($kept[$id]);
        }

        // PHP keeps an id of digits alone as an integer key
        $gone = array_map(strval(...), array_keys($kept));

        if ([] !== $gone) {
            $this->connection->write($this->connection->prepare(new Fragment(
                'DELETE FROM %i WHERE `site_id` = %d AND `extension_id` IN ('
                    . Connection::placeholders($gone)
                . ')',
                [$this->name(), $siteId->value, ...$gone],
            )));
        }
    }

    #[Override]
    public function ofSite(SiteId $siteId): array
    {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        $registrations = [];

        foreach (
            $this->connection->rows($this->connection->prepare(new Fragment(
                'SELECT * FROM %i WHERE `site_id` = %d ORDER BY `extension_id`',
                [$this->name(), $siteId->value],
            ))) as $row
        ) {
            $registrations[$row->text('extension_id')] = Row::read(
                self::NAME,
                static fn(): RecordedRegistration => self::recorded($row),
            );
        }

        return $registrations;
    }

    #[Override]
    public function remove(SiteId $siteId): void
    {
        if (! $this->schema->bringUpForReading()) {
            return;
        }

        $this->connection->write(
            $this->connection->prepare(
                new Fragment(
                    'DELETE FROM %i WHERE `site_id` = %d',
                    [$this->name(), $siteId->value],
                ),
            ),
        );
    }

    /**
     * the key `variant` holds each variant in one run of its entries,
     * the sites in order, so the read steps from one run to the next
     * and takes the first entry of each. the condition of the network
     * would have it take every entry, so it is left out
     * where it leaves out no site
     */
    #[Override]
    public function variants(): array
    {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        $ofNetwork = $this->networkScope->hasEverySite()
            ? '1 = 1'
            : $this->networkScope->ofSite('`site_id`');
        $variants = [];

        foreach (
            $this->connection->rows($this->connection->prepare(
                Fragment::joined(
                    ' ',
                    new Fragment(
                        'SELECT `extension_id`, `registration_digest`,'
                            . ' `fingerprint`, MIN(`site_id`) AS `site_id`'
                        . ' FROM %i WHERE',
                        [$this->name()],
                    ),
                    $ofNetwork,
                    'GROUP BY `extension_id`, `registration_digest`,'
                        . ' `fingerprint`'
                    . ' ORDER BY `extension_id`, `registration_digest`,'
                        . ' `fingerprint`',
                ),
            )) as $row
        ) {
            $variants[] = Row::read(
                self::NAME,
                static fn(): Variant => self::variant($row),
            );
        }

        return $variants;
    }

    #[Override]
    public function sitesOf(Variant $variant, ?SiteId $after, int $limit): array
    {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        $siteIds = [];

        foreach (
            $this->connection->rows($this->connection->prepare(
                Fragment::joined(
                    ' ',
                    new Fragment(
                        'SELECT `site_id` FROM %i WHERE `extension_id` = %s'
                            . ' AND `registration_digest` = %s'
                            . ' AND `fingerprint` = %s'
                            . ' AND `site_id` > %d AND',
                        [
                            $this->name(),
                            $variant->extensionId->value,
                            $variant->digest,
                            $variant->fingerprint->value,
                            $after->value ?? 0,
                        ],
                    ),
                    $this->networkScope->ofSite('`site_id`'),
                    new Fragment('ORDER BY `site_id` LIMIT %d', [$limit]),
                ),
            )) as $row
        ) {
            $siteIds[] = Row::read(
                self::NAME,
                static fn(): SiteId => new SiteId($row->integer('site_id')),
            );
        }

        return $siteIds;
    }

    /**
     * the check time of a site is kept with its summary
     * (`WpdbStatusSummaries`); the read stops at the first site it finds
     */
    #[Override]
    public function isKeptSince(
        ExtensionId $extensionId,
        string $digest,
        DateTimeImmutable $moment,
    ): bool {
        if (! $this->schema->bringUpForReading()) {
            return false;
        }

        return null !== $this->connection->value(
            $this->connection->prepare(Fragment::joined(
                ' ',
                new Fragment(
                    'SELECT 1 FROM %i AS `kept` INNER JOIN %i AS `checked`'
                        . ' ON `checked`.`site_id` = `kept`.`site_id`'
                    . ' WHERE `kept`.`extension_id` = %s'
                        . ' AND `kept`.`registration_digest` = %s'
                        . ' AND `checked`.`check_time` >= %s AND',
                    [
                        $this->name(),
                        $this->connection->tableName(WpdbStatusSummaries::NAME),
                        $extensionId->value,
                        $digest,
                        $moment,
                    ],
                ),
                $this->networkScope->ofSite('`kept`.`site_id`'),
                'LIMIT 1',
            )),
        );
    }

    /**
     * the key `variant` holds the rows of a variant together,
     * and those of one variant hold one registration,
     * so the row of the lowest site of each is read alone.
     * the fingerprint tells no other registration apart: grouped by it too,
     * the lowest site follows the group in the key, and the server reads
     * the first row of each group in place of every one
     */
    #[Override]
    public function automaticAmong(array $extensionIds): array
    {
        if (
            [] === $extensionIds
            || ! $this->schema->bringUpForReading()
        ) {
            return [];
        }

        $ids = array_map(
            static fn(ExtensionId $extensionId): string => $extensionId->value,
            $extensionIds,
        );
        $automatic = [];

        foreach (
            $this->connection->rows($this->connection->prepare(new Fragment(
                'SELECT `kept`.* FROM ('
                    . 'SELECT `extension_id`, MIN(`site_id`) AS `site_id`'
                    . ' FROM %i WHERE `extension_id` IN ('
                    . Connection::placeholders($ids)
                    . ') GROUP BY `extension_id`, `registration_digest`,'
                    . ' `fingerprint`'
                . ') AS `lowest` INNER JOIN %i AS `kept`'
                    . ' ON `kept`.`site_id` = `lowest`.`site_id`'
                    . ' AND `kept`.`extension_id` = `lowest`.`extension_id`'
                . ' ORDER BY `kept`.`extension_id`',
                [$this->name(), ...$ids, $this->name()],
            ))) as $row
        ) {
            $registration = Row::read(
                self::NAME,
                static fn(): Registration => self::recorded($row)->registration,
            );

            if ($registration->declarations->isAutomatic) {
                $extensionId = $registration->extensionId;

                $automatic[$extensionId->value] = $extensionId;
            }
        }

        return array_values($automatic);
    }

    /**
     * @return array<array-key, array{string, string}> by extension id, the JSON
     *                                                 and the fingerprint
     *                                                 the site keeps
     *
     * @throws DatabaseException
     */
    private function keptOf(SiteId $siteId): array
    {
        $kept = [];

        foreach (
            $this->connection->rows($this->connection->prepare(new Fragment(
                'SELECT `extension_id`, `registration`, `fingerprint` FROM %i'
                    . ' WHERE `site_id` = %d',
                [$this->name(), $siteId->value],
            ))) as $row
        ) {
            $kept[$row->text('extension_id')] = [
                $row->text('registration'),
                $row->text('fingerprint'),
            ];
        }

        return $kept;
    }

    /**
     * @throws DatabaseException
     */
    private function write(
        SiteId $siteId,
        RecordedRegistration $recorded,
        string $json,
    ): void {
        $values = [
            $json,
            $recorded->registration->digest(),
            $recorded->fingerprint->value,
        ];

        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`site_id`, `extension_id`, `registration`,'
                . ' `registration_digest`, `fingerprint`)'
            . ' VALUES (%d, %s, %s, %s, %s)'
            . ' ON DUPLICATE KEY UPDATE `registration` = %s,'
            . ' `registration_digest` = %s, `fingerprint` = %s',
            [
                $this->name(),
                $siteId->value,
                $recorded->registration->extensionId->value,
                ...$values,
                ...$values,
            ],
        )));
    }

    /**
     * the JSON where the column holds it whole: the session would cut
     * a longer one without an error, and no read could tell what was kept
     *
     * @throws DatabaseException when it is longer than the column
     */
    private static function fitted(string $json): string
    {
        if (strlen($json) > Column::MEDIUMTEXT_CAPACITY_BYTES) {
            throw new DatabaseException(
                sprintf(
                    'a value of %d bytes does not fit the column registration of the table %s, which holds %d: the session would cut it without an error',
                    strlen($json),
                    self::NAME,
                    Column::MEDIUMTEXT_CAPACITY_BYTES,
                ),
            );
        }

        return $json;
    }

    private static function variant(Row $row): Variant
    {
        return new Variant(
            new ExtensionId($row->text('extension_id')),
            $row->text('registration_digest'),
            new Fingerprint($row->text('fingerprint')),
            new SiteId($row->integer('site_id')),
        );
    }

    /**
     * @throws DatabaseException when the column holds no registration
     */
    private static function recorded(Row $row): RecordedRegistration
    {
        return new RecordedRegistration(
            RegistrationCodec::decoded(
                new ExtensionId($row->text('extension_id')),
                $row->text('registration'),
            ),
            new Fingerprint($row->text('fingerprint')),
        );
    }
}
