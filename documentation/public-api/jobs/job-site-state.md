# `JobSiteState`

`Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteState`

where a site stands in a job. a minor version may add a case, so code outside that matches on one keeps a `default` arm

`enum JobSiteState: string`

## cases

- `Running = 'running'`: claimed and served, or told to be served again
- `Completed = 'completed'`
- `Incomplete = 'incomplete'`: its work was not done as its last call ended, and the job does not call it again, or that call never ended
- `Unreached = 'unreached'`: no process of the site served the call
- `Failed = 'failed'`: its call failed, otherwise than by a held lock or by no process serving it, which stopped the job
