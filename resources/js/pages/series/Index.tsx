import { Head, Link, router } from '@inertiajs/react';
import { BrowseFilterForm, Button, EmptyState, Icon, Sheet, browseHref, buttonClass, revealCurrent } from '@koma/ui';
import type { BrowseParams } from '@koma/ui';
import type { FormEvent } from 'react';
import { useState } from 'react';

import AppShell from '../../components/AppShell';
import SeriesTile from '../../components/SeriesTile';
import type { BrowseFilters, BrowseMenu, SeriesCard } from '../../types';

const LETTERS = [...'abcdefghijklmnopqrstuvwxyz'.split(''), '0'];

/**
 * Browse, as on the phone website: a row of lists (Popular, Newest, Ongoing, Recently added, A to
 * Z), a Filters sheet for type, origin and genre, and in A to Z a row of first letters. Every
 * choice is a new address, so the back button steps back through them; "More" appends the next
 * page without changing the address.
 */
export default function Index({
    filters,
    letters,
    menu,
    series,
    page,
    hasMore,
}: {
    filters: BrowseFilters;
    letters: { letter: string; count: number }[] | null;
    menu: BrowseMenu;
    series: SeriesCard[];
    page: number;
    hasMore: boolean;
}) {
    const [query, setQuery] = useState(filters.q ?? '');
    const [loading, setLoading] = useState(false);
    const [sheet, setSheet] = useState(false);

    const current: BrowseParams = { ...filters };
    const narrowing: BrowseParams = { format: filters.format, origin: filters.origin, genre: filters.genre, q: filters.q };
    const keep: BrowseParams = { sort: filters.sort, status: filters.status, q: filters.q, letter: filters.letter };
    const active = [filters.format, filters.origin, filters.genre].filter(Boolean).length;
    const heading = title(filters, menu);
    // A status no list stands for (`?status=finished`) gets a chip of its own, so it can be seen
    // and removed.
    const list = currentList(filters, menu);
    const status = filters.status && !list ? filters.status : null;

    function search(event: FormEvent) {
        event.preventDefault();
        router.get(browseHref({ ...current, letter: null, q: query.trim() }), {}, { replace: true });
    }

    function more() {
        router.reload({
            data: { page: page + 1 },
            only: ['series', 'page', 'hasMore'],
            preserveUrl: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    return (
        <AppShell>
            <Head title={heading} />

            <header className="page-head">
                <p className="k-eyebrow">Catalogue</p>
                <h1 className="page-title">{heading}</h1>
            </header>

            <div className="search-block">
                <form role="search" onSubmit={search} className="search">
                    <label htmlFor="series-search" className="sr-only">
                        Search by title
                    </label>
                    <input
                        id="series-search"
                        type="search"
                        inputMode="search"
                        enterKeyHint="search"
                        autoComplete="off"
                        className="k-input k-input--search"
                        placeholder="Search by title"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                    />
                    <Button type="submit">Search</Button>
                </form>

                <div className="browse-bar">
                    <nav ref={revealCurrent} aria-label="Lists" className="browse-row">
                        {menu.lists.map((item) => (
                            <Link
                                key={item.label}
                                href={browseHref({ ...narrowing, ...item.query })}
                                className="k-chip"
                                aria-current={item === list ? 'page' : undefined}
                            >
                                {item.label}
                            </Link>
                        ))}
                    </nav>
                    <button
                        type="button"
                        className={buttonClass('secondary', '', 'sm')}
                        onClick={() => setSheet(true)}
                        aria-haspopup="dialog"
                    >
                        <Icon name="filter" size={15} />
                        Filters
                        {active ? <span className="k-badge">{active}</span> : null}
                    </button>
                </div>

                {active || filters.q || status ? (
                    <div className="chips">
                        {applied(filters, menu, status).map((filter) => (
                            <Link
                                key={filter.key}
                                href={browseHref({ ...current, [filter.key]: null })}
                                className="k-chip"
                                aria-label={`Remove filter: ${filter.label}`}
                                onClick={filter.key === 'q' ? () => setQuery('') : undefined}
                            >
                                {filter.label}
                                <Icon name="x" size={13} />
                            </Link>
                        ))}
                        <Link
                            href={browseHref({ sort: filters.sort, status: status ? null : filters.status })}
                            className="search__clear"
                            onClick={() => setQuery('')}
                        >
                            Clear filters
                        </Link>
                    </div>
                ) : null}

                {letters ? (
                    <nav ref={revealCurrent} aria-label="First letter" className="browse-row browse-row--letters">
                        {[null, ...LETTERS].map((letter) => {
                            const label = letter === null ? 'All' : letter === '0' ? '#' : letter.toUpperCase();
                            const here = filters.letter === letter;
                            const count = letter === null ? 1 : (letters.find((row) => row.letter === letter)?.count ?? 0);
                            return count || here ? (
                                <Link
                                    key={letter ?? 'all'}
                                    href={browseHref({ ...current, sort: 'title', letter })}
                                    className="k-chip"
                                    aria-current={here ? 'page' : undefined}
                                    aria-label={letter === '0' ? 'Titles starting with a number or symbol' : undefined}
                                >
                                    {label}
                                </Link>
                            ) : (
                                // A link with no address: still read out as a letter, but unavailable.
                                <a key={letter} role="link" aria-disabled="true" className="k-chip">
                                    {label}
                                </a>
                            );
                        })}
                    </nav>
                ) : null}
            </div>

            {series.length ? (
                <ul className="poster-grid">
                    {series.map((item, index) => (
                        <li key={item.id}>
                            <SeriesTile series={item} eager={index < 4} />
                        </li>
                    ))}
                </ul>
            ) : (
                <EmptyState
                    title="Nothing matches"
                    action={
                        <Link href="/series" className={buttonClass()} onClick={() => setQuery('')}>
                            Show everything
                        </Link>
                    }
                >
                    Try a shorter title, or fewer filters.
                </EmptyState>
            )}

            {hasMore ? (
                <Button onClick={more} disabled={loading} className="k-button--block">
                    {loading ? 'Loading…' : 'More series'}
                </Button>
            ) : null}

            <Sheet open={sheet} onClose={() => setSheet(false)} title="Filters">
                {/* Remounted on each opening, so choices left unsent don't linger. */}
                <BrowseFilterForm
                    key={String(sheet)}
                    value={filters}
                    menu={menu}
                    onApply={(chosen) => {
                        setSheet(false);
                        router.get(browseHref({ ...keep, ...chosen }));
                    }}
                />
            </Sheet>
        </AppShell>
    );
}

/** The list (Popular, Newest, ...) the filters' order and status are, if any. */
function currentList(filters: BrowseFilters, menu: BrowseMenu): BrowseMenu['lists'][number] | undefined {
    return menu.lists.find(
        (item) => (item.query.sort ?? 'popular') === filters.sort && (item.query.status ?? null) === filters.status,
    );
}

/** The screen's heading: the narrowest thing the fan chose. */
function title(filters: BrowseFilters, menu: BrowseMenu): string {
    if (filters.genre) return filters.genre;
    const origin = menu.origins.find((option) => option.value === filters.origin);
    if (origin) return origin.label;
    const format = menu.formats.find((option) => option.value === filters.format);
    if (format) return format.label;
    const list = currentList(filters, menu);
    if (list && list.label !== 'Popular') return list.label;

    return 'Browse series';
}

/** The filters in use, each with a link that removes it. */
function applied(filters: BrowseFilters, menu: BrowseMenu, status: string | null): { key: string; label: string }[] {
    const label = (options: { value: string; label: string }[], value: string) =>
        options.find((option) => option.value === value)?.label ?? value;

    return [
        status ? { key: 'status', label: label(menu.statuses, status) } : null,
        filters.format ? { key: 'format', label: label(menu.formats, filters.format) } : null,
        filters.origin ? { key: 'origin', label: label(menu.origins, filters.origin) } : null,
        filters.genre ? { key: 'genre', label: filters.genre } : null,
        filters.q ? { key: 'q', label: `“${filters.q}”` } : null,
    ].filter((filter): filter is { key: string; label: string } => filter !== null);
}
