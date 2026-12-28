# `Registry`

`Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry`

the extensions and adapters registered in this process. a process carries the code of one site (its theme, its plugins, the network plugins, the must-use plugins), so the registry holds what that code registers and no other. the code is asked at the first read, so every registration made until then counts, and a read fails where asking the code fails (`Discovery::discover()`)

`final class Registry`

## methods

### `register()`

```php
register(Extension $extension): void
```

registers an extension of migrations, a plugin or a theme with its directories, under its id

parameters:

- `$extension`, [`Extension`](../registering/extension.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension of the id is registered already

### `registerAdapter()`

```php
registerAdapter(Extensions\Adapter $adapter): void
```

an adapter for the files of every extension

parameters:

- `$adapter`, [`Extensions\Adapter`](../registering/extensions-adapter.md)
