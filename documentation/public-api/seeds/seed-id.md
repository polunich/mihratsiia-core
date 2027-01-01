# `SeedId`

`Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedId`

a seed among those of every extension: its extension with its name

`final readonly class SeedId`

## properties

- `readonly `[`ExtensionId`](../values/extension-id.md)` $extensionId`
- `readonly `[`SeedName`](../seeds/seed-name.md)` $seedName`

## methods

### `label()`

```php
label(): string
```

`<extension id>/<seed name>`, as an operator reads it
