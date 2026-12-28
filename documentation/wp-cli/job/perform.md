# `wp mihratsiia job perform`

performs a job to its end, from where it was left

a job is left running where its client, its page or its process went away, or where code started it for another process to perform. this process serves the sites left to it, a site whose work was cut short first, and prints where each stands as its call ends; what the work did on a site is kept with the job. a job another process performs is refused, and one that already ended is told as it ended

```sh
wp mihratsiia job perform <job>
```

## options

- `<job>`: the id of the job

## exit status

- `0`: the job came to success
- `1`: a site came to an error or was not reached, the job was stopped, another process performs the job or a step of it, no job of the id is kept, the id is no positive integer, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia job perform 12
```
