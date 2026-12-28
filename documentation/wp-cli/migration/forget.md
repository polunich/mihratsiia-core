# `wp mihratsiia migration forget`

forgets the rows and the owner the ledger keeps of an extension id

drops the rows of each migration of the id on the network and on every site of it, each with its outcome in the history. once no other network keeps a row of the id, those of the installation and the owner kept go too: the id is then free for any code. its migrations run again wherever code registers it, as for an id never seen. the tables and the data the migrations wrote stay as they are. run it once the plugin or theme is gone for good, or its id is to go to another product: it is refused while code active on this site registers the id, and while the owner kept is installed

```sh
wp mihratsiia migration forget <extension> [--wait=<seconds>] [--yes]
```

## options

- `<extension>`: the extension id to forget
- `[--wait=<seconds>]`: how long to wait for another process to let go of the lock
  - default: `0`
- `[--yes]`: answer yes to the confirmation

## exit status

- `0`: the rows and the owner of the id were forgotten, there was nothing to forget, or the confirmation was declined
- `1`: code on this site registers the id, the owner kept is installed, the lock is held elsewhere, the site was not reached or failed, the job was stopped, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia migration forget gallery
wp mihratsiia migration forget gallery --yes
```
