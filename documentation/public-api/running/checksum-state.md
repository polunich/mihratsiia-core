# `ChecksumState`

`Polunich\Mihratsiia\Core\Ledger\Domain\Status\ChecksumState`

whether an applied migration still matches its file; no value while no row froze the checksum, and none for an outdated repeatable migration, which `State::Outdated` tells

`enum ChecksumState: string`

this enum is exhaustive, as [compatibility](../../compatibility.md) tells.

## cases

- `Matching = 'matching'`
- `Mismatched = 'mismatched'`
