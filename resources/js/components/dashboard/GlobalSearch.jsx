import { useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import Icon from './Icon';

const GROUP_LABELS = [
    ['leads', 'Leads'],
    ['contacts', 'Contacts'],
    ['companies', 'Companies'],
    ['deals', 'Deals'],
];

const MIN_QUERY_LENGTH = 2;
const DEBOUNCE_MS = 300;

export default function GlobalSearch() {
    const wrapRef = useRef(null);
    const inputRef = useRef(null);
    const [query, setQuery] = useState('');
    const [groups, setGroups] = useState(null);
    const [loading, setLoading] = useState(false);
    const [hasError, setHasError] = useState(false);
    const [open, setOpen] = useState(false);
    const [activeIndex, setActiveIndex] = useState(-1);

    const flatItems = useMemo(() => {
        if (!groups) {
            return [];
        }

        return GROUP_LABELS.flatMap(([key]) => (groups[key] ?? []).map((item) => ({ ...item, group: key })));
    }, [groups]);

    useEffect(() => {
        const trimmed = query.trim();

        if (trimmed.length < MIN_QUERY_LENGTH) {
            setGroups(null);
            setLoading(false);
            setHasError(false);
            setActiveIndex(-1);
            return undefined;
        }

        setLoading(true);
        setHasError(false);

        const controller = new AbortController();
        const timer = setTimeout(async () => {
            try {
                const response = await fetch(`/search?q=${encodeURIComponent(trimmed)}`, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });

                if (!response.ok) {
                    throw new Error('Search request failed.');
                }

                const data = await response.json();
                setGroups(data.groups ?? {});
                setActiveIndex(-1);
            } catch (error) {
                if (error.name !== 'AbortError') {
                    setGroups(null);
                    setHasError(true);
                }
            } finally {
                if (!controller.signal.aborted) {
                    setLoading(false);
                }
            }
        }, DEBOUNCE_MS);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query]);

    useEffect(() => {
        function onDocumentMouseDown(event) {
            if (wrapRef.current && !wrapRef.current.contains(event.target)) {
                setOpen(false);
            }
        }

        function onDocumentKeyDown(event) {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                inputRef.current?.focus();
                inputRef.current?.select();
            }
        }

        document.addEventListener('mousedown', onDocumentMouseDown);
        document.addEventListener('keydown', onDocumentKeyDown);

        return () => {
            document.removeEventListener('mousedown', onDocumentMouseDown);
            document.removeEventListener('keydown', onDocumentKeyDown);
        };
    }, []);

    function navigate(url) {
        setOpen(false);
        router.visit(url);
    }

    function onInputKeyDown(event) {
        if (event.key === 'Escape') {
            setOpen(false);
            inputRef.current?.blur();
            return;
        }

        if (!open || flatItems.length === 0) {
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const delta = event.key === 'ArrowDown' ? 1 : -1;
            setActiveIndex((current) => {
                const next = current + delta;

                if (next < 0) {
                    return flatItems.length - 1;
                }

                return next >= flatItems.length ? 0 : next;
            });
        } else if (event.key === 'Enter' && activeIndex >= 0 && flatItems[activeIndex]) {
            event.preventDefault();
            navigate(flatItems[activeIndex].url);
        }
    }

    function clearSearch() {
        setQuery('');
        setGroups(null);
        setActiveIndex(-1);
        inputRef.current?.focus();
    }

    const showPanel = open && (loading || hasError || groups !== null);
    let flatIndex = -1;

    return (
        <div className="global-search-wrap" ref={wrapRef}>
            <label className="global-search">
                <Icon name="search" size={17} />
                <input
                    ref={inputRef}
                    type="search"
                    placeholder="Search anything..."
                    aria-label="Search"
                    aria-expanded={showPanel}
                    autoComplete="off"
                    value={query}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setOpen(true);
                    }}
                    onFocus={() => setOpen(true)}
                    onKeyDown={onInputKeyDown}
                />
                {query ? (
                    <button
                        type="button"
                        className="global-search-clear"
                        aria-label="Clear search"
                        onClick={clearSearch}
                    >
                        <Icon name="close" size={13} />
                    </button>
                ) : (
                    <kbd>⌘ K</kbd>
                )}
            </label>

            {showPanel && (
                <div className="global-search-results" role="listbox" aria-label="Search results">
                    {loading && (
                        <p className="global-search-state">
                            <span className="global-search-spinner" aria-hidden="true" />
                            Searching…
                        </p>
                    )}
                    {!loading && hasError && (
                        <p className="global-search-state global-search-state-error">
                            Search failed. Please try again.
                        </p>
                    )}
                    {!loading && !hasError && groups && flatItems.length === 0 && (
                        <p className="global-search-state">No results for “{query.trim()}”.</p>
                    )}
                    {!loading && !hasError && groups && GROUP_LABELS.map(([key, label]) => {
                        const items = groups[key] ?? [];

                        if (items.length === 0) {
                            return null;
                        }

                        return (
                            <div className="global-search-group" key={key}>
                                <span className="global-search-group-label">{label}</span>
                                {items.map((item) => {
                                    flatIndex += 1;
                                    const currentIndex = flatIndex;

                                    return (
                                        <button
                                            key={`${key}-${item.id}`}
                                            type="button"
                                            role="option"
                                            aria-selected={currentIndex === activeIndex}
                                            className={`global-search-item${currentIndex === activeIndex ? ' is-active' : ''}`}
                                            onMouseEnter={() => setActiveIndex(currentIndex)}
                                            onClick={() => navigate(item.url)}
                                        >
                                            <span className="global-search-item-title">{item.title}</span>
                                            {item.secondary && (
                                                <span className="global-search-item-secondary">{item.secondary}</span>
                                            )}
                                        </button>
                                    );
                                })}
                            </div>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
