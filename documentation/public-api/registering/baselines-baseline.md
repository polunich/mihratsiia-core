# `Baselines\Baseline`

`Polunich\Mihratsiia\Core\Migration\Domain\Baselines\Baseline`

what an extension applied with a runner of its own before it came here, so that none of it runs again. read each time it is needed until the extension has a record of its own here, and never after

`interface Baseline`

## methods

### `entries()`

```php
entries(): iterable<BaselineEntry>
```

every migration the old runner applied, on each target it applied it on. it is asked for all of them each time: by every status, check and migrate run of a site, until the first migrate run of the network records them. so reading and holding all of them has to fit into one request; where the runner kept a table, a `HistoryTable` in place of this code is read for one site at a time

returns `iterable<`[`BaselineEntry`](../registering/baseline-entry.md)`>`: an entry of a site that no longer exists is passed over
