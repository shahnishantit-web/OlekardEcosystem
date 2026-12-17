/** API list endpoints accept a maximum page size of 100. Clamp every Admin
 * request centrally so a stale URL, saved filter, or future page cannot turn
 * one invalid pagination value into a broken screen. */
export const API_MAX_PAGE_SIZE = 100;
const DEFAULT_PAGE_SIZE = 20;

export function normalizePaginationQuery(path: string): string {
    const hashIndex = path.indexOf('#');
    const withoutHash = hashIndex >= 0 ? path.slice(0, hashIndex) : path;
    const hash = hashIndex >= 0 ? path.slice(hashIndex) : '';
    const queryIndex = withoutHash.indexOf('?');
    if (queryIndex < 0) return path;

    const pathname = withoutHash.slice(0, queryIndex);
    const query = new URLSearchParams(withoutHash.slice(queryIndex + 1));
    if (query.has('per_page')) {
        const raw = query.get('per_page');
        const parsed = raw === null ? Number.NaN : Number(raw);
        const pageSize = Number.isInteger(parsed) && parsed > 0
            ? Math.min(parsed, API_MAX_PAGE_SIZE)
            : DEFAULT_PAGE_SIZE;
        query.set('per_page', String(pageSize));
    }

    const serialized = query.toString();
    return `${pathname}${serialized === '' ? '' : `?${serialized}`}${hash}`;
}
