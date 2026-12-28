# `Limits`

`Polunich\Mihratsiia\Core\Shared\Domain\Limits`

how long work may wait for the lock and how long it may go on: work past its time limit starts nothing further, and what each kind of work stops is its own to tell

`final readonly class Limits`

## properties

- `readonly int $lockWaitSeconds`: how long to wait for another process to let go of the lock, 0 for not at all
- `readonly float|null $timeLimitSeconds`: how long the work may go on before it starts nothing further, null for no limit

## methods

### `__construct()`

```php
new Limits(int $lockWaitSeconds = 0, float|null $timeLimitSeconds = null)
```

parameters:

- `$lockWaitSeconds`, `int`: how long to wait for another process to let go of the lock, 0 for not at all
- `$timeLimitSeconds`, `float|null`: how long the work may go on before it starts nothing further, null for no limit

throws:

- `InvalidArgumentException`: when the wait is negative, or the time limit is not positive and finite
