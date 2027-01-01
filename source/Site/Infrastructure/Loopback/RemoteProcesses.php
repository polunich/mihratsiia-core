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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure\Loopback;

use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\Json;
use Polunich\Mihratsiia\Core\Site\Domain\Processes;
use Polunich\Mihratsiia\Core\Site\Domain\SentCall;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Codec;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use WP_Error;

/**
 * the processes of the other sites, reached by a loopback request:
 * the server posts a one-time key to the site's REST API route,
 * and the process serving that request, which loaded the site's theme
 * and plugins, serves the call the key stands for (`Endpoint`).
 *
 * the request is built as core builds its own loopbacks
 * (`WP_Site_Health::can_perform_loopback()`): `Cache-Control: no-cache`,
 * basic authentication passed on where the current request carries it.
 * unlike them it verifies the certificate of the site,
 * whatever `https_local_ssl_verify` says,
 * as the request may carry the operator's credentials;
 * a certificate of the site's own is trusted
 * by the filter `https_ssl_verify` of core, which may return its path.
 * it waits `LONGEST_WAIT_SECONDS`,
 * and the call is narrowed to that wait before it leaves,
 * so the site starts no work past half of it (`Limits::forCallerWaiting()`).
 * no cookie is sent: the address comes from the `home` option of the site,
 * filtered by `rest_url`, and a domain pointing
 * to another server must not receive the operator's session.
 * an address that leads to another site of the installation reaches a process
 * that refuses the call, which is for another site (`ServeSentCall`).
 * for the same reason the basic authentication of the current request
 * goes along only to the origin of the route of the site this process serves,
 * its scheme, host and port, wherever code switched the process to:
 * on a REST API request it may be the operator's application password,
 * and core sends it to the site's own address alone.
 * the loopback itself needs none, its key authorizes it.
 * a redirect is not followed, since it would turn the post into a get;
 * it is reported instead.
 * the keys of calls that never arrived are forgotten before a new one is issued
 */
final readonly class RemoteProcesses implements Processes
{
    /**
     * @param non-falsy-string $routeNamespace the namespace the loopback route
     *                                         is registered on
     */
    public function __construct(
        private Keys $keys,
        private Sites $sites,
        private string $routeNamespace,
        private Codec $codec,
        private LoggerInterface $logger,
    ) {}

    #[Override]
    public function serve(SentCall $sent): object
    {
        $sent = $sent->narrowedTo(
            Limits::forCallerWaiting(self::LONGEST_WAIT_SECONDS),
        );
        $url = Endpoint::url($sent->siteId, $this->routeNamespace);

        $this->keys->forgetExpired();

        $key = $this->keys->issue($sent);

        try {
            $response = wp_remote_post($url, [
                'body'        => Json::encode(['key' => $key]),
                'headers'     => $this->headers($url),
                'timeout'     => self::LONGEST_WAIT_SECONDS,
                'redirection' => 0,
                'sslverify'   => true,
            ]);
        } finally {
            $this->forgetKey($key);
        }

        if ($response instanceof WP_Error) {
            throw UnreachedException::unreachable(
                $url,
                $response->get_error_message(),
            );
        }

        $status   = (int) wp_remote_retrieve_response_code($response);
        $body     = wp_remote_retrieve_body($response);
        $document = Json::decodeIfValid($body);

        if (Codec::isEnvelope($document)) {
            return $this->codec->answer($sent->call, $document, $url);
        }

        if ($status >= 300 && $status < 400) {
            $location = wp_remote_retrieve_header($response, 'location');

            throw UnreachedException::redirected(
                $url,
                $status,
                is_array($location)
                    ? implode(', ', array_filter($location, is_string(...)))
                    : $location,
            );
        }

        throw UnreachedException::answered(
            $url,
            $status,
            is_array($document) && is_string($document['message'] ?? null)
                ? $document['message']
                : '',
        );
    }

    /**
     * a failure here is told to the log alone:
     * thrown, it would take the place of the answer of the site,
     * which did the work of the call.
     * the key left behind authorizes nothing once it was taken or expired
     */
    private function forgetKey(string $key): void
    {
        try {
            $this->keys->forget($key);
        } catch (DatabaseException $exception) {
            $this->logger->error(
                'could not forget the key of a loopback call',
                ['exception' => $exception],
            );
        }
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $url): array
    {
        $headers = [
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
            'Cache-Control' => 'no-cache',
        ];

        // credentials passed on to the site as the client sent them,
        // without the slashes wordpress adds to `$_SERVER`:
        // sanitizing would alter a password
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $user     = wp_unslash($_SERVER['PHP_AUTH_USER'] ?? null);
        $password = wp_unslash($_SERVER['PHP_AUTH_PW'] ?? null);
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        if (
            is_string($user)
            && is_string($password)
            && $this->isServedOrigin($url)
        ) {
            $headers['Authorization'] = 'Basic '
                . base64_encode($user . ':' . $password);
        }

        return $headers;
    }

    /**
     * whether the address is of the origin of the route of the site
     * this process serves, the one the credentials of the request were given to
     */
    private function isServedOrigin(string $url): bool
    {
        $origin = self::origin($url);

        return null !== $origin
            && $origin === self::origin(
                Endpoint::url($this->sites->servedId(), $this->routeNamespace),
            );
    }

    /**
     * the scheme, the host and the port of the address,
     * `<scheme>://<host>:<port>` in lowercase,
     * the port the default of the scheme where it names none;
     * null for an address without scheme or host
     */
    private static function origin(string $url): ?string
    {
        $parts = wp_parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);

        return sprintf(
            '%s://%s:%d',
            $scheme,
            strtolower($parts['host']),
            $parts['port'] ?? ('https' === $scheme ? 443 : 80),
        );
    }
}
