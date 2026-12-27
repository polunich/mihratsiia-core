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
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\MustUsePresence;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\PluginPresence;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presence;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\ThemePresence;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * a plugin or theme that brings migrations: a directory per target kind,
 * and where it is active. the id names its migrations
 * among those of every extension (`MigrationId`),
 * so it never changes once one of them was applied
 *
 * `after` orders extensions that both take part in a migrate run; it does
 * not require the other extension, whose absence leaves this one free to run,
 * as wordpress's own `Requires Plugins` is the place to require a plugin.
 * an extension that moves here from a runner of its own brings
 * an adapter for its files and a baseline of what that runner
 * applied (`withAdapter()`, `withBaseline()`)
 *
 * @api
 */
final readonly class Extension
{
    /**
     * the factories check the extension (`checked()`);
     * a copy made with an adapter or a baseline keeps what they checked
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
        public ?Adapter $adapter = null,
        /**
         * @internal
         */
        public ?Baseline $baseline = null,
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
            $adapter,
            $this->baseline,
        );
    }

    /**
     * what the extension applied with a runner of its own before it came here,
     * which is taken as applied and not run again
     */
    public function withBaseline(Baseline $baseline): self
    {
        return new self(
            $this->id,
            $this->presence,
            $this->directories,
            $this->after,
            $this->adapter,
            $baseline,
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

        return new self($id, $presence, $directories, $after);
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
