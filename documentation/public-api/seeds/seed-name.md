# `SeedName`

`Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedName`

the name of a seed, the file name without `.php`, unique within its extension. the seeds of a target run in name order

`final readonly class SeedName`

## constants

- `MAXIMUM_LENGTH = 251`: the 255 bytes that linux takes for the name of a file (`NAME_MAX`), less the 4 of `.php`
- `PATTERN = '[A-Za-z0-9][A-Za-z0-9_-]{0,250}'`: the rule as a bare pattern to embed: no delimiters, anchors or capturing group
- `RULE = '1 to 251 characters of a-z, A-Z, 0-9, "_" and "-", starting with a letter or digit'`: the rule in words, for a message that refuses a name

## properties

- `readonly string $value`

## methods

### `equals()`

```php
equals(SeedName $other): bool
```

parameters:

- `$other`, [`SeedName`](../seeds/seed-name.md)
