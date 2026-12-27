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

namespace Polunich\Mihratsiia\Core\Site\Presentation\RestApi;

use Closure;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\FilterCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryableAttribute;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\NumberIdCodec;
use Polunich\Mihratsiia\Core\Site\Domain\Site;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;
use Polunich\Mihratsiia\Core\Site\Presentation\Profile;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\BooleanCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Relationship;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResourceType;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoader;

/**
 * @internal the part of the REST API that tells of the sites:
 *           the type `sites`, and what the modules of the kinds of work read
 *           below a site, through the relationships they contribute
 */
final class Declaration
{
    /**
     * the error of a related reader of a site that asks a process of the site
     * and gets no answer, written with the route it reads and the code
     * of the failure (`UnreachedMapper::CODE`)
     */
    public const string LOOPBACK_FAILED
        = 'a loopback request to a process of the site %s names failed, `%s`:'
        . ' the server could not reach the site,'
        . ' or the site answered with no result.'
        . ' the detail names the site and why,'
        . ' and the REST API of the site itself, as its own admin'
        . ' (`adminUrl`) reaches it, works without a loopback';

    private function __construct() {}

    /**
     * @param Closure(): SiteDirectory $siteDirectory
     * @param Fields $fields every field a query of sites knows,
     *                       those the modules add below a site among them
     * @param list<Relationship> $relationships what the modules read below
     *                                          a site, in the order given
     * @param array<
     *     string,
     *     Closure(): RelatedLoader<covariant object>,
     * > $relatedLoaders what loads the records of each of those relationships
     *                   that need one, by its name
     */
    public static function sites(
        Implementation $permission,
        Closure $siteDirectory,
        Fields $fields,
        array $relationships,
        array $relatedLoaders,
    ): ResourceType {
        $type = ResourceType::make('sites')
            ->idParameter('siteId')
            ->id(
                new NumberIdCodec(),
                static fn(Site $site): string => (string) $site->id->value,
            )
            ->filterId(...FilterCodec::operators(SiteFields::id()))
            ->only(OperationKind::FetchCollection, OperationKind::FetchResource)
            ->attribute(Attribute::make('name', new StringCodec())
                ->accessor(
                    static fn(Site $site): string => Profile::name($site->id),
                ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('url', new StringCodec())
                    ->accessor(static fn(Site $site): string => $site->url)
                    ->description(
                        'the domain and the path of the site;'
                            . ' the filter `@containsi` searches both',
                    ),
                SiteFields::url(),
            ))
            ->attribute(self::state(
                SiteFields::isBlocked(),
                static fn(Site $site): bool => $site->isBlocked(),
                'whether WordPress blocks the site: it is archived, spam'
                    . ' or deleted, and WordPress ends each request to it'
                    . ' that no super admin sends. a job without'
                    . ' a `siteFilter` leaves the site out, and one whose'
                    . ' filter names it gets no answer from it over HTTP:'
                    . ' WP-CLI and the site\'s own admin (`adminUrl`) work'
                    . ' on it',
            ))
            ->attribute(self::state(
                SiteFields::isArchived(),
                static fn(Site $site): bool => $site->isArchived,
                'whether the site is archived',
            ))
            ->attribute(self::state(
                SiteFields::isSpam(),
                static fn(Site $site): bool => $site->isSpam,
                'whether the site is marked as spam',
            ))
            ->attribute(self::state(
                SiteFields::isDeleted(),
                static fn(Site $site): bool => $site->isDeleted,
                'whether the site is flagged for deletion, its tables still'
                    . ' there, or was never activated',
            ))
            ->attribute(Attribute::make('adminUrl', new StringCodec())
                ->accessor(
                    static fn(Site $site): string
                        => Profile::adminUrl($site->id),
                )
                ->description(
                    'the address of the site\'s own admin, ending in a slash,'
                        . ' as WordPress gives it (`get_admin_url()`):'
                        . ' a page of that admin runs in a process of the site,'
                        . ' which reads the site without a loopback request',
                ));

        foreach ($relationships as $relationship) {
            $type->relationship($relationship);
        }

        return $type
            ->reader(
                Implementation::factory(
                    static fn(): SiteStore
                        => new SiteStore($siteDirectory(), $fields),
                ),
            )
            ->loader(
                Implementation::factory(
                    static fn(): SiteStore
                        => new SiteStore($siteDirectory(), $fields),
                ),
            )
            ->relatedLoader(
                Implementation::factory(
                    static fn(): SiteRelatedLoader
                        => new SiteRelatedLoader($relatedLoaders),
                ),
            )
            ->permission(OperationKind::FetchCollection, $permission)
            ->permission(OperationKind::FetchResource, $permission)
            ->permission(OperationKind::FetchRelated, $permission)
            ->defaultSort('id')
            ->description(
                'one site of the network with its name, its address and'
                    . ' whether WordPress blocks it;'
                    . ' what the modules keep of a site is read below it,'
                    . ' through its relationships,'
                    . ' and this reads no other site',
            );
    }

    /**
     * @param Closure(Site): bool $accessor
     * @param literal-string $description
     */
    private static function state(
        Field $field,
        Closure $accessor,
        string $description,
    ): Attribute {
        return QueryableAttribute::of(
            Attribute::make($field->name, new BooleanCodec())
                ->accessor($accessor)
                ->description($description),
            $field,
        );
    }
}
