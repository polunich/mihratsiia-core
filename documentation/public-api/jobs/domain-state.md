# `Domain\State`

`Polunich\Mihratsiia\Core\Job\Domain\State`

where a job stands; a row records it running, completed or stopped, and abandoned is never recorded but read as the job is read. a minor version may add a case, so code outside that matches on one keeps a `default` arm

`enum State: string`

## cases

- `Running = 'running'`
- `Completed = 'completed'`: every site of the job was served
- `Stopped = 'stopped'`: it stopped before the end, for the cause it keeps (`Stoppage`)
- `Abandoned = 'abandoned'`: left running, but no process holds its lock and no step of it recorded anything for a while: whoever performed it is gone or fell silent. a process that performs it again takes it up where it was left
