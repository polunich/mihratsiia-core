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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Extensions;

use DateTimeImmutable;
use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Installation\SiteOption;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Installation\SiteOptions;

/**
 * the options wordpress loads plugins and themes from, read for any site,
 * and the directory of must-use plugins
 */
final class OptionPresences implements Presences
{
    /**
     * the option of a site that names the plugins it activated,
     * each by its basename
     */
    private const string PLUGINS_OPTION = 'active_plugins';

    /**
     * the options of a site that name its theme and the parent of it,
     * or the theme again where it has none, each by its directory
     */
    private const array THEME_OPTIONS = ['stylesheet', 'template'];

    /**
     * the option of the network that names the plugins activated for all
     * of its sites, each by its basename
     */
    private const string NETWORK_PLUGINS_OPTION = 'active_sitewide_plugins';

    /**
     * @var array<string, bool> by plugin file, whether it lies
     *                          in the directory of must-use plugins
     */
    private array $loadedAsMustUsePlugins = [];

    /**
     * @param Networks $networks the sites asked of are those of the network
     *                           of the process
     */
    public function __construct(
        private readonly SiteOptions $siteOptions,
        private readonly Networks $networks,
    ) {}

    /**
     * the actions wordpress fires once it stored other plugins
     * or another theme for the current site
     *
     * @return list<string>
     */
    public static function siteChangeActions(): array
    {
        return self::changeActions(
            'option',
            [self::PLUGINS_OPTION, ...self::THEME_OPTIONS],
        );
    }

    /**
     * the actions wordpress fires once it stored other plugins for every site
     * of a network, each with the id of the network as its last argument;
     * none on a single site, which loads no plugins of a network
     *
     * @return list<string>
     */
    public static function networkChangeActions(): array
    {
        if (! is_multisite()) {
            return [];
        }

        return self::changeActions(
            'site_option',
            [self::NETWORK_PLUGINS_OPTION],
        );
    }

    /**
     * the actions of an option added, updated and deleted,
     * which wordpress names by the option
     *
     * @param list<string> $options
     *
     * @return list<string>
     */
    private static function changeActions(string $kind, array $options): array
    {
        $actions = [];

        foreach ($options as $option) {
            foreach (['add', 'update', 'delete'] as $change) {
                $actions[] = $change . '_' . $kind . '_' . $option;
            }
        }

        return $actions;
    }

    /**
     * a plugin runs on a site where it is activated,
     * for the site or for the network, and on every site
     * where its file lies in the directory of must-use plugins,
     * by wordpress's model of must-use plugins:
     * wordpress loads every PHP file at the top of that directory once,
     * at the start of each request, whatever the site (`wp-settings.php`).
     * a file deeper in it runs where a loader there loads it, such as
     * `roots/bedrock-autoloader`, and is taken to follow the same model;
     * a loader that leaves some sites out breaks it.
     * where a file lies is read once,
     * since what the request loaded stays loaded
     */
    #[Override]
    public function isPluginActive(string $pluginFile, SiteId $siteId): bool
    {
        return $this->isActivated($pluginFile, $siteId)
            || $this->isLoadedAsMustUsePlugin($pluginFile);
    }

    private function isLoadedAsMustUsePlugin(string $pluginFile): bool
    {
        return $this->loadedAsMustUsePlugins[$pluginFile]
            ??= null !== PluginDirectories::location(
                $pluginFile,
                WPMU_PLUGIN_DIR,
            );
    }

    /**
     * the owner of a plugin names it by its basename, as the option
     * of the network does, or by the path of its file below the directory
     * of must-use plugins, where it is loaded on every site
     */
    #[Override]
    public function isNetworkWide(Owner $owner): bool
    {
        return match ($owner->kind) {
            OwnerKind::MustUsePlugin => true,
            OwnerKind::Plugin        => $this->isActivatedOnNetwork(
                $owner->location,
            ) || is_file(WPMU_PLUGIN_DIR . '/' . $owner->location),
            OwnerKind::Theme => false,
        };
    }

    /**
     * `activate_plugin()` writes the time of the activation
     * beside the basename of the plugin; a value that is no time,
     * as code that writes the option itself may leave one, tells none
     */
    #[Override]
    public function networkActivationTime(Owner $owner): ?DateTimeImmutable
    {
        if (OwnerKind::Plugin !== $owner->kind) {
            return null;
        }

        $time = $this->networkPlugins()[$owner->location] ?? null;

        return is_int($time) && $time > 0
            ? DateTimeImmutable::createFromTimestamp($time)
            : null;
    }

    /**
     * the options of the sites are read in one statement
     * (`SiteOptions`), not site by site
     */
    #[Override]
    public function sitesRunning(Owner $owner, array $siteIds): array
    {
        if ($this->isNetworkWide($owner)) {
            return $siteIds;
        }

        $options = $this->siteOptions->values(
            $siteIds,
            OwnerKind::Theme === $owner->kind
                ? self::THEME_OPTIONS
                : [self::PLUGINS_OPTION],
        );
        $running = [];

        foreach ($siteIds as $siteId) {
            if (self::runs($owner, $options[$siteId->value] ?? [])) {
                $running[] = $siteId;
            }
        }

        return $running;
    }

    /**
     * whether a site that holds the options runs the code of an owner
     * that does not run on every site
     *
     * @param array<string, mixed> $options
     */
    private static function runs(Owner $owner, array $options): bool
    {
        if (OwnerKind::Theme !== $owner->kind) {
            return self::listsPlugin(
                $options[self::PLUGINS_OPTION] ?? [],
                $owner->location,
            );
        }

        foreach (self::THEME_OPTIONS as $name) {
            if ($owner->location === ($options[$name] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * the option names a plugin by its basename, the option
     * `wp_get_active_and_valid_plugins()` loads from
     */
    private function isActivated(string $pluginFile, SiteId $siteId): bool
    {
        $basename = plugin_basename($pluginFile);

        return $this->isActivatedOnNetwork($basename)
            || self::listsPlugin(
                SiteOption::value($siteId, self::PLUGINS_OPTION, []),
                $basename,
            );
    }

    /**
     * @param mixed $plugins the value of `PLUGINS_OPTION`
     */
    private static function listsPlugin(mixed $plugins, string $basename): bool
    {
        return is_array($plugins) && in_array($basename, $plugins, true);
    }

    /**
     * `NETWORK_PLUGINS_OPTION` names a plugin by its basename, as keys,
     * the option `wp_get_active_network_plugins()` loads from.
     * core loads the network's on a network alone (`wp-settings.php`),
     * and on a single site `get_network_option()` reads an option of the site
     */
    private function isActivatedOnNetwork(string $basename): bool
    {
        return array_key_exists($basename, $this->networkPlugins());
    }

    /**
     * @return array<array-key, mixed> by the basename of each plugin
     *                                 activated for the network,
     *                                 what the option keeps beside it
     */
    private function networkPlugins(): array
    {
        if (! is_multisite()) {
            return [];
        }

        $plugins = get_network_option(
            $this->networks->servedId()->value,
            self::NETWORK_PLUGINS_OPTION,
            [],
        );

        return is_array($plugins) ? $plugins : [];
    }

    #[Override]
    public function isThemeActive(string $directory, SiteId $siteId): bool
    {
        foreach (self::THEME_OPTIONS as $name) {
            if ($directory === SiteOption::value($siteId, $name, '')) {
                return true;
            }
        }

        return false;
    }
}
