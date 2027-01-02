# `Seed`

`Polunich\Mihratsiia\Core\Seed\Domain\Seed`

fills the tables of a target with data for development, a demonstration or a test. a seed file returns an instance: `return new class () implements Seed { ... };`

`interface Seed`

data that every site needs is no seed: a repeatable migration writes it, since no migrate run takes a seed, that of a new site included.

a seed runs whole each time it is asked for, whatever ran before, and one that died midway runs again, so `run()` must be safe to repeat: it looks for a row before it adds it, or empties what it fills.

a seed fails by throwing, or by a query it sends through `$wpdb` that fails: from that query on, no query that may change data runs, and the seed fails once the call returns. a query that may fail runs under `$wpdb->suppress_errors()`

HTML is stored as the seed gives it, whoever started the job: wordpress filters none of it by what a user may store

## methods

### `run()`

```php
run(Seed\Domain\Context $context): void
```

fills the tables of the target the context tells of

parameters:

- `$context`, [`Seed\Domain\Context`](../seeds/seed-domain-context.md)
