# `ExtensionId`

`Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId`

the id an extension registers under

`final readonly class ExtensionId`

## constants

- `MAXIMUM_LENGTH = 200`: the longest slug of wordpress, the width of `post_name` in its posts, where the plugin directory keeps the slug of a plugin: every plugin published there may register under its slug
- `PATTERN = '[a-z0-9][a-z0-9_-]{0,199}'`: the rule as a bare pattern to embed: no delimiters, anchors or capturing group
- `RULE = '1 to 200 characters of a-z, 0-9, "_" and "-", starting with a letter or digit'`: the rule in words, for a message that refuses an id

## properties

- `readonly string $value`

## methods

### `equals()`

```php
equals(ExtensionId $other): bool
```

parameters:

- `$other`, [`ExtensionId`](../values/extension-id.md)
