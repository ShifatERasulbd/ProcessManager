import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

// Typing in the search box asks the server once the user pauses this long.
const SEARCH_DELAY_MS = 300;

/** `first`, then the items of `rest` that are not in it (matched by id). */
export function mergeById(first, rest) {
    const ids = new Set(first.map((item) => item.id));
    return [...first, ...rest.filter((item) => !ids.has(item.id))];
}

/**
 * One folder of the Email page: a list the server searches, filters and
 * hands out a page at a time. `load({ search, filter, page })` resolves to
 * { emails, has_more, ... }; `onPayload` sees every response. Only the newest
 * request's answer is used, so fast typing cannot show stale results.
 */
export function useMailList(load, onPayload) {
    const [searchText, setSearchText] = useState('');
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('all');
    const [emails, setEmails] = useState([]);
    const [page, setPage] = useState(1);
    const [hasMore, setHasMore] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [isLoadingMore, setIsLoadingMore] = useState(false);
    const [error, setError] = useState('');
    const requestRef = useRef(0);
    const onPayloadRef = useRef(onPayload);

    useEffect(() => {
        onPayloadRef.current = onPayload;
    }, [onPayload]);

    useEffect(() => {
        const timer = setTimeout(() => setSearch(searchText.trim()), SEARCH_DELAY_MS);
        return () => clearTimeout(timer);
    }, [searchText]);

    // The first page for the current search and filter, replacing the list.
    const reload = useCallback(async () => {
        const request = ++requestRef.current;
        setIsLoading(true);
        setError('');

        try {
            const payload = await load({ search, filter, page: 1 });
            if (request !== requestRef.current) {
                return;
            }
            setEmails(Array.isArray(payload?.emails) ? payload.emails : []);
            setHasMore(Boolean(payload?.has_more));
            setPage(1);
            onPayloadRef.current?.(payload);
        } catch (loadError) {
            if (request === requestRef.current) {
                setError(loadError.message || 'Failed to load emails.');
            }
        } finally {
            if (request === requestRef.current) {
                setIsLoading(false);
            }
        }
    }, [load, search, filter]);

    useEffect(() => {
        reload();
    }, [reload]);

    // The next page, added below. New mail may have pushed some of it down
    // onto this page already, so repeats are dropped.
    const loadMore = async () => {
        if (isLoadingMore || !hasMore) {
            return;
        }

        const request = requestRef.current;
        setIsLoadingMore(true);

        try {
            const payload = await load({ search, filter, page: page + 1 });
            if (request !== requestRef.current) {
                return;
            }
            setEmails((previous) => mergeById(previous, Array.isArray(payload?.emails) ? payload.emails : []));
            setHasMore(Boolean(payload?.has_more));
            setPage(page + 1);
            onPayloadRef.current?.(payload);
        } catch (loadError) {
            if (request === requestRef.current) {
                toast.error(loadError.message || 'Failed to load older emails.');
            }
        } finally {
            setIsLoadingMore(false);
        }
    };

    return {
        searchText,
        setSearchText,
        search,
        filter,
        setFilter,
        emails,
        setEmails,
        hasMore,
        isLoading,
        isLoadingMore,
        error,
        reload,
        loadMore,
    };
}
