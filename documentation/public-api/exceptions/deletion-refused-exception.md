# `DeletionRefusedException`

`Polunich\Mihratsiia\Core\Job\Domain\Deletion\DeletionRefusedException`

a deletion of jobs refused, so none of them went, with every reason that keeps one of them: no job of an id, a job a step of which may still be under way, or what a module keeps of a job; each reason names its job by `job`

`final class DeletionRefusedException extends RuntimeException`

## constants

- `UNDER_WAY = 'platform/job under way'`: a step of the job may still write rows naming it once it is gone: a process performs it, or it recorded activity within the silence of the policy. `job`, and `seconds`, that silence

## properties

- `readonly non-empty-list<`[`Reason`](../values/reason.md)`> $reasons`
