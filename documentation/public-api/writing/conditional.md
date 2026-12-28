# `Conditional`

`Polunich\Mihratsiia\Core\Migration\Domain\Conditional`

a migration that applies to a target only while a condition holds: one that does not is skipped, and the next migrate run asks again

`interface Conditional`

## methods

### `isApplicable()`

```php
isApplicable(Context $context): bool
```

whether the migration applies to the target the context tells of, as the target stands now

parameters:

- `$context`, [`Context`](../writing/context.md)
