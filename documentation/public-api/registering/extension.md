# `Extension`

`Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension`

a plugin or theme that brings migrations: a directory per target kind, and where it is active. the id names its migrations among those of every extension (`MigrationId`), so it never changes once one of them was applied

`final readonly class Extension`

`after` orders extensions that both take part in a migrate run; it does not require the other extension, whose absence leaves this one free to run, as wordpress's own `Requires Plugins` is the place to require a plugin. an extension that moves here from a runner of its own brings an adapter for its files and a baseline of what that runner applied (`withAdapter()`, `withBaseline()`)

## methods

### `mustUsePlugin()`

```php
Extension::mustUsePlugin(string $id, string $pluginFile, string|null $installation = null, string|null $network = null, string|null $site = null, list<string> $after = []): Extension
```

a must-use plugin, active on every site

parameters:

- `$id`, `string`: the id the extension registers under, by the rule of `ExtensionId`
- `$pluginFile`, `string`: the file of the must-use plugin that calls this factory, `__FILE__`, at any depth below the directory of must-use plugins
- `$installation`, `string|null`: the directory of the migrations that apply once for the installation; null for none
- `$network`, `string|null`: the directory of the migrations that apply once for each network; null for none
- `$site`, `string|null`: the directory of the migrations that apply on each site the extension is active on; null for none
- `$after`, `list<string>`: the ids of the extensions this one runs after

returns [`Extension`](../registering/extension.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an id breaks its rule, no directory is named or one is empty, or the extension runs after itself

### `plugin()`

```php
Extension::plugin(string $id, string $pluginFile, string|null $installation = null, string|null $network = null, string|null $site = null, list<string> $after = []): Extension
```

a plugin, active on the sites it is activated on, on every site where it is activated for the network, and on every site where it runs from the directory of must-use plugins

parameters:

- `$id`, `string`: the id the extension registers under, by the rule of `ExtensionId`
- `$pluginFile`, `string`: the plugin's main file, as `register_activation_hook()` takes it, in the directory of plugins or of must-use plugins
- `$installation`, `string|null`: the directory of the migrations that apply once for the installation; null for none
- `$network`, `string|null`: the directory of the migrations that apply once for each network; null for none
- `$site`, `string|null`: the directory of the migrations that apply on each site the extension is active on; null for none
- `$after`, `list<string>`: the ids of the extensions this one runs after

returns [`Extension`](../registering/extension.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an id breaks its rule, no directory is named or one is empty, or the extension runs after itself

### `theme()`

```php
Extension::theme(string $id, string $directory, string|null $installation = null, string|null $network = null, string|null $site = null, list<string> $after = []): Extension
```

a theme, active on the sites it is the theme of, or the parent of their theme

parameters:

- `$id`, `string`: the id the extension registers under, by the rule of `ExtensionId`
- `$directory`, `string`: the theme's directory name, as `get_template()` gives it
- `$installation`, `string|null`: the directory of the migrations that apply once for the installation; null for none
- `$network`, `string|null`: the directory of the migrations that apply once for each network; null for none
- `$site`, `string|null`: the directory of the migrations that apply on each site the extension is active on; null for none
- `$after`, `list<string>`: the ids of the extensions this one runs after

returns [`Extension`](../registering/extension.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an id breaks its rule, no directory is named or one is empty, or the extension runs after itself

### `withAdapter()`

```php
withAdapter(Extensions\Adapter $adapter): Extension
```

an adapter for the files of this extension alone

parameters:

- `$adapter`, [`Extensions\Adapter`](../registering/extensions-adapter.md)

returns [`Extension`](../registering/extension.md)

### `withBaseline()`

```php
withBaseline(Baseline $baseline): Extension
```

what the extension applied with a runner of its own before it came here, which is taken as applied and not run again

parameters:

- `$baseline`, [`Baseline`](../registering/baseline.md)

returns [`Extension`](../registering/extension.md)
