# `StopCause`

`Polunich\Mihratsiia\Core\Job\Domain\Stoppages\StopCause`

why a job stopped before the end. a minor version may add a case, so code outside that matches on one keeps a `default` arm

`enum StopCause: string`

## cases

- `Operator = 'operator'`
- `LockHeld = 'lock held'`: another process held the lock, which every other site would meet too
- `Failure = 'failure'`: the call of a site failed (`JobSiteState::Failed`), or what its work came to stopped the job
- `NetworkGone = 'network gone'`: the network of the job is gone, and no process serves a site of it
