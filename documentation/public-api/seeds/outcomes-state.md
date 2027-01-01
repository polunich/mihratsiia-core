# `Outcomes\State`

`Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\State`

where one seed stands on one target in a job. it is how far the job went, not whether the target holds what the seed writes: another job runs the seed again. a minor version may add a case, so code outside that matches on one keeps a `default` arm

`enum State: string`

## cases

- `Running = 'running'`: running; found so under the lock, its call died, and the next call of the job goes on with the seed
- `Paused = 'paused'`: a `Batched` seed stopped by the time limit; the next call of the job goes on at its cursor
- `Completed = 'completed'`
- `Failed = 'failed'`: the seed threw, or a query it sent failed; the job does not try it again
