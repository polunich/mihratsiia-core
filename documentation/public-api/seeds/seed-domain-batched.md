# `Seed\Domain\Batched`

`Polunich\Mihratsiia\Core\Seed\Domain\Batched`

a seed too long for one request, run step by step instead of through `run()`. a seed file returns an instance of this or of `Seed`, never of both.

`interface Batched`

the runner calls `step()` with null first, then with the cursor the previous step returned, until a step returns null. the cursor is stored after every step, byte for byte as returned, so a run that hits its time limit or dies resumes from the last stored cursor. a step must be safe to repeat: its writes and the stored cursor never share a transaction.

a cursor is a place in the data, such as the number of rows added. one longer than `Migration\Domain\Batched::MAXIMUM_CURSOR_BYTES` fails the seed

## methods

### `step()`

```php
step(Seed\Domain\Context $context, string|null $cursor): string|null
```

takes one step of filling the target the context tells of

parameters:

- `$context`, [`Seed\Domain\Context`](../seeds/seed-domain-context.md)
- `$cursor`, `string|null`: null on the first step

returns `string|null`: where the next step starts, null once the work is done
