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

namespace Polunich\Mihratsiia\Core\Job\Infrastructure;

use Closure;
use InvalidArgumentException;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Application\Kinds;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use UnexpectedValueException;

/**
 * what a job was asked, as its row keeps it beside its kind:
 * the site filter, which every kind takes, and the members of the kind,
 * which the codec of the kind its module registered writes
 * and reads (`ParametersCodec`)
 */
final class StoredParameters
{
    /**
     * each codec by its kind, as closures that hand it parameters
     * of its class alone
     *
     * @var array<
     *     string,
     *     array{
     *         encode: Closure(Parameters<object>): array<string, mixed>,
     *         decode: Closure(
     *             array<array-key, mixed>,
     *             ?Filter,
     *         ): Parameters<object>,
     *     },
     * >
     */
    private array $codecs = [];

    /**
     * @param Fields $fields the fields of the sites the core knows,
     *                       which the site filter names
     */
    public function __construct(
        private readonly Fields $fields,
    ) {}

    /**
     * @template P of Parameters<object>
     *
     * @param ParametersCodec<P> $codec
     *
     * @throws LogicException when a codec of the kind is registered already,
     *                        or the name of the kind is wider than the column
     *                        a row keeps it in
     */
    public function register(ParametersCodec $codec): void
    {
        $kind  = $codec->kind();
        $class = $codec->parametersClass();

        QualifiedName::check($kind);

        if (strlen($kind) > QualifiedName::MAXIMUM_LENGTH) {
            throw new LogicException(
                sprintf(
                    'the kind of job %s is wider than the %d bytes a row keeps a kind in',
                    $kind,
                    QualifiedName::MAXIMUM_LENGTH,
                ),
            );
        }

        if (isset($this->codecs[$kind])) {
            throw new LogicException(
                sprintf(
                    'the parameters of a job of the kind %s have a codec already',
                    $kind,
                ),
            );
        }

        $this->codecs[$kind] = [
            'encode' => static fn(Parameters $parameters): array
                => self::encoded($codec, $class, $kind, $parameters),
            'decode' => static fn(
                array $stored,
                ?Filter $siteFilter,
            ): Parameters
                => $codec->decode($stored, $siteFilter),
        ];
    }

    /**
     * @template P of Parameters<object>
     *
     * @param ParametersCodec<P> $codec
     * @param class-string<P> $class
     * @param Parameters<object> $parameters
     *
     * @return array<string, mixed>
     *
     * @throws LogicException when the parameters are of another class
     *                        than the codec keeps
     */
    private static function encoded(
        ParametersCodec $codec,
        string $class,
        string $kind,
        Parameters $parameters,
    ): array {
        if (! $parameters instanceof $class) {
            throw new LogicException(
                sprintf(
                    'a %s reached the codec of the kind %s',
                    $parameters::class,
                    $kind,
                ),
            );
        }

        return $codec->encode($parameters);
    }

    /**
     * fails where a kind of job has no codec to keep its parameters in a row,
     * or a codec keeps the parameters of no kind of job,
     * once every module registered
     *
     * @throws LogicException naming the kinds of either
     */
    public function verify(Kinds $kinds): void
    {
        $names     = $kinds->names();
        $kept      = array_keys($this->codecs);
        $unkept    = array_diff($names, $kept);
        $unclaimed = array_diff($kept, $names);
        $defects   = [];

        if ([] !== $unkept) {
            $defects[] = sprintf(
                'no codec keeps the parameters of a job of the kind %s',
                implode(', ', $unkept),
            );
        }

        if ([] !== $unclaimed) {
            $defects[] = sprintf(
                'a codec keeps the parameters of %s, which no module adds as a kind of job',
                implode(', ', $unclaimed),
            );
        }

        if ([] !== $defects) {
            throw new LogicException(implode('; ', $defects));
        }
    }

    /**
     * @param Parameters<object> $parameters
     *
     * @return array<string, mixed>
     *
     * @throws LogicException when no codec keeps the parameters of the kind
     */
    public function encode(Parameters $parameters): array
    {
        return [
            'siteFilter' => $parameters->siteFilter?->accept(
                new StoredFilter(),
            ),
            ...$this->codec($parameters->kind())['encode']($parameters),
        ];
    }

    /**
     * @return Parameters<object>
     *
     * @throws UnexpectedValueException when the value is no form
     *                                  `encode()` gives for the kind,
     *                                  an id or a count in it breaks its rule,
     *                                  or no module of this process
     *                                  adds the kind
     */
    public function decode(string $kind, mixed $stored): Parameters
    {
        if (! is_array($stored)) {
            throw new UnexpectedValueException(
                'the parameters of a job are no object',
            );
        }

        $codec = $this->codecs[$kind] ?? null;

        if (null === $codec) {
            throw new UnexpectedValueException(
                sprintf('no module adds the kind of job %s', $kind),
            );
        }

        $decode = $codec['decode'];

        try {
            return $decode($stored, $this->siteFilter($stored));
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException(
                $exception->getMessage(),
                0,
                $exception,
            );
        }
    }

    /**
     * @return array{
     *     encode: Closure(Parameters<object>): array<string, mixed>,
     *     decode: Closure(
     *         array<array-key, mixed>,
     *         ?Filter,
     *     ): Parameters<object>,
     * }
     *
     * @throws LogicException when no codec keeps the parameters of the kind
     */
    private function codec(string $kind): array
    {
        $codec = $this->codecs[$kind] ?? null;

        if (null === $codec) {
            throw new LogicException(
                sprintf(
                    'no codec keeps the parameters of a job of the kind %s',
                    $kind,
                ),
            );
        }

        return $codec;
    }

    /**
     * the filter of the sites the parameters keep, null where they keep none
     *
     * @param array<array-key, mixed> $stored
     *
     * @throws UnexpectedValueException when the value is no form a filter
     *                                  is kept in
     */
    private function siteFilter(array $stored): ?Filter
    {
        if (null === ($stored['siteFilter'] ?? null)) {
            return null;
        }

        return StoredFilter::decode($stored['siteFilter'], $this->fields);
    }
}
