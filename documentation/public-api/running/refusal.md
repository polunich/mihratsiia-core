# `Refusal`

`Polunich\Mihratsiia\Core\Migration\Domain\Refusal`

something a run would not touch, and why, for the operator to act on: the subject as the code names it, an extension by its id, a migration by its label, a target by its label; the why in no language, worded where it is shown (`Reason`). a refusal that keeps migrations from being applied names the kinds of target it keeps them from

`final readonly class Refusal`

## properties

- `readonly string $subject`: the extension id, the label of a migration or of a target, empty where the refusal is of the run as a whole
- `readonly `[`Reason`](../values/reason.md)` $reason`
- `readonly list<`[`TargetKind`](../values/target-kind.md)`> $targetKinds`: the kinds of target the refusal holds migrations back on, among the targets of the status or the run that tells it; empty where it holds none back
