# `Baseline`

`Polunich\Mihratsiia\Core\Migration\Domain\Baselines\Baseline`

what an extension applied with a runner of its own before it came here, so that none of it runs again. read each time it is needed until the extension has a record of its own here, and never after

`interface Baseline`

## methods

### `entries()`

```php
entries(): iterable<BaselineEntry>
```

every migration the old runner applied, on each target it applied it on

returns `iterable<`[`BaselineEntry`](../registering/baseline-entry.md)`>`: an entry of a site that no longer exists is passed over
