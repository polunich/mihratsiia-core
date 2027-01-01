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

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Scope;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\NetworkScope;

/**
 * the rows of the ledger in each scope (`Scope`), as a condition
 * on the columns `target_kind` and `target_id` of a statement
 */
final readonly class TargetScope
{
    public function __construct(
        private NetworkScope $networkScope,
    ) {}

    /**
     * @param non-empty-list<Scope> $scopes
     */
    public function anyOf(array $scopes): Fragment
    {
        return Fragment::joined(
            '',
            '(',
            Fragment::joined(' OR ', ...array_map($this->of(...), $scopes)),
            ')',
        );
    }

    public function of(Scope $scope): Fragment
    {
        return match ($scope) {
            Scope::Installation  => self::ofKind(TargetKind::Installation),
            Scope::Network       => $this->ofNetwork(),
            Scope::OtherNetworks => Fragment::joined(
                '',
                '(NOT ',
                self::ofKind(TargetKind::Installation),
                ' AND NOT ',
                $this->ofNetwork(),
                ')',
            ),
        };
    }

    /**
     * the rows of `Scope::Network` whose network or site is gone
     */
    public function ofGone(): Fragment
    {
        return self::ofNetworksAndSites(
            $this->networkScope->ofGoneNetwork('`target_id`'),
            $this->networkScope->ofGoneSite('`target_id`'),
        );
    }

    private function ofNetwork(): Fragment
    {
        return self::ofNetworksAndSites(
            $this->networkScope->ofNetwork('`target_id`'),
            $this->networkScope->ofSite('`target_id`'),
        );
    }

    /**
     * the rows of the networks and of the sites, each by its condition
     */
    private static function ofNetworksAndSites(
        Fragment $networks,
        Fragment $sites,
    ): Fragment {
        return Fragment::joined(
            '',
            '((',
            self::ofKind(TargetKind::Network),
            ' AND ',
            $networks,
            ') OR (',
            self::ofKind(TargetKind::Site),
            ' AND ',
            $sites,
            '))',
        );
    }

    private static function ofKind(TargetKind $kind): Fragment
    {
        return new Fragment('(`target_kind` = %s)', [$kind->value]);
    }
}
