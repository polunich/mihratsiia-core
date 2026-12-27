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
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Job\Application\Perform\PerformStep;
use Polunich\Mihratsiia\Core\Job\Application\Read\View;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\PerformedElsewhereException;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\JobParameterShapes;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Members;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Endpoint\Handler;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Endpoint\Request;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Endpoint\Response;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Error\ForbiddenException;

/**
 * @internal one step of a job, within the time of this request: a site served,
 *           through the process of that site where it is another, and the job
 *           as the step left it. a site no process served is data of the step,
 *           and another process holding the lock stops the job,
 *           which the step tells, so a step answers 200 for either.
 *           a job of a kind no client starts, as a rollback that destroys
 *           data, takes no step of a client either: 403
 */
final readonly class PerformStepHandler implements Handler
{
    /**
     * the path parameter that carries the id of a job,
     * in every route of the type and in its step, named by its role,
     * as a parameter of a related route names the resource it belongs to
     */
    public const string JOB_ID = 'jobId';

    public const string KIND_REFUSED = QualifiedName::PLATFORM_NAMESPACE
        . '_kind_refused';

    /**
     * @param Closure(): PerformStep $step
     * @param Closure(): Limits $requestLimits the limits of work
     *                                         inside this request
     */
    public function __construct(
        private Closure $step,
        private Closure $requestLimits,
        private JobParameterShapes $shapes,
        private Wordings $wordings,
    ) {}

    /**
     * @throws ForbiddenException when no client may start a job of the kind
     * @throws NotFoundException
     * @throws PerformedElsewhereException when another process performs the job
     * @throws Explained what the work of the job's kind explains,
     *                   where this process serves the site
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    #[Override]
    public function handle(Request $request): Response
    {
        $view = Members::record($request, self::JOB_ID);

        if (! $view instanceof View) {
            throw new LogicException('the step is bound to a job');
        }

        if (! $this->shapes->isStartable($view->job->kind())) {
            throw new ForbiddenException([
                new ErrorDescription(
                    self::KIND_REFUSED,
                    detail: sprintf(
                        /* translators: %s: the name of a kind of job */
                        __(
                            'a client takes no job of the kind %s a step on; perform it with WP-CLI or from code',
                            'mihratsiia-core',
                        ),
                        $view->job->kind(),
                    ),
                ),
            ]);
        }

        return Response::meta(
            StepMeta::of(
                ($this->step)()(
                    $view->job->id,
                    ($this->requestLimits)(),
                ),
                $this->wordings,
            ),
        );
    }
}
