# `Migration\Domain\Batched`

`Polunich\Mihratsiia\Core\Migration\Domain\Batched`

a data change too long for one request, applied step by step instead of through `up()`. a migration file returns an instance of this or of `Migration`, never of both

`interface Batched`

the runner calls `step()` with null first, then with the cursor the previous step returned, until a step returns null. the cursor is stored after every step, byte for byte as returned, so a migrate run that hits its time limit or dies resumes from the last stored cursor. a step must be safe to repeat: its writes and the stored cursor never share a transaction

a cursor is a place in the data, such as the id of the last row done. a migration with more to carry from step to step keeps that in a table of its extension and returns a reference to it, such as the id of its row. a cursor longer than `MAXIMUM_CURSOR_BYTES` fails the migration, and the next migrate run resumes from the cursor before it

## constants

- `MAXIMUM_CURSOR_BYTES = 784884`: the bytes of the longest cursor kept, the same on every site: up to it, a cursor takes the memory of PHP alike on every operating system

## methods

### `step()`

```php
step(Migration\Domain\Context $context, string|null $cursor): string|null
```

applies one step of the change to the target the context tells of

parameters:

- `$context`, [`Migration\Domain\Context`](../writing/migration-domain-context.md)
- `$cursor`, `string|null`: null on the first step

returns `string|null`: where the next step starts, null once the work is done
