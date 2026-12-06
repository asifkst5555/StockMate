/**
 * Safely normalize a Laravel LengthAwarePaginator or plain array API response
 * so React list components never crash with `TypeError: t.map is not a function`.
 *
 * @param {object|null|undefined} res Axios response object (`res.data`)
 * @returns {{ items: Array, meta: { currentPage: number, lastPage: number, perPage: number, total: number } }}
 */
export function normalizePaginatedResponse(res) {
    const root = res?.data;
    const payload = root?.data;

    let items = [];
    if (Array.isArray(payload)) {
        items = payload;
    } else if (payload && typeof payload === "object" && Array.isArray(payload.data)) {
        items = payload.data;
    } else if (Array.isArray(root)) {
        items = root;
    }

    const paginator =
        payload && typeof payload === "object" && !Array.isArray(payload)
            ? payload
            : root?.meta && typeof root.meta === "object"
              ? root.meta
              : root && typeof root === "object" && !Array.isArray(root)
                ? root
                : {};

    const currentPage = Number(paginator.current_page) || 1;
    const lastPage = Number(paginator.last_page) || 1;
    const perPage = Number(paginator.per_page) || items.length || 25;
    const total =
        paginator.total !== undefined && paginator.total !== null
            ? Number(paginator.total) || 0
            : items.length;

    return {
        items,
        meta: {
            currentPage,
            lastPage,
            perPage,
            total,
        },
    };
}
