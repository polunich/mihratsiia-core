# `Reversible`

`Polunich\Mihratsiia\Core\Migration\Domain\Reversible`

a migration that can be undone in one call; one whose undoing takes too long for that is `BatchedReversible`. a rollback refuses to start unless every migration of the migrate run it undoes is one or the other, so no migrate run is left half undone for want of a `down()`

`interface Reversible`

`down()` must be safe to run again: mysql commits implicitly around DDL, so a rollback that dies after `down()` and before the row of the ledger tells of it leaves the row rolling back, and the next rollback of the migrate run runs `down()` again: a table is dropped where it exists. so does the next rollback after a `down()` that threw, unless a migrate run applied the migration again before it

## methods

### `down()`

```php
down(Migration\Domain\Context $context): void
```

undoes on the target the context tells of what `up()` applied there

parameters:

- `$context`, [`Migration\Domain\Context`](../writing/migration-domain-context.md)
