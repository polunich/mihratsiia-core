# `mihratsiia_migration_checks_site_automatically`

filter

filters whether the core checks the site on its own, once its tables are made: as an administrator of the site opens a page of the admin, where the code registers something else than the last check kept, and once an hour by the event `mihratsiia_migration_check_site` of WP-Cron. a check applies nothing

## parameters

- `$checksSite`, `bool`: false leaves the site to the checks an operator starts
