import defaultClient from "../../config/apiConfigWthFormData";

/**
 * Shared loader for endpoints that need the complete active product catalog.
 *
 * The backend enforces a maximum page size of 100 (see getPageSize()). This
 * helper starts at page 1 with an explicit size and walks the remaining pages
 * using the API pagination metadata, preserving API order and de-duplicating
 * rows by product id.
 */
export const PRODUCT_PAGE_SIZE = 100;
export const MAX_PRODUCT_PAGES = 500;

const inFlightByClient = new WeakMap();
const fallbackInFlight = new Map();

const toPositiveInteger = (value) => {
    if (typeof value === "boolean" || value === null || value === undefined) {
        return null;
    }

    if (typeof value === "string" && value.trim() === "") {
        return null;
    }

    const parsed = Number(value);
    if (!Number.isFinite(parsed) || parsed < 1 || !Number.isInteger(parsed)) {
        return null;
    }

    return parsed;
};

const toNonNegativeInteger = (value) => {
    if (typeof value === "boolean" || value === null || value === undefined) {
        return null;
    }

    if (typeof value === "string" && value.trim() === "") {
        return null;
    }

    const parsed = Number(value);
    if (!Number.isFinite(parsed) || parsed < 0 || !Number.isInteger(parsed)) {
        return null;
    }

    return parsed;
};

const clampPageSize = (value) => {
    const parsed = toPositiveInteger(value);
    return parsed === null
        ? PRODUCT_PAGE_SIZE
        : Math.min(PRODUCT_PAGE_SIZE, parsed);
};

const clampMaxPages = (value) => {
    const parsed = toPositiveInteger(value);
    return parsed === null
        ? MAX_PRODUCT_PAGES
        : Math.min(MAX_PRODUCT_PAGES, parsed);
};

const encodeQueryKey = (key) =>
    encodeURIComponent(String(key))
        .replace(/%5B/g, "[")
        .replace(/%5D/g, "]");

const appendParamEntries = (entries, key, value) => {
    if (value === undefined || value === null) {
        return;
    }

    if (Array.isArray(value)) {
        value.forEach((entry) =>
            appendParamEntries(entries, `${key}[]`, entry)
        );
        return;
    }

    if (typeof value === "object" && !(value instanceof Date)) {
        Object.keys(value).forEach((nestedKey) =>
            appendParamEntries(entries, `${key}[${nestedKey}]`, value[nestedKey])
        );
        return;
    }

    if (typeof value === "function" || typeof value === "symbol") {
        return;
    }

    entries.push([String(key), String(value)]);
};

const normalizeParamEntries = (params) => {
    const entries = [];

    if (!params || typeof params !== "object" || Array.isArray(params)) {
        return entries;
    }

    Object.keys(params).forEach((key) => {
        // Pagination is controlled by the loader itself.
        if (
            key === "page" ||
            key === "page[size]" ||
            key === "page[number]"
        ) {
            return;
        }
        appendParamEntries(entries, key, params[key]);
    });

    return entries;
};

const buildRequestSignature = (
    endpoint,
    paramEntries,
    pageSize,
    maxPages
) => {
    const sortedEntries = [...paramEntries].sort(([leftKey, leftValue], [rightKey, rightValue]) => {
        const keyCompare = leftKey.localeCompare(rightKey);
        return keyCompare !== 0 ? keyCompare : leftValue.localeCompare(rightValue);
    });

    return JSON.stringify({
        endpoint: String(endpoint || "products"),
        params: sortedEntries,
        pageSize,
        maxPages,
    });
};

/**
 * Build an explicit page URL while preserving every caller-supplied query
 * parameter (warehouse, lifecycle, filters, search, sort, etc.).
 */
export const buildPaginatedProductsUrl = (
    endpoint = "products",
    params = {},
    page = 1,
    pageSize = PRODUCT_PAGE_SIZE
) => {
    const target = String(endpoint || "products");
    const queryIndex = target.indexOf("?");
    const basePath = queryIndex >= 0 ? target.slice(0, queryIndex) : target;
    const existingQuery = queryIndex >= 0 ? target.slice(queryIndex + 1) : "";
    const safePage = toPositiveInteger(page) ?? 1;
    const safePageSize = clampPageSize(pageSize);

    const existingParts = existingQuery
        ? existingQuery.split("&").filter((part) => {
              if (!part) {
                  return false;
              }
              const rawKey = part.split("=")[0];
              let decodedKey = rawKey;
              try {
                  decodedKey = decodeURIComponent(rawKey.replace(/\+/g, " "));
              } catch (_error) {
                  decodedKey = rawKey;
              }
              return (
                  decodedKey !== "page[size]" &&
                  decodedKey !== "page[number]" &&
                  decodedKey !== "page"
              );
          })
        : [];

    const extraParts = normalizeParamEntries(params).map(
        ([key, value]) =>
            `${encodeQueryKey(key)}=${encodeURIComponent(value)}`
    );

    const queryParts = [
        `page[size]=${safePageSize}`,
        `page[number]=${safePage}`,
        ...existingParts,
        ...extraParts,
    ];

    return `${basePath}?${queryParts.join("&")}`;
};

