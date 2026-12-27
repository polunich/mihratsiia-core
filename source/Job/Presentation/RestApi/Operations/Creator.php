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

namespace Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Operations;

use Closure;
use InvalidArgumentException;
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Start;
use Polunich\Mihratsiia\Core\Job\Application\Read\Reader;
use Polunich\Mihratsiia\Core\Job\Application\Read\View;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\JobParameterShapes;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Members;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\UnprocessableContentException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\CreateResource;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\ResourceCreator;

/**
 * @internal starts a job of the request's origin over the sites its filter
 *           keeps, every site that is not blocked without one;
 *           its client steps it.
 *           a filter sent for a kind that chooses its sites itself
 *           is refused; a kind a client may not start, as the module
 *           of the kind decides (`StartableJobParametersShape`),
 *           the codec of `parameters` refuses before it reaches the start
 *
 * @implements ResourceCreator<View>
 */
final readonly class Creator implements ResourceCreator
{
    public const string SITE_FILTER_REFUSED = QualifiedName::PLATFORM_NAMESPACE
        . '_site_filter_refused';

    /**
     * @param Closure(): Start $start
     * @param Closure(): Reader $read
     */
    public function __construct(
        private Closure $start,
        private Closure $read,
        private JobParameterShapes $shapes,
    ) {}

    /**
     * @throws UnprocessableContentException when the kind chooses its sites
     *                                       and a filter is sent
     * @throws ParametersTooLargeException when its sites and parameters take
     *                                     more than a job keeps
     * @throws Explained what the choice of the sites explains
     * @throws ListenerFailedException when the code of an extension fails
     *                                 as the sites are chosen
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    #[Override]
    public function create(CreateResource $operation): View
    {
        $members = Members::required($operation->attributes, 'parameters');
        $sites   = Members::optional($operation->attributes, 'siteFilter');
        $members = is_array($members) ? $members : [];

        if ($sites instanceof Filter && $this->shapes->choosesSites($members)) {
            throw new UnprocessableContentException([
                new ErrorDescription(
                    self::SITE_FILTER_REFUSED,
                    pointer: '/data/attributes/siteFilter',
                ),
            ]);
        }

        try {
            $parameters = $this->shapes->parameters(
                $members,
                $sites instanceof Filter ? $sites : null,
            );
        } catch (InvalidArgumentException $exception) {
            // the codec of the kind read every member by the rule of its id
            throw new LogicException(
                sprintf(
                    'the parameters of a job the REST API read break a rule: %s',
                    $exception->getMessage(),
                ),
                0,
                $exception,
            );
        }

        return ($this->read)()->view(
            ($this->start)()($parameters, RequestOrigin::current()),
        );
    }
}
