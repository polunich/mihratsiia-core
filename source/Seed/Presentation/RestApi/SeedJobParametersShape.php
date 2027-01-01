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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\RestApi;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\JobParametersShape;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\LimitsMember;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\NamedExtensions;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedName;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\SeedParameters;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\DescribedCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ConstCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;

/**
 * @internal the parameters of a run of seeds, as a client reads them
 *           among those of a job. no client starts such a job or takes a step
 *           on it, for the reasons `Declaration` gives
 *
 * @implements JobParametersShape<SeedParameters>
 */
final readonly class SeedJobParametersShape implements JobParametersShape
{
    private const string SEED_NAME = 'seedName';

    #[Override]
    public function kind(): string
    {
        return SeedParameters::KIND;
    }

    #[Override]
    public function parametersClass(): string
    {
        return SeedParameters::class;
    }

    #[Override]
    public function codec(): ObjectCodec
    {
        return new ObjectCodec(
            [
                'kind'                => new ConstCodec(SeedParameters::KIND),
                NamedExtensions::NAME => new DescribedCodec(
                    new NullableCodec(NamedExtensions::codec()),
                    'the extensions whose seeds the job runs, every extension'
                        . ' a process of each site loads where it is null',
                ),
                self::SEED_NAME => new DescribedCodec(
                    new NullableCodec(new StringCodec(
                        1,
                        SeedName::MAXIMUM_LENGTH,
                        pattern: '^' . SeedName::PATTERN . '$',
                    )),
                    'the one seed the job runs, of the one extension named;'
                        . ' null for every seed',
                ),
                LimitsMember::NAME => LimitsMember::codec(),
            ],
            ['kind'],
        );
    }

    #[Override]
    public function members(Parameters $parameters): array
    {
        $selection = $parameters->selection;

        return [
            'kind'                => SeedParameters::KIND,
            NamedExtensions::NAME => NamedExtensions::values(
                $selection->extensions,
            ),
            self::SEED_NAME    => $selection->seedName?->value,
            LimitsMember::NAME => LimitsMember::write($parameters->limits),
        ];
    }
}
