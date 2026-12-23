import { useState } from 'react';

// Client-side pagination for static or already-loaded lists.
export function usePagination(items, pageSize = 10) {
    const [page, setPage] = useState(1);

    const total = items.length;
    const totalPages = Math.max(1, Math.ceil(total / pageSize));
    const currentPage = Math.min(page, totalPages);
    const start = (currentPage - 1) * pageSize;

    return {
        page: currentPage,
        setPage,
        total,
        totalPages,
        pageSize,
        rows: items.slice(start, start + pageSize),
    };
}
