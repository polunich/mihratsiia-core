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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\Baseline;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\HistoryTable;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations\Declarations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations\LinkedMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations\ManualMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations\RemovedMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations\SeedDirectories;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\MustUsePresence;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\PluginPresence;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presence;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\ThemePresence;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * a plugin or theme that brings migrations: a directory per target kind,
 * and where it is active. the id names its migrations
 * among those of every extension (`MigrationId`),
 * so it never changes once one of them was applied
 *
 * `after` orders extensions that both take part in a migrate run;
 * it does not require the other extension, whose absence leaves
 * this one free to run, as wordpress's own `Requires Plugins`
 * is the place to require a plugin.
 * an extension that moves here from a runner of its own brings
 * an adapter for its files and a baseline of what that runner
 * applied (`withAdapter()`, `withBaseline()`).
 * one that no longer ships a migration declares it removed
 * (`withRemovedMigrations()`),
 * since a file gone without a word refuses the extension
 * wherever the migration was applied;
 * one whose migration needs that of another declares the dependency
 * (`withDependencies()`, `withDependents()`).
 * its migrations wait for an operator, unless it asks for them
 * to be applied as they come (`withAutomaticMigration()`)
 *
 * @api
 */
final readonly class Extension
{
    /**
     * the factories check the extension (`checked()`);
     * a copy made by a `with` method keeps what they checked
     *
     * @param array<value-of<TargetKind>, string> $directories
     * @param list<ExtensionId> $after the extensions this one runs after
     */
    private function __construct(
        /**
         * @internal
         */
        public ExtensionId $id,
        /**
         * @internal
         */
        public Presence $presence,
        private array $directories,
        /**
         * @internal
         */
        public array $after,
        /**
         * @internal
         */
        public Declarations $declarations,
        /**
         * @internal
         */
        public ?Adapter $adapter = null,
        /**
         * @internal
         */
        public Baseline|HistoryTable|null $baseline = null,
    ) {}

    /**
     * a must-use plugin, active on every site
     *
     * @param string $id the id the extension registers under,
     *                   by the rule of `ExtensionId`
     * @param string $pluginFile the file of the must-use plugin
     *                           that calls this factory, `__FILE__`,
     *                           at any depth below the directory
     *                           of must-use plugins
     * @param string|null $installation the directory of the migrations
     *                                  that apply once
     *                                  for the installation; null for none
     * @param string|null $network the directory of the migrations that apply
     *                             once for each network; null for none
     * @param string|null $site the directory of the migrations that apply
     *                          on each site the extension is active on;
     *                          null for none
     * @param list<string> $after the ids of the extensions this one runs after
     *
     * @throws InvalidExtensionException when an id breaks its rule,
     *                                   no directory is named or one is empty,
     *                                   or the extension runs after itself
     */
    public static function mustUsePlugin(
        string $id,
        string $pluginFile,
        ?string $installation = null,
        ?string $network = null,
        ?string $site = null,
        array $after = [],
    ): self {
        return self::checked(
            self::extensionId($id),
            new MustUsePresence($pluginFile),
            self::directories($installation, $network, $site),
            self::extensionIds($after),
        );
    }

    /**
     * a plugin, active on the sites it is activated on,
     * on every site where it is activated for the network,
     * and on every site where it runs from the directory of must-use plugins
     *
     * @param string $id the id the extension registers under,
     *                   by the rule of `ExtensionId`
     * @param string $pluginFile the plugin's main file,
     *                           as `register_activation_hook()` takes it,
     *                           in the directory of plugins
     *                           or of must-use plugins
     * @param string|null $installation the directory of the migrations
     *                                  that apply once
     *                                  for the installation; null for none
     * @param string|null $network the directory of the migrations that apply
     *                             once for each network; null for none
     * @param string|null $site the directory of the migrations that apply
     *                          on each site the extension is active on;
     *                          null for none
     * @param list<string> $after the ids of the extensions this one runs after
     *
     * @throws InvalidExtensionException when an id breaks its rule,
     *                                   no directory is named or one is empty,
     *                                   or the extension runs after itself
     */
    public static function plugin(
        string $id,
        string $pluginFile,
        ?string $installation = null,
        ?string $network = null,
        ?string $site = null,
        array $after = [],
    ): self {
        return self::checked(
            self::extensionId($id),
            new PluginPresence($pluginFile),
            self::directories($installation, $network, $site),
            self::extensionIds($after),
        );
    }

    /**
     * a theme, active on the sites it is the theme of,
     * or the parent of their theme
     *
     * @param string $id the id the extension registers under,
     *                   by the rule of `ExtensionId`
     * @param string $directory the theme's directory name,
     *                          as `get_template()` gives it
     * @param string|null $installation the directory of the migrations
     *                                  that apply once
     *                                  for the installation; null for none
     * @param string|null $network the directory of the migrations that apply
     *                             once for each network; null for none
     * @param string|null $site the directory of the migrations that apply
     *                          on each site the extension is active on;
     *                          null for none
     * @param list<string> $after the ids of the extensions this one runs after
     *
     * @throws InvalidExtensionException when an id breaks its rule,
     *                                   no directory is named or one is empty,
     *                                   or the extension runs after itself
     */
    public static function theme(
        string $id,
        string $directory,
        ?string $installation = null,
        ?string $network = null,
        ?string $site = null,
        array $after = [],
    ): self {
        return self::checked(
            self::extensionId($id),
            new ThemePresence($directory),
            self::directories($installation, $network, $site),
            self::extensionIds($after),
        );
    }

    /**
     * the extension of code of a kind, as the factory of that kind builds it
     *
     * @internal
     *
     * @param string $path what the factory of the kind takes to name the code
     *                     (`Presence::path()`)
     * @param array<value-of<TargetKind>, string> $directories
     * @param list<ExtensionId> $after the extensions this one runs after
     *
     * @throws InvalidExtensionException when no directory is named
     *                                   or one is empty,
     *                                   or the extension runs after itself
     */
    public static function of(
        ExtensionId $id,
        OwnerKind $ownerKind,
        string $path,
        array $directories,
        array $after,
    ): self {
        $presence = match ($ownerKind) {
            OwnerKind::MustUsePlugin => new MustUsePresence($path),
            OwnerKind::Plugin        => new PluginPresence($path),
            OwnerKind::Theme         => new ThemePresence($path),
        };

        return self::checked($id, $presence, $directories, $after);
    }

    /**
     * an adapter for the files of this extension alone
     */
    public function withAdapter(Adapter $adapter): self
    {
        return new self(
            $this->id,
            $this->presence,
            $this->directories,
            $this->after,
            $this->declarations,
            $adapter,
            $this->baseline,
        );
    }

    /**
     * what the extension applied with a runner of its own before it came here,
     * which is taken as applied and not run again:
     * the table that runner kept, where a class of the runner declares it
     * (`HistoryTable`), or code of the extension that tells it (`Baseline`)
     *
     * @throws InvalidExtensionException when the table tells of a kind
     *                                   of target the extension registers
     *                                   no directory for
     */
    public function withBaseline(Baseline|HistoryTable $baseline): self
    {
        if (
            $baseline instanceof HistoryTable
            && null === $this->directory($baseline->targetKind)
        ) {
            throw InvalidExtensionException::withoutDirectoryFor(
                $this->id,
                $baseline->targetKind,
            );
        }

        return new self(
            $this->id,
            $this->presence,
            $this->directories,
            $this->after,
            $this->declarations,
            $this->adapter,
            $baseline,
        );
    }

    /**
     * declares removed the migrations the extension shipped once
     * and no longer ships, by the kind of target each applied to,
     * as the directories are named.
     * a migrate run marks one deleted where it was applied,
     * and records it as replaced on a target that has nothing
     * of the extension yet, where what the extension ships stands in for it.
     * a target that has something of the extension without it
     * jumped over the versions that shipped it:
     * the extension is refused there until a version before
     * the one that removed the migration is installed and migrated.
     * each stays declared for as long as a target may come
     * from a version that shipped it.
     * a second call takes the place of the first
     *
     * @param array<string, string> $installation by the name of a migration
     *                                            that applied
     *                                            once for the installation,
     *                                            the first version
     *                                            of the plugin or theme
     *                                            without it,
     *                                            as `version_compare()`
     *                                            takes it
     * @param array<string, string> $network the same of the migrations
     *                                       that applied once
     *                                       for each network
     * @param array<string, string> $site the same of the migrations
     *                                    that applied on each site
     *
     * @throws InvalidExtensionException when a name is none a migration takes,
     *                                   or a version does not start
     *                                   with a digit
     */
    public function withRemovedMigrations(
        array $installation = [],
        array $network = [],
        array $site = [],
    ): self {
        return $this->declaring($this->declarations->withRemoved(
            $this->removed([
                TargetKind::Installation->value => $installation,
                TargetKind::Network->value      => $network,
                TargetKind::Site->value         => $site,
            ]),
        ));
    }

    /**
     * the migrations that some of the extension need applied before them,
     * those of another extension above all: its own ones run in the order
     * of their names.
     * a migration waits, with those after it in the extension,
     * while one it needs is not applied on its target or on one above it;
     * a migrate run applies the needed one first where it can,
     * that of an extension not named to it as well,
     * and refuses the one that waits still as it ends.
     * a migration whose condition does not hold needs nothing.
     * a rollback refuses to undo what an applied migration needs.
     * `after` orders whole extensions and requires none:
     * it gives way where a needed migration would wait for ever.
     * a second call takes the place of the first
     *
     * @param array<string, list<string>> $dependencies by the name
     *                                                  of a migration
     *                                                  of the extension,
     *                                                  those it needs, each
     *                                                  as `<extension id>/`
     *                                                  and its name
     *
     * @throws InvalidExtensionException when a name is none a migration takes,
     *                                   or a needed one is not named so
     */
    public function withDependencies(array $dependencies): self
    {
        return $this->declaring($this->declarations->withDependencies(
            $this->linked($dependencies),
        ));
    }

    /**
     * the migrations of other extensions that have to wait for some
     * of this one: the other direction of `withDependencies()`,
     * for an extension that the other one does not know of,
     * as where a migration here copies the rows of a table
     * that the next version of the other plugin drops.
     * the other one waits only while the migration here is outstanding.
     * one that was applied before it waits for nothing,
     * which the status and the run of the migration here tell.
     * a migration above the sites waits only in a process
     * whose site has the code of both.
     * a second call takes the place of the first
     *
     * @param array<string, list<string>> $dependents by the name of a migration
     *                                                of the extension,
     *                                                those that wait for it,
     *                                                each
     *                                                as `<extension id>/`
     *                                                and its name
     *
     * @throws InvalidExtensionException when a name is none a migration takes,
     *                                   or one that waits is not named so
     */
    public function withDependents(array $dependents): self
    {
        return $this->declaring($this->declarations->withDependents(
            $this->linked($dependents),
        ));
    }

    /**
     * has each site apply the migrations of the extension
     * with no operator asking for it: the first web request that loads
     * code with something to apply applies it, whoever made the request,
     * as `wp_loaded` fires and before the request is answered.
     * a request to the REST API of the core and a command of WP-CLI
     * apply nothing unasked.
     * no migration starts past half the time the request may take,
     * and the next request goes on from there.
     * a batched one (`Batched`) waits for a page of the admin
     * that an administrator of the site opens.
     *
     * a migration finds nobody signed in, and what it prints is discarded.
     * code that runs before `wp_loaded`, and a request answered
     * while another one applies the migrations, find the tables as they were,
     * so the extension must work without a table or a column
     * that a migration is still to add.
     *
     * an operator is needed where a migration of the extension failed,
     * broke off or was rolled back,
     * for the manual ones (`withManualMigrations()`),
     * and while an extension it runs after has migrations to apply
     * that are not automatic.
     * an operator switches it off
     * by the filter `mihratsiia_migration_migrates_site_automatically`
     */
    public function withAutomaticMigration(): self
    {
        return $this->declaring($this->declarations->withAutomaticMigration());
    }

    /**
     * the extension with its automatic migration switched off by the operator
     *
     * @internal
     */
    public function withoutAutomaticMigration(): self
    {
        return $this->declaring(
            $this->declarations->withoutAutomaticMigration(),
        );
    }

    /**
     * the migrations of the extension that wait for an operator
     * wherever a migrate run starts by itself, that of a new site included:
     * the ones that take long or put a load on the database.
     * such a run passes over them and goes on with those after them,
     * so none is manual that the code of the release needs,
     * as a new table or column, and a later migration that relies on one
     * names it (`withDependencies()`) and waits with it.
     * a site that is being created gets those of its own as well,
     * since it has no data yet.
     * a migrate run an operator starts takes them as any other.
     * a name without a file refuses the extension: mistyped,
     * it would let the migration it means run by itself.
     * a second call takes the place of the first
     *
     * @param list<string> $names the name of each, versioned or repeatable
     */
    public function withManualMigrations(array $names): self
    {
        return $this->declaring(
            $this->declarations->withManual(ManualMigrations::of($names)),
        );
    }

    /**
     * the directories of the seeds of the extension,
     * the files that fill its tables with data for development,
     * a demonstration or a test, by the kind of target each fills.
     * a seed runs where a run of the seeds is asked for and nowhere else:
     * no migrate run takes one, that of a new site included.
     * so data that every site needs is no seed:
     * a repeatable migration writes it.
     * a directory that cannot be read, or a file in it that is no seed,
     * refuses the seeds of the extension and none of its migrations.
     * a second call takes the place of the first
     *
     * @param string|null $installation the directory of the seeds that fill
     *                                  the tables of the installation;
     *                                  null for none
     * @param string|null $network the directory of the seeds that fill
     *                             those of a network; null for none
     * @param string|null $site the directory of the seeds that fill
     *                          those of a site; null for none
     *
     * @throws InvalidExtensionException when a directory is empty
     */
    public function withSeeds(
        ?string $installation = null,
        ?string $network = null,
        ?string $site = null,
    ): self {
        $directories = self::directories($installation, $network, $site);

        if (in_array('', $directories, true)) {
            throw InvalidExtensionException::emptyDirectory($this->id);
        }

        return $this->declaring(
            $this->declarations->withSeeds(new SeedDirectories($directories)),
        );
    }

    /**
     * the extension with these declarations,
     * which were checked as they were made
     *
     * @internal
     */
    public function declaring(Declarations $declarations): self
    {
        return new self(
            $this->id,
            $this->presence,
            $this->directories,
            $this->after,
            $declarations,
            $this->adapter,
            $this->baseline,
        );
    }

    /**
     * @internal
     */
    public function directory(TargetKind $targetKind): ?string
    {
        return $this->directories[$targetKind->value] ?? null;
    }

    /**
     * @internal
     */
    public function seedDirectory(TargetKind $targetKind): ?string
    {
        return $this->declarations->seeds->directory($targetKind);
    }

    /**
     * whether the extension is active on the target, where its migrations
     * of the target's kind apply: every extension on the installation
     * and on the network, on a site the one its presence covers (`Presence`)
     *
     * @internal
     */
    public function isActiveOn(Target $target, Presences $presences): bool
    {
        return ! $target->isSite()
            || $this->presence->covers($target->siteId, $presences);
    }

    /**
     * the plugin, must-use plugin or theme the extension belongs to
     *
     * @throws InvalidExtensionException when what the extension names
     *                                   is not installed as its kind
     *
     * @internal
     */
    public function owner(InstalledCode $installedCode): Owner
    {
        return $installedCode->owner(
            $this->id,
            $this->presence->ownerKind(),
            $this->presence->path(),
        );
    }

    /**
     * @param array<value-of<TargetKind>, string> $directories
     * @param list<ExtensionId> $after
     *
     * @throws InvalidExtensionException when no directory
     *                                   is named or one is empty,
     *                                   or the extension runs after itself
     */
    private static function checked(
        ExtensionId $id,
        Presence $presence,
        array $directories,
        array $after,
    ): self {
        if ([] === $directories) {
            throw InvalidExtensionException::withoutDirectory($id);
        }

        if (in_array('', $directories, true)) {
            throw InvalidExtensionException::emptyDirectory($id);
        }

        if (array_any($after, $id->equals(...))) {
            throw InvalidExtensionException::runsAfterItself($id);
        }

        return new self(
            $id,
            $presence,
            $directories,
            $after,
            Declarations::none(),
        );
    }

    /**
     * @param array<
     *     value-of<TargetKind>,
     *     array<string, string>,
     * > $versions the version that removed each migration, by its name
     *
     * @throws InvalidExtensionException when a name or a version
     *                                   breaks its rule
     */
    private function removed(array $versions): RemovedMigrations
    {
        $removed = RemovedMigrations::none();

        foreach ($versions as $kind => $ofKind) {
            foreach ($ofKind as $name => $version) {
                try {
                    // PHP makes the key of a list, or of digits, an integer
                    $removed = $removed->with(
                        TargetKind::from($kind),
                        new MigrationName((string) $name),
                        $version,
                    );
                } catch (InvalidArgumentException $exception) {
                    throw InvalidExtensionException::invalidRemovedMigration(
                        $this->id,
                        (string) $name,
                        $version,
                        $exception,
                    );
                }
            }
        }

        return $removed;
    }

    /**
     * @param array<string, list<string>> $labels those of the other migrations
     *                                            (`MigrationId::label()`),
     *                                            by the name of the one
     *                                            of the extension
     *
     * @throws InvalidExtensionException when a name or a label
     *                                   breaks its rule
     */
    private function linked(array $labels): LinkedMigrations
    {
        $linked = LinkedMigrations::none();

        foreach ($labels as $name => $others) {
            foreach ($others as $label) {
                try {
                    // PHP makes the key of a list, or of digits, an integer
                    $linked = $linked->with(
                        new MigrationName((string) $name),
                        MigrationId::ofLabel($label),
                    );
                } catch (InvalidArgumentException $exception) {
                    throw InvalidExtensionException::invalidDependency(
                        $this->id,
                        (string) $name,
                        $label,
                        $exception,
                    );
                }
            }
        }

        return $linked;
    }

    /**
     * each as registered:
     * a root trimmed of its separator would name no directory
     *
     * @return array<value-of<TargetKind>, string>
     */
    private static function directories(
        ?string $installation,
        ?string $network,
        ?string $site,
    ): array {
        $directories = [];

        if (null !== $installation) {
            $directories[TargetKind::Installation->value] = $installation;
        }

        if (null !== $network) {
            $directories[TargetKind::Network->value] = $network;
        }

        if (null !== $site) {
            $directories[TargetKind::Site->value] = $site;
        }

        return $directories;
    }

    /**
     * the id an extension author gave, whose breach of the rule
     * is the extension's error
     *
     * @throws InvalidExtensionException
     */
    private static function extensionId(string $id): ExtensionId
    {
        try {
            return new ExtensionId($id);
        } catch (InvalidArgumentException $exception) {
            throw InvalidExtensionException::invalidId($id, $exception);
        }
    }

    /**
     * @param list<string> $ids
     *
     * @return list<ExtensionId>
     *
     * @throws InvalidExtensionException when an id breaks its rule
     */
    private static function extensionIds(array $ids): array
    {
        return array_map(self::extensionId(...), $ids);
    }
}
