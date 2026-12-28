# `LockHeldException`

`Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException`

another process holds the lock: a conflict, not a failure; the same call succeeds once that process lets go

`final class LockHeldException extends RuntimeException implements `[`Explained`](../exceptions/explained.md)

## constants

- `HELD = 'platform/lock held'`: another process holds the lock: `waitSeconds`, how long this one waited, 0 for not at all
- `HELD_BY_ANOTHER_NETWORK = 'platform/lock held by another network'`: a process of another network of the installation holds the lock of what the networks share: `waitSeconds`, how long this one waited, 0 for not at all

## properties

- `readonly `[`Reason`](../values/reason.md)` $reason`
