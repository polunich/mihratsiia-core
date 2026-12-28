# `Result`

`Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result`

what one migration on one target came to in a run. a minor version may add a case, so code outside that matches on one keeps a `default` arm

`enum Result: string`

## cases

- `Applied = 'applied'`
- `Skipped = 'skipped'`
- `Paused = 'paused'`
- `Failed = 'failed'`
- `RolledBack = 'rolled back'`
- `Realigned = 'realigned'`: a repair made the stored checksum match the edited file, on every target that applied it
- `Deleted = 'deleted'`: a repair marked a migration whose file is gone as deleted
- `Forgotten = 'forgotten'`: the rows of a migration were dropped: by a forget on every target, as of an extension id no code keeps, or by a repair on a site or a network that no longer exists
