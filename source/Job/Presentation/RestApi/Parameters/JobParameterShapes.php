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

namespace Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters;

use Closure;
use InvalidArgumentException;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Application\Kinds;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Lifecycle;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\OneOfCodec;

/**
 * the shapes of the parameters of every kind of job the REST API declares,
 * by kind, as the modules that add the kinds registered them,
 * without calling wordpress, as the REST API is declared
 *
 * @internal
 */
final class JobParameterShapes
{
    /**
     * each shape's reading of parameters, as closures that hand it parameters
     * of its class alone, and its reading of the members of a job a client
     * starts, none for a kind no client may start
     *
     * @var array<
     *     string,
     *     array{
     *         codec: ObjectCodec,
     *         members: Closure(Parameters<object>): array<string, mixed>,
     *         parameters: (Closure(
     *             array<int|string, mixed>,
     *             ?Filter,
     *         ): Parameters<object>)|null,
     *         takesSiteFilter: bool,
     *     },
     * >
     */
    private array $shapes = [];

    /**
     * @template P of Parameters<object>
     *
     * @param JobParametersShape<P> $shape
     *
     * @throws LogicException when a shape of the kind is registered already
     */
    public function register(JobParametersShape $shape): void
    {
        $kind  = $shape->kind();
        $class = $shape->parametersClass();

        QualifiedName::check($kind);

        if (isset($this->shapes[$kind])) {
            throw new LogicException(
                sprintf(
                    'the parameters of a job of the kind %s have a shape already',
                    $kind,
                ),
            );
        }

        $read            = null;
        $takesSiteFilter = false;

        if ($shape instanceof StartableJobParametersShape) {
            $read = static fn(array $members, ?Filter $siteFilter): Parameters
                => $shape->parameters($members, $siteFilter);
            $takesSiteFilter = $shape->takesSiteFilter();
        }

        $this->shapes[$kind] = [
            'codec'   => $shape->codec(),
            'members' => static fn(Parameters $parameters): array
                => self::membersBy($shape, $class, $kind, $parameters),
            'parameters'      => $read,
            'takesSiteFilter' => $takesSiteFilter,
        ];
    }

    /**
     * @template P of Parameters<object>
     *
     * @param JobParametersShape<P> $shape
     * @param class-string<P> $class
     * @param Parameters<object> $parameters
     *
     * @return array<string, mixed>
     *
     * @throws LogicException when the parameters are of another class
     *                        than the shape reads
     */
    private static function membersBy(
        JobParametersShape $shape,
        string $class,
        string $kind,
        Parameters $parameters,
    ): array {
        if (! $parameters instanceof $class) {
            throw new LogicException(
                sprintf(
                    'a %s reached the shape of the kind %s',
                    $parameters::class,
                    $kind,
                ),
            );
        }

        return $shape->members($parameters);
    }

    /**
     * fails where a kind of job has no shape
     * for the REST API to read its parameters by,
     * or a shape reads the parameters of no kind of job,
     * once every module declared its shapes
     *
     * @throws LogicException naming the kinds of either
     */
    public function verify(Kinds $kinds): void
    {
        $names     = $kinds->names();
        $shaped    = array_keys($this->shapes);
        $unshaped  = array_diff($names, $shaped);
        $unclaimed = array_diff($shaped, $names);
        $defects   = [];

        if ([] !== $unshaped) {
            $defects[] = sprintf(
                'no shape of the parameters of a job of the kind %s is declared',
                implode(', ', $unshaped),
            );
        }

        if ([] !== $unclaimed) {
            $defects[] = sprintf(
                'a shape of the parameters of %s is declared, which no module adds as a kind of job',
                implode(', ', $unclaimed),
            );
        }

        if ([] !== $defects) {
            throw new LogicException(implode('; ', $defects));
        }
    }

    /**
     * the attribute `parameters`: one object a kind,
     * the kind its member `kind`. a kind no client may start
     * is visible in a response alone,
     * so the contract of a creation leaves it out and the codec refuses it
     *
     * @return OneOfCodec<array<int|string, mixed>>
     */
    public function codec(): OneOfCodec
    {
        return new OneOfCodec(
            'kind',
            array_map(
                static fn(array $entry): ObjectCodec => $entry['codec'],
                $this->shapes,
            ),
            self::kindOf(...),
            array_map(
                static fn(): array => [Lifecycle::Read],
                array_filter(
                    $this->shapes,
                    static fn(array $entry): bool
                        => null === $entry['parameters'],
                ),
            ),
        );
    }

    /**
     * @param Parameters<object> $parameters
     *
     * @return array<string, mixed>
     *
     * @throws LogicException when no shape of the kind is declared
     */
    public function members(Parameters $parameters): array
    {
        return $this->entry($parameters->kind())['members']($parameters);
    }

    /**
     * the parameters of a job a client starts, read from the members
     *
     * @param array<int|string, mixed> $members as the codec of their kind
     *                                          decoded them for a creation
     *
     * @return Parameters<object>
     *
     * @throws InvalidArgumentException when an id among the members
     *                                  breaks its rule
     * @throws LogicException when the members name a kind no client may start,
     *                        which that codec refuses
     * @throws Explained what the choice of the sites explains
     * @throws DatabaseException
     * @throws ListenerFailedException when the code of an extension fails
     *                                 as the sites are chosen
     */
    public function parameters(array $members, ?Filter $siteFilter): Parameters
    {
        $kind = self::kindOf($members);
        $read = $this->shapes[$kind]['parameters'] ?? null;

        if (null === $read) {
            throw new LogicException(
                sprintf(
                    'a client reached the start of a job of the kind %s, which no client may start and the codec of `parameters` refuses',
                    $kind,
                ),
            );
        }

        return $read($members, $siteFilter);
    }

    /**
     * whether a job of the kind the members name chooses its sites itself,
     * so that a client who starts one names none
     *
     * @param array<int|string, mixed> $members as `parameters()` takes them
     */
    public function choosesSites(array $members): bool
    {
        $entry = $this->shapes[self::kindOf($members)] ?? null;

        return null !== ($entry['parameters'] ?? null)
            && ! $entry['takesSiteFilter'];
    }

    /**
     * whether a client may start a job of the kind, and take one a step on
     */
    public function isStartable(string $kind): bool
    {
        return null !== ($this->shapes[$kind]['parameters'] ?? null);
    }

    /**
     * @return list<string> the kinds a client may start, in the order declared
     */
    public function startableKinds(): array
    {
        return array_keys(
            array_filter(
                $this->shapes,
                static fn(array $entry): bool => null !== $entry['parameters'],
            ),
        );
    }

    /**
     * the kind the members name; none where they name no string
     *
     * @param array<int|string, mixed> $members
     */
    private static function kindOf(array $members): string
    {
        $kind = $members['kind'] ?? null;

        if (is_string($kind)) {
            return $kind;
        }

        return '';
    }

    /**
     * @return array{
     *     codec: ObjectCodec,
     *     members: Closure(Parameters<object>): array<string, mixed>,
     *     parameters: (Closure(
     *         array<int|string, mixed>,
     *         ?Filter,
     *     ): Parameters<object>)|null,
     *     takesSiteFilter: bool,
     * }
     *
     * @throws LogicException
     */
    private function entry(string $kind): array
    {
        $entry = $this->shapes[$kind] ?? null;

        if (null === $entry) {
            throw new LogicException(
                sprintf(
                    'no shape of the parameters of a job of the kind %s is declared',
                    $kind,
                ),
            );
        }

        return $entry;
    }
}
