# `Owner`

`Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner`

the plugin, must-use plugin or theme an extension belongs to, by the location wordpress itself keeps it under: a plugin's basename, as `plugin_basename()` gives it from the directory of plugins or of must-use plugins; the path of a must-use plugin's file below the directory of must-use plugins; a theme's directory name. never an absolute path, which moving a site changes

`final readonly class Owner`

## properties

- `readonly `[`OwnerKind`](../values/owner-kind.md)` $kind`
- `readonly string $location`

## methods

### `equals()`

```php
equals(Owner $other): bool
```

parameters:

- `$other`, [`Owner`](../values/owner.md)
