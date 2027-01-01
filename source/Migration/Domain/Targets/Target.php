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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Targets;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what one application of a migration changes: the installation as a whole,
 * one network, or one site
 *
 * @api
 */
final readonly class Target
{
    /**
     * the id of the installation, which has none of its own (`id()`),
     * below every id of a network and of a site
     */
    private const int INSTALLATION_ID = 0;

    /**
     * what `key()` gives, as a bare pattern to embed: no delimiters, anchors
     * or capturing group
     *
     * @internal
     */
    public const string KEY_PATTERN = '(?:' . TargetKind::Installation->value
        . '|' . TargetKind::Network->value . '-' . NetworkId::PATTERN
        . '|' . TargetKind::Site->value . '-' . SiteId::PATTERN . ')';

    /**
     * @param NetworkId|null $networkId the network it is,
     *                                  null for the installation and for a site
     * @param SiteId|null $siteId the site it is, null for the installation
     *                            and for a network
     */
    private function __construct(
        private TargetKind $kind,
        public ?NetworkId $networkId,
        public ?SiteId $siteId,
    ) {}

    /**
     * the installation as a whole, whatever its networks
     */
    public static function installation(): self
    {
        return new self(TargetKind::Installation, null, null);
    }

    /**
     * one network as a whole; a single site is the one site of the network 1
     */
    public static function network(NetworkId $networkId): self
    {
        return new self(TargetKind::Network, $networkId, null);
    }

    public static function site(SiteId $siteId): self
    {
        return new self(TargetKind::Site, null, $siteId);
    }

    /**
     * the targets of a process that belong to no site, in the order
     * a migrate run takes them
     *
     * @internal
     *
     * @param NetworkId $networkId the network of the process
     *
     * @return non-empty-list<self>
     */
    public static function aboveSites(NetworkId $networkId): array
    {
        return [self::installation(), self::network($networkId)];
    }

    /**
     * the targets whose migrations those of this one build on:
     * the ones above it, from the installation down, and itself
     *
     * @internal
     *
     * @param NetworkId $networkId the network of the process
     *
     * @return non-empty-list<self>
     */
    public function fromAbove(NetworkId $networkId): array
    {
        return match ($this->kind) {
            TargetKind::Installation => [$this],
            TargetKind::Network      => [self::installation(), $this],
            TargetKind::Site         => [...self::aboveSites($networkId), $this],
        };
    }

    /**
     * the target of a kind an id names, as `id()` writes it
     *
     * @internal
     *
     * @throws InvalidArgumentException when no target of the kind has the id
     */
    public static function of(TargetKind $kind, int $id): self
    {
        if (TargetKind::Installation === $kind && self::INSTALLATION_ID !== $id) {
            throw new InvalidArgumentException(
                sprintf(
                    'the installation has the id %d, %d given',
                    self::INSTALLATION_ID,
                    $id,
                ),
            );
        }

        return match ($kind) {
            TargetKind::Installation => self::installation(),
            TargetKind::Network      => self::network(new NetworkId($id)),
            TargetKind::Site         => self::site(new SiteId($id)),
        };
    }

    /**
     * what tells it from the others of its kind: the id of the network
     * or of the site, 0 for the installation
     *
     * @internal
     */
    public function id(): int
    {
        return $this->networkId->value
            ?? $this->siteId->value
            ?? self::INSTALLATION_ID;
    }

    /**
     * whether it is a site, and neither a network nor the installation
     *
     * @phpstan-assert-if-true SiteId $this->siteId
     */
    public function isSite(): bool
    {
        return null !== $this->siteId;
    }

    public function kind(): TargetKind
    {
        return $this->kind;
    }

    /**
     * `installation`, `network-<id>` or `site-<id>`: one text for one target,
     * of characters a URL takes as they are
     *
     * @internal
     */
    public function key(): string
    {
        return $this->named('-');
    }

    /**
     * `installation`, `network <id>` or `site <id>`
     */
    public function label(): string
    {
        return $this->named(' ');
    }

    private function named(string $separator): string
    {
        return TargetKind::Installation === $this->kind
            ? $this->kind->value
            : $this->kind->value . $separator . $this->id();
    }
}