const findMetaCandidates = (response) => {
    const root = response?.data;
    const candidates = [];

    const pushCandidate = (candidate) => {
        if (
            candidate &&
            typeof candidate === "object" &&
            !Array.isArray(candidate)
        ) {
            candidates.push(candidate);
        }
    };

    if (root && typeof root === "object" && !Array.isArray(root)) {
        pushCandidate(root.meta);
        if (
            root.data &&
            typeof root.data === "object" &&
            !Array.isArray(root.data)
        ) {
            pushCandidate(root.data.meta);
        }
        pushCandidate(root);
        if (
            root.data &&
            typeof root.data === "object" &&
            !Array.isArray(root.data)
        ) {
            pushCandidate(root.data);
        }
    }

    return candidates;
};

const readFirstValidMetaValue = (candidates, key, parser) => {
    for (const candidate of candidates) {
        if (Object.prototype.hasOwnProperty.call(candidate, key)) {
            const parsed = parser(candidate[key]);
            if (parsed !== null) {
                return parsed;
            }
        }
    }
    return null;
};

/**
 * Normalize an Axios response from the product endpoint. Invalid/missing
 * metadata is returned as null so the caller can apply safe fallbacks.
 */
export const extractPaginatedProductsPage = (response) => {
    const root = response?.data;
    let items = [];

    if (Array.isArray(root)) {
        items = root;
    } else if (Array.isArray(root?.data)) {
        items = root.data;
    } else if (
        root?.data &&
        typeof root.data === "object" &&
        Array.isArray(root.data.data)
    ) {
        items = root.data.data;
    }

    const metaCandidates = findMetaCandidates(response);

    return {
        items,
        meta: {
            currentPage: readFirstValidMetaValue(
                metaCandidates,
                "current_page",
                toPositiveInteger
            ),
            lastPage: readFirstValidMetaValue(
                metaCandidates,
                "last_page",
                toPositiveInteger
            ),
            perPage: readFirstValidMetaValue(
                metaCandidates,
                "per_page",
                toPositiveInteger
            ),
            total: readFirstValidMetaValue(
                metaCandidates,
                "total",
                toNonNegativeInteger
            ),
        },
    };
};

const resolveInFlightMap = (client) => {
    if (client && (typeof client === "object" || typeof client === "function")) {
        if (!inFlightByClient.has(client)) {
            inFlightByClient.set(client, new Map());
        }
        return inFlightByClient.get(client);
    }

    return fallbackInFlight;
};

const executePaginatedLoad = async (
    client,
    endpoint,
    params,
    pageSize,
    maxPages
) => {
    const collected = [];
    const seenIds = new Set();
    let page = 1;

    while (page <= maxPages) {
        const url = buildPaginatedProductsUrl(
            endpoint,
            params,
            page,
            pageSize
        );
        const response = await client.get(url);
        const { items, meta } = extractPaginatedProductsPage(response);

        // An empty/malformed page is a safe terminal condition on every page.
        if (!Array.isArray(items) || items.length === 0) {
            break;
        }

        let addedOnPage = 0;
        items.forEach((item) => {
            if (!item || typeof item !== "object") {
                return;
            }

            if (item.id !== undefined && item.id !== null) {
                const idKey = String(item.id);
                if (seenIds.has(idKey)) {
                    return;
                }
                seenIds.add(idKey);
            }

            collected.push(item);
            addedOnPage += 1;
        });

        // Guards against broken pagination that repeats the same page forever.
        if (page > 1 && addedOnPage === 0) {
            break;
        }

        let expectedLastPage = meta.lastPage;
        if (expectedLastPage === null && meta.total !== null) {
            const effectivePerPage = meta.perPage || pageSize;
            expectedLastPage =
                meta.total === 0
                    ? 1
                    : Math.ceil(meta.total / effectivePerPage);
        }

        if (expectedLastPage !== null) {
            if (page >= expectedLastPage) {
                break;
            }
        } else if (items.length < pageSize) {
            // No usable metadata: a short page is the last page.
            break;
        }

        page += 1;
    }

    return collected;
};

/**
 * Fetch the complete product catalog page by page.
 *
 * Concurrent calls with the same client/endpoint/params share one request
 * sequence; failed pages reject so callers can preserve their current state.
 *
 * @param {object} options
 * @param {{get: Function}} [options.client] Axios-compatible client.
 * @param {string} [options.endpoint] Endpoint path, defaults to "products".
 * @param {object} [options.params] Query params preserved on every page.
 * @param {number} [options.pageSize] Page size (clamped to 1..100).
 * @param {number} [options.maxPages] Hard loop guard (capped at 500).
 * @returns {Promise<Array>} Products in API order, unique by id.
 */
export const loadPaginatedProducts = ({
    client = defaultClient,
    endpoint = "products",
    params = {},
    pageSize = PRODUCT_PAGE_SIZE,
    maxPages = MAX_PRODUCT_PAGES,
} = {}) => {
    const effectiveClient =
        client && typeof client.get === "function" ? client : defaultClient;
    const safePageSize = clampPageSize(pageSize);
    const safeMaxPages = clampMaxPages(maxPages);
    const normalizedEndpoint = String(endpoint || "products");
    const paramEntries = normalizeParamEntries(params);
    const signature = buildRequestSignature(
        normalizedEndpoint,
        paramEntries,
        safePageSize,
        safeMaxPages
    );
    const inFlightMap = resolveInFlightMap(effectiveClient);

    if (inFlightMap.has(signature)) {
        return inFlightMap.get(signature);
    }

    const promise = executePaginatedLoad(
        effectiveClient,
        normalizedEndpoint,
        params,
        safePageSize,
        safeMaxPages
    ).finally(() => {
        if (inFlightMap.get(signature) === promise) {
            inFlightMap.delete(signature);
        }
    });

    inFlightMap.set(signature, promise);
    return promise;
};
