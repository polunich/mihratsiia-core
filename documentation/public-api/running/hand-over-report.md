# `HandOverReport`

`Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverReport`

what a hand-over did with the owner the ledger keeps for an extension id: recorded the code that registers it where none was kept, handed the id over from an owner that is gone, found the id already that code's, or refused, which changes nothing

`final readonly class HandOverReport implements `[`Report`](../running/report.md)

## properties

- `readonly `[`ExtensionId`](../values/extension-id.md)` $extensionId`
- `readonly `[`Owner`](../values/owner.md)`|null $previousOwner`: the owner kept before, null where none was or the hand-over was refused
- `readonly `[`Owner`](../values/owner.md)`|null $owner`: the owner kept after, null where the hand-over was refused

## methods

### `hasChangedOwner()`

```php
hasChangedOwner(): bool
```

whether it recorded or handed over an owner: false where the id already belonged to the code that registers it, or it was refused

### `changedCount()`

```php
changedCount(): int
```

the owners it recorded or handed over, one or none

### `failedCount()`

```php
failedCount(): int
```

none: a hand-over runs no migration

### `refusals()`

```php
refusals(): list<Refusal>
```

returns `list<`[`Refusal`](../running/refusal.md)`>`

### `isComplete()`

```php
isComplete(): bool
```

a hand-over is one write, never cut short

### `hasProgressed()`

```php
hasProgressed(): bool
```

### `conclusion()`

```php
conclusion(): Conclusion
```

an error where a migration failed, a warning where an extension or a migration was refused, a success otherwise

returns [`Conclusion`](../jobs/conclusion.md)
