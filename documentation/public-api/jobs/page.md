# `Page`

`Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page`

a window of a list: its items, whether it is the last of the list, and the size of the whole list where it was counted

`final readonly class Page`

## properties

- `readonly list<T> $items`
- `readonly int|null $totalCount`: the size of the whole list, null where it was not counted
- `readonly bool $isLast`
