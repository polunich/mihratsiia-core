# `mihratsiia_core_copies`

filter

filters the copies of the core on the site: the bootstrap of each adds its own, and the newest copy no tool prefixed selects the one that runs at `after_setup_theme`. code outside the core adds none, and takes one off only before the selection: the core runs from a copy the filter holds

## parameters

- `$copies`, `list<array{version: string, namespace: string, directory: string, requiredPhpVersion: string, requiredWordPressVersion: string, select: callable(array<mixed>): void, init: callable(): void}>`: each copy's version, the namespace of its classes, its directory, the lowest PHP and wordpress it runs on, the rules that choose the copy that runs from all, and its boot; a copy of a later version may add keys
