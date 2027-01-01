# `ProductionNotConfirmedException`

`Polunich\Mihratsiia\Core\Seed\Domain\Job\ProductionNotConfirmedException`

seeds asked for on an installation of the environment `production`, as wordpress calls every one that names no other (`wp_get_environment_type()`), without the word that this is meant: they write data for development beside what the site lives on

`final class ProductionNotConfirmedException extends RuntimeException implements `[`Explained`](../exceptions/explained.md)

## constants

- `NOT_CONFIRMED = 'seed/seeds on production not confirmed'`: no parameters

## properties

- `readonly `[`Reason`](../values/reason.md)` $reason`
