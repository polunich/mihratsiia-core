# `Direction`

`Polunich\Mihratsiia\Core\Migration\Domain\Direction`

which way a migration runs on a target

`enum Direction: string`

## cases

- `Up = 'up'`: the change is applied, by `up()` or by the steps of `Batched`
- `Down = 'down'`: the change is undone, by `down()` or by the steps of `BatchedReversible`
