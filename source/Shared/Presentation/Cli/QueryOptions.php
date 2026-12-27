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

namespace Polunich\Mihratsiia\Core\Shared\Presentation\Cli;

use InvalidArgumentException;
use JsonException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Order;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\Json;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryParser;

/**
 * the filter and the order of a list as a command reads them, in the forms
 * the list of the REST API takes (`QueryParser`): the filter, JSON,
 * and `--sort`, the fields to sort on, comma-separated.
 * a value that breaks its rule ends the command with what is wrong
 */
final readonly class QueryOptions
{
    private QueryParser $parser;

    /**
     * @param string $recordsName what the list holds, in the plural
     * @param string $filterName the option the filter is given in
     */
    public function __construct(
        Fields $fields,
        string $recordsName,
        private Console $console,
        private string $filterName = '--filter',
    ) {
        $this->parser = new QueryParser(
            $fields,
            $recordsName,
            $filterName,
            '--sort',
        );
    }

    /**
     * the records the filter keeps, null for every record
     * where it is not given
     */
    public function filter(?string $json): ?Filter
    {
        if (null === $json) {
            return null;
        }

        try {
            return $this->parser->filter(Json::decode($json));
        } catch (JsonException $exception) {
            $this->console->fail(
                sprintf(
                    '%s is no JSON: %s',
                    $this->filterName,
                    $exception->getMessage(),
                ),
            );
        } catch (InvalidArgumentException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }

    /**
     * the order `--sort` names, that of the list where it is not given
     *
     * @return list<Order>
     */
    public function orders(?string $sort): array
    {
        if (null === $sort) {
            return [];
        }

        try {
            return $this->parser->orders(explode(',', $sort));
        } catch (InvalidArgumentException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }
}
