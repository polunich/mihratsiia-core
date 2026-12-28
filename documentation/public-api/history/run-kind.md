# `RunKind`

`Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind`

what a run does to the ledger; a read of it is no run

`enum RunKind: string`

## cases

- `Migrate = 'migrate'`
- `Repair = 'repair'`
- `RollBack = 'rollback'`
- `HandOver = 'hand-over'`: records or hands over the owner of one extension id, running no migration
- `Forget = 'forget'`: drops the rows and the owner the ledger keeps of one extension id, running no migration
