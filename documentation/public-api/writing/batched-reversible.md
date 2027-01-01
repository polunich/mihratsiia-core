# `BatchedReversible`

`Polunich\Mihratsiia\Core\Migration\Domain\BatchedReversible`

a migration undone step by step, where undoing it takes too long for one request. a `Migration` and a `Batched` one may each implement it, in place of `Reversible`, never beside it.

`interface BatchedReversible`

a rollback calls `stepDown()` with null first, then with the cursor the previous step returned, until a step returns null. the cursor is stored after every step, as that of `Batched::step()` is and up to the same length (`Batched::MAXIMUM_CURSOR_BYTES`), so a rollback that hits its time limit or dies goes on from the last stored cursor once the migrate run is rolled back again. a step must be safe to repeat: its writes and the stored cursor never share a transaction.

a step that throws, or a cursor too long, fails the migration, and the next rollback of the migrate run goes on from the last stored cursor. a migrate run that comes first applies the migration again from its start, on top of what the steps left: a cursor of `stepDown()` tells nothing of where `step()` would go on

## methods

### `stepDown()`

```php
stepDown(Migration\Domain\Context $context, string|null $cursor): string|null
```

undoes one step of the change on the target the context tells of

parameters:

- `$context`, [`Migration\Domain\Context`](../writing/migration-domain-context.md)
- `$cursor`, `string|null`: null on the first step

returns `string|null`: where the next step starts, null once the change is undone
