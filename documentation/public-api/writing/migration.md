# `Migration`

`Polunich\Mihratsiia\Core\Migration\Domain\Migration`

a change applied to a target, as often as its category says (`Files\MigrationCategory`). a migration file returns an instance: `return new class () implements Migration { ... };`

`interface Migration`

`up()` must be safe to run again: mysql commits implicitly around DDL, so neither `up()` nor `down()` is ever one unit with the row of the ledger that records it. a migrate run that dies midway leaves part of the change behind, as do a `down()` that throws and a rollback that dies, and the next migrate run applies the migration again on top of what is left: a table is created where it does not exist, a column added where it is missing. a migration without DDL may open its own transaction on the connection it writes through

a migration fails by throwing, or by a query it sends through `$wpdb` that fails: `$wpdb` tells a failure by its answer alone, which a migration may leave unread. from that query on, no query that may change data runs, and the migration fails once the call returns; a transaction the call left open is rolled back. a query that may fail runs under `$wpdb->suppress_errors()`, as `dbDelta()` runs those it expects to fail. this holds for every call into a migration, `up()`, `step()`, `down()` and `isApplicable()`, and for the queries that the listeners of what the call does send while it runs

HTML is stored as the migration gives it, whoever started the run: wordpress filters none of it by what a user may store. a migration that stores what users wrote filters that itself, as by `wp_kses_post()`

## methods

### `up()`

```php
up(Migration\Domain\Context $context): void
```

applies the change to the target the context tells of

parameters:

- `$context`, [`Migration\Domain\Context`](../writing/migration-domain-context.md)
