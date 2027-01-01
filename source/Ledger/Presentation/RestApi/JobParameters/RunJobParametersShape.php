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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\JobParameters;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\JobParametersShape;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\LimitsMember;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollBackJobParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollBackNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackParameters;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\NamedExtensions;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\DescribedCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\NumberIdCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Codec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ConstCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ObjectCodec;

/**
 * the parameters of a kind of job of the ledger as the REST API writes them.
 * a rollback, which a client may not start, is read by its limits,
 * and by the job it undoes where it undoes a whole one.
 * a hand-over and a forget cover the one site their parameters name,
 * so the REST API, which starts a job over the sites of a filter,
 * reads them by their extension and their limits and never starts one.
 * the kinds a client starts are read from the members as well
 * (`StartableRunJobParametersShape`)
 *
 * @template P of Parameters<object>
 *
 * @implements JobParametersShape<P>
 */
final readonly class RunJobParametersShape implements JobParametersShape
{
    /**
     * @param class-string<P> $parametersClass
     * @param array<string, Codec<mixed>> $members the members beside `kind`
     * @param Closure(P): array<string, mixed> $toMembers
     */
    public function __construct(
        private string $kind,
        private string $parametersClass,
        private array $members,
        private Closure $toMembers,
    ) {}

    /**
     * @return self<RollBackParameters>
     */
    public static function rollBack(): self
    {
        return new self(
            RollBackParameters::KIND,
            RollBackParameters::class,
            members: [LimitsMember::NAME => LimitsMember::codec()],
            toMembers: static fn(RollBackParameters $parameters): array
                => [LimitsMember::NAME => LimitsMember::write($parameters->limits)],
        );
    }

    /**
     * @return self<RollBackJobParameters>
     */
    public static function rollBackJob(): self
    {
        return new self(
            RollBackJobParameters::KIND,
            RollBackJobParameters::class,
            members: self::undoneJobCodecs(),
            toMembers: self::undoneJobMembers(...),
        );
    }

    /**
     * @return self<RollBackNetworkParameters>
     */
    public static function rollBackNetwork(): self
    {
        return new self(
            RollBackNetworkParameters::KIND,
            RollBackNetworkParameters::class,
            members: self::undoneJobCodecs(),
            toMembers: self::undoneJobMembers(...),
        );
    }

    /**
     * @return self<HandOverParameters>
     */
    public static function handOver(): self
    {
        return new self(
            HandOverParameters::KIND,
            HandOverParameters::class,
            members: [
                'extensionId' => self::extensionIdCodec(
                    'the extension whose id the job hands over',
                ),
                LimitsMember::NAME => LimitsMember::codec(),
            ],
            toMembers: self::extensionMembers(...),
        );
    }

    /**
     * @return self<ForgetParameters>
     */
    public static function forget(): self
    {
        return new self(
            ForgetParameters::KIND,
            ForgetParameters::class,
            members: [
                'extensionId' => self::extensionIdCodec(
                    'the extension whose id the job forgets',
                ),
                LimitsMember::NAME => LimitsMember::codec(),
            ],
            toMembers: self::extensionMembers(...),
        );
    }

    #[Override]
    public function kind(): string
    {
        return $this->kind;
    }

    #[Override]
    public function parametersClass(): string
    {
        return $this->parametersClass;
    }

    #[Override]
    public function codec(): ObjectCodec
    {
        return new ObjectCodec(
            ['kind' => new ConstCodec($this->kind), ...$this->members],
            ['kind'],
        );
    }

    #[Override]
    public function members(Parameters $parameters): array
    {
        return ['kind' => $this->kind, ...($this->toMembers)($parameters)];
    }

    /**
     * @return array<string, Codec<mixed>>
     */
    private static function undoneJobCodecs(): array
    {
        return [
            'undoneJobId' => new DescribedCodec(
                new NumberIdCodec(),
                'the job whose migrate runs the job undoes',
            ),
            LimitsMember::NAME => LimitsMember::codec(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function undoneJobMembers(
        RollBackJobParameters|RollBackNetworkParameters $parameters,
    ): array {
        return [
            'undoneJobId'      => (string) $parameters->undoneJobId->value,
            LimitsMember::NAME => LimitsMember::write($parameters->limits),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function extensionMembers(
        HandOverParameters|ForgetParameters $parameters,
    ): array {
        return [
            'extensionId'      => $parameters->extensionId->value,
            LimitsMember::NAME => LimitsMember::write($parameters->limits),
        ];
    }

    /**
     * @return DescribedCodec<string>
     */
    private static function extensionIdCodec(
        string $description,
    ): DescribedCodec {
        return new DescribedCodec(
            NamedExtensions::idCodec(),
            $description,
        );
    }
}
