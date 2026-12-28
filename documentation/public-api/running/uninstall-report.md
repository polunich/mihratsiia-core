# `UninstallReport`

`Polunich\Mihratsiia\Core\App\Domain\UninstallReport`

what an uninstall of the core did: dropped every table of the core, with what the ledger keeps of each extension, or dropped nothing, as the site does not allow it, or as a plugin, must-use plugin or theme whose migrations the ledger keeps is installed and does not leave

`final readonly class UninstallReport`

## methods

### `isAllowed()`

```php
isAllowed(): bool
```

whether the site allows the uninstall: one that code asks for needs `wp-config.php` to define `MIHRATSIIA_ALLOW_UNINSTALL` as `true`, exactly; one the operator commands is allowed of itself

### `refusals()`

```php
refusals(): list<Refusal>
```

why the tables were kept: each plugin, must-use plugin or theme whose migrations the ledger keeps that is installed and does not leave, whose code would find the ledger empty and apply its migrations again; none where the tables were dropped or the site does not allow it

returns `list<`[`Refusal`](../running/refusal.md)`>`

### `goneExtensionIds()`

```php
goneExtensionIds(): list<string>
```

the extension ids whose plugin, must-use plugin or theme is gone, which refuse nothing: what the ledger keeps of them goes with the tables

### `hasDroppedTables()`

```php
hasDroppedTables(): bool
```
