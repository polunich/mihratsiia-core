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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure\Loopback;

use Closure;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Application\ServeSentCall;
use Polunich\Mihratsiia\Core\Site\Domain\SentCall;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Codec;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use Throwable;
use WeakMap;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * the REST API route a process serves loopback calls on:
 * `POST /<namespace>/loopback` with `{"key": "..."}`,
 * the side of the process that answers `RemoteProcesses`.
 * the key is the whole authorization, so the route takes no user:
 * it carries no cookie and acts on nobody's behalf.
 * the call is served in this process within the limits of this request,
 * and never travels further, so a loopback cannot loop.
 * the answer is the envelope of `Codec`, with 409 for a refusal,
 * as of another run holding the lock or of a call made for another network
 * or another site than this process serves,
 * and 500 for any other failure, so a log of the server tells them apart.
 * the envelope carries the kind of a failure and its message, not its trace,
 * so a 500 is logged here with its throwable; a refusal is not logged.
 * only a process of the installation speaks to the route
 *
 * @internal
 */
final class Endpoint
{
    public const string ROUTE = '/loopback';

    /**
     * @var WeakMap<WP_REST_Request, SentCall<object>>
     *                                                 the call each authorized
     *                                                 request's key stood for
     */
    private WeakMap $calls;

    /**
     * @param Closure(): Keys $keys resolved when a request comes with a key
     * @param Closure(): ServeSentCall $serveSentCall resolved when a call
     *                                                is served
     * @param SiteId $siteId the site of this process, which the log names
     * @param non-falsy-string $routeNamespace the namespace the route
     *                                         is registered on
     * @param Closure(): Limits $requestLimits the limits of work
     *                                         inside this request
     * @param Closure(): Codec $codec resolved when a call is answered,
     *                                with the kinds registered
     */
    public function __construct(
        private readonly Closure $keys,
        private readonly Closure $serveSentCall,
        private readonly SiteId $siteId,
        private readonly string $routeNamespace,
        private readonly Closure $requestLimits,
        private readonly LoggerInterface $logger,
        private readonly Closure $codec,
    ) {
        $this->calls = new WeakMap();
    }

    public static function url(SiteId $siteId, string $routeNamespace): string
    {
        return get_rest_url($siteId->value, $routeNamespace . self::ROUTE);
    }

    public function register(): void
    {
        register_rest_route($this->routeNamespace, self::ROUTE, [
            'methods'             => 'POST',
            'callback'            => $this->serve(...),
            'permission_callback' => $this->authorize(...),
            'args'                => [
                'key' => ['type' => 'string', 'required' => true],
            ],
        ]);
    }

    /**
     * takes the key: a request is allowed once,
     * with the call the key stood for. a key the database cannot
     * be asked for is logged and refused with 500, as a failed call is,
     * since core lets what a permission callback throws end the request
     */
    private function authorize(WP_REST_Request $request): bool|WP_Error
    {
        $key = $request->get_param('key');

        try {
            $sent = is_string($key) ? ($this->keys)()->take($key) : null;
        } catch (DatabaseException $exception) {
            $this->logger->error(
                'the loopback key could not be taken on site {siteId}',
                [
                    'siteId'    => $this->siteId->value,
                    'exception' => $exception,
                ],
            );

            return new WP_Error(
                'loopback_key_unreadable',
                'the loopback key could not be read',
                ['status' => 500],
            );
        }

        if (null === $sent) {
            return new WP_Error(
                'loopback_key_refused',
                'the loopback key is unknown, used or expired',
                ['status' => 403],
            );
        }

        $this->calls[$request] = $sent;

        return true;
    }

    private function serve(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $sent = $this->calls[$request] ?? null;

        if (null === $sent) {
            return new WP_Error(
                'loopback_key_refused',
                'the request was not authorized by a key',
                ['status' => 403],
            );
        }

        try {
            $answer = ($this->serveSentCall)()(
                $sent->narrowedTo(($this->requestLimits)()),
            );
        } catch (LockHeldException|UnreachedException $exception) {
            return new WP_REST_Response(
                ($this->codec)()->failure($exception),
                409,
            );
        } catch (Throwable $exception) {
            $this->logger->error(
                'the loopback call on site {siteId} failed',
                [
                    'siteId'    => $this->siteId->value,
                    'exception' => $exception,
                ],
            );

            return new WP_REST_Response(
                ($this->codec)()->failure($exception),
                500,
            );
        }

        return new WP_REST_Response(
            ($this->codec)()->result($sent->call, $answer),
            200,
        );
    }
}
