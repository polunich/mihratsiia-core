# `wp mihratsiia job`

reads, performs, stops and deletes the jobs of the core

a job is the work an operator or the code of a plugin or a theme asked of the sites, of a kind a module of the core does. the history keeps every job until it is deleted, with the sites it reached and what each module keeps of it, as the REST API shows them

a command that starts a job performs it to its end in its own process, and `perform` does so with a job left running. no command takes one step of a job or starts one without performing it: no time limit cuts a process of WP-CLI short, as it does a web request, for which the REST API and the code API take a job a step at a time

## commands

- [`wp mihratsiia job list`](job/list.md): lists the jobs the history keeps
- [`wp mihratsiia job get`](job/get.md): shows one job
- [`wp mihratsiia job perform`](job/perform.md): performs a job to its end, from where it was left
- [`wp mihratsiia job stop`](job/stop.md): stops a running job
- [`wp mihratsiia job delete`](job/delete.md): deletes jobs, all of them or none, with what each module keeps of them
- [`wp mihratsiia job site`](job/site.md): reads the sites a job reached
- [`wp mihratsiia job site list`](job/site/list.md): lists the sites a job reached and what it came to on each
