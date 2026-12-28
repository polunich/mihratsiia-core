# `UnreachedException`

`Polunich\Mihratsiia\Core\Site\Domain\UnreachedException`

no process of a site served a call: none could be reached, the one reached serves another network, or it answered with nothing the core reads. a process that was reached and failed is told by what it threw (`Processes`)

`final class UnreachedException extends RuntimeException implements `[`Explained`](../exceptions/explained.md)

## constants

- `UNREACHABLE = 'platform/site unreachable'`: the request to the site failed: `address`, `detail`, as the transport told it
- `PROCESSES_DISABLED = 'platform/processes disabled'`: this process may start no other: `address`
- `PROCESS_NOT_STARTED = 'platform/process not started'`: this process could not start one of the site: `address`
- `PROGRAM_UNKNOWN = 'platform/program unknown'`: the program to start a process of the site with is unknown: `address`
- `NO_ANSWER = 'platform/process ended without an answer'`: the process of the site ended without an answer: `address`, `exitCode`
- `SITE_NOT_FOUND = 'platform/site not found'`: the network has no site of the id: `site`
- `OTHER_NETWORK = 'platform/site of another network'`: the site belongs to another network than the one the call is made for: `site`, its id
- `OTHER_SITE = 'platform/process of another site'`: the address of the site led to a process of another site, as its `home` option or a filter of its address does: `site`, the id of the site the call is for, `reachedSite`, the id of the site whose process the address reached
- `ANSWERED = 'platform/site answered without a result'`: the site answered with a status and no result: `address`, `status`, `detail`, what it said, empty for nothing
- `REDIRECTED = 'platform/site redirected'`: the site answered with the address of another place, which is not followed: `address`, `status`, `location`
- `MALFORMED = 'platform/site answered malformed'`: the site answered with nothing the core reads: `address`, `detail`, what was wrong with it

## properties

- `readonly `[`Reason`](../values/reason.md)` $reason`
