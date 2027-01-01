# `mihratsiia_migration_migrates_site_automatically`

filter

filters whether the site applies the migrations of an extension with no operator asking for it. it runs for each extension whose code switched that on (`Extension::withAutomaticMigration()`) and for no other, so it can only switch it off, for one extension or for every one

## parameters

- `$migratesAutomatically`, `bool`: false leaves the migrations of the extension to an operator
- `$extensionId`, `string`: the id of the extension
