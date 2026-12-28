# `Reversible`

`Polunich\Mihratsiia\Core\Migration\Domain\Reversible`

a migration that can be undone. a rollback refuses to start unless every migration of the migrate run it undoes is reversible, so no migrate run is left half undone for want of a `down()`

`interface Reversible`

`down()` must be safe to run again: mysql commits implicitly around DDL, so a rollback that dies after `down()` and before the row of the ledger is removed leaves the row rolling back, and the next rollback of the migrate run runs `down()` again: a table is dropped where it exists

## methods

### `down()`

```php
down(Context $context): void
```

undoes on the target the context tells of what `up()` applied there

parameters:

- `$context`, [`Context`](../writing/context.md)
