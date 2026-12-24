import {
    MAX_PRODUCT_PAGES,
    PRODUCT_PAGE_SIZE,
    buildPaginatedProductsUrl,
    extractPaginatedProductsPage,
    loadPaginatedProducts,
} from "../shared/utils/paginatedProductLoader";

const makeProduct = (id, overrides = {}) => ({
    id,
    attributes: {
        name: `Product ${id}`,
        code: `SKU-${id}`,
        product_code: `BAR-${id}`,
        ...(overrides.attributes || {}),
    },
    ...overrides,
});

const makePageResponse = (items, meta = {}) => ({
    data: {
        data: items,
        ...(meta === undefined ? {} : { meta }),
    },
});

const makeClient = (handler) => ({
    get: jest.fn(handler),
});

describe("Shared paginated product loader", () => {
    test("builds explicit bounded URLs and preserves filters, warehouse and lifecycle params on every page", () => {
        const url = buildPaginatedProductsUrl(
            "products",
            {
                warehouse_id: 21,
                lifecycle_filter: "archived",
                include_archived: 1,
                filter: {
                    brand_id: 7,
                    search: "চিয়া সিড ১০০ গ্রাম",
                },
                "page[size]": 0,
                "page[number]": 99,
            },
            2,
            1000
        );

        expect(url).toBe(
            "products?page[size]=100&page[number]=2&warehouse_id=21&lifecycle_filter=archived&include_archived=1&filter[brand_id]=7&filter[search]=" +
                encodeURIComponent("চিয়া সিড ১০০ গ্রাম")
        );
        expect(url).not.toContain("page[number]=99");
    });

    test("clamps invalid/oversized page size to the API max of 100 and keeps page >= 1", () => {
        expect(
            buildPaginatedProductsUrl("products", {}, 0, 500)
        ).toBe("products?page[size]=100&page[number]=1");

        expect(
            buildPaginatedProductsUrl("products", {}, 2, "not-a-number")
        ).toBe(`products?page[size]=${PRODUCT_PAGE_SIZE}&page[number]=2`);
    });

    test("normalizes Laravel paginated responses and safely reports invalid metadata", () => {
        const valid = extractPaginatedProductsPage({
            data: {
                data: [makeProduct(1)],
                meta: {
                    current_page: 1,
                    last_page: 3,
                    per_page: 100,
                    total: 250,
                },
            },
        });
        expect(valid.items).toHaveLength(1);
        expect(valid.meta).toEqual({
            currentPage: 1,
            lastPage: 3,
            perPage: 100,
            total: 250,
        });

        const malformed = extractPaginatedProductsPage({
            data: {
                data: "not-an-array",
                meta: {
                    current_page: true,
                    last_page: "abc",
                    per_page: -1,
                    total: "15.5",
                },
            },
        });
        expect(malformed.items).toEqual([]);
        expect(malformed.meta).toEqual({
            currentPage: null,
            lastPage: null,
            perPage: null,
            total: null,
        });
    });

    test("loads a 10-row page without requesting further pages", async () => {
        const items = Array.from({ length: 10 }, (_, index) =>
            makeProduct(100 - index)
        );
        const client = makeClient(() =>
            Promise.resolve(
                makePageResponse(items, {
                    current_page: 1,
                    last_page: 1,
                    per_page: 10,
                    total: 10,
                })
            )
        );

        const result = await loadPaginatedProducts({ client });

        expect(result.map((product) => product.id)).toEqual(
            items.map((product) => product.id)
        );
        expect(client.get).toHaveBeenCalledTimes(1);
        expect(client.get).toHaveBeenCalledWith(
            "products?page[size]=100&page[number]=1"
        );
    });

    test("loads >100 products across pages, preserves API order and variation data, and de-duplicates by id", async () => {
        const page1 = Array.from({ length: 100 }, (_, index) =>
            makeProduct(200 - index)
        );
        const variation = makeProduct(25, {
            attributes: {
                name: "চিয়া সিড",
                code: "HAF-0079",
                product_code: "880079",
                variation_product: {
                    variation_name: "Pack Size",
                    variation_type_name: "১০০ গ্রাম",
                },
                stock: { quantity: 14, warehouse_id: 21 },
                in_warehouse_stock: [
                    { warehouse_id: 21, quantity: 14, name: "Main" },
                ],
            },
        });
        const page2 = [
            // Boundary overlap with page 1 must not duplicate or reorder rows.
            makeProduct(101),
            makeProduct(30),
            variation,
            makeProduct(10),
        ];

        const client = makeClient((url) => {
            if (url.includes("page[number]=1")) {
                return Promise.resolve(
                    makePageResponse(page1, {
                        current_page: 1,
                        last_page: 2,
                        per_page: 100,
                        total: 103,
                    })
                );
            }
            return Promise.resolve(
                makePageResponse(page2, {
                    current_page: 2,
                    last_page: 2,
                    per_page: 100,
                    total: 103,
                })
            );
        });

        const result = await loadPaginatedProducts({ client });
        const ids = result.map((product) => product.id);

        expect(client.get).toHaveBeenCalledTimes(2);
        expect(client.get).toHaveBeenNthCalledWith(
            1,
            "products?page[size]=100&page[number]=1"
        );
        expect(client.get).toHaveBeenNthCalledWith(
            2,
            "products?page[size]=100&page[number]=2"
        );
        expect(ids).toHaveLength(103);
        expect(new Set(ids).size).toBe(103);
        expect(ids.slice(0, 100)).toEqual(page1.map((product) => product.id));
        expect(ids.slice(100)).toEqual([30, 25, 10]);
        expect(result.find((product) => product.id === 25)).toEqual(variation);
    });

    test("stops after one full 100-row page when metadata says it is the last page", async () => {
        const page = Array.from({ length: 100 }, (_, index) =>
            makeProduct(index + 1)
        );
        const client = makeClient(() =>
            Promise.resolve(
                makePageResponse(page, {
                    current_page: 1,
                    last_page: 1,
                    per_page: 100,
                    total: 100,
                })
            )
        );

        const result = await loadPaginatedProducts({ client });

        expect(result).toHaveLength(100);
        expect(client.get).toHaveBeenCalledTimes(1);
    });

    test("derives remaining pages from total/per_page when last_page is missing or malformed", async () => {
        const page1 = Array.from({ length: 100 }, (_, index) =>
            makeProduct(150 - index)
        );
        const page2 = Array.from({ length: 50 }, (_, index) =>
            makeProduct(50 - index)
        );
        const client = makeClient((url) => {
            if (url.includes("page[number]=1")) {
                return Promise.resolve(
                    makePageResponse(page1, {
                        total: 150,
                        per_page: 100,
                        last_page: "broken",
                    })
                );
            }
            return Promise.resolve(
                makePageResponse(page2, {
                    total: 150,
                    per_page: 100,
                    last_page: -5,
                })
            );
        });

        const result = await loadPaginatedProducts({ client });

        expect(result).toHaveLength(150);
        expect(client.get).toHaveBeenCalledTimes(2);
    });

    test("stops safely on a short page when metadata is entirely absent", async () => {
        const page1 = Array.from({ length: 100 }, (_, index) =>
            makeProduct(100 - index)
        );
        const client = makeClient((url) => {
            if (url.includes("page[number]=1")) {
                return Promise.resolve({ data: { data: page1 } });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        const result = await loadPaginatedProducts({ client });

        expect(result).toHaveLength(100);
        expect(client.get).toHaveBeenCalledTimes(2);
    });

    test("stops on an empty first page even if malformed metadata claims more pages", async () => {
        const client = makeClient(() =>
            Promise.resolve(
                makePageResponse([], {
                    current_page: 1,
                    last_page: 99,
                    total: 9000,
                })
            )
        );

        await expect(loadPaginatedProducts({ client })).resolves.toEqual([]);
        expect(client.get).toHaveBeenCalledTimes(1);
    });

    test("returns an empty array for non-array payloads instead of crashing reducers", async () => {
        const client = makeClient(() =>
            Promise.resolve({ data: { data: null, meta: { total: 10 } } })
        );

        await expect(loadPaginatedProducts({ client })).resolves.toEqual([]);
    });

    test("prevents infinite loops when metadata is contradictory and maxPages is reached", async () => {
        let requestCount = 0;
        const client = makeClient(() => {
            requestCount += 1;
            return Promise.resolve(
                makePageResponse(
                    Array.from({ length: 100 }, (_, index) =>
                        makeProduct(requestCount * 1000 + index)
                    ),
                    {
                        current_page: 1,
                        last_page: 100000,
                        per_page: 100,
                        total: 10000000,
                    }
                )
            );
        });

        const result = await loadPaginatedProducts({
            client,
            maxPages: 3,
        });

        expect(result).toHaveLength(300);
        expect(client.get).toHaveBeenCalledTimes(3);
    });

    test("caps maxPages at the hard loader bound", async () => {
        expect(MAX_PRODUCT_PAGES).toBe(500);
        let calls = 0;
        const client = makeClient(() => {
            calls += 1;
            if (calls > MAX_PRODUCT_PAGES) {
                throw new Error("Loader exceeded max product pages");
            }
            return Promise.resolve(
                makePageResponse(
                    Array.from({ length: 100 }, (_, index) =>
                        makeProduct(calls * 1000 + index)
                    ),
                    { last_page: MAX_PRODUCT_PAGES + 100 }
                )
            );
        });

        const result = await loadPaginatedProducts({
            client,
            maxPages: 99999,
        });

        expect(calls).toBe(MAX_PRODUCT_PAGES);
        expect(result).toHaveLength(MAX_PRODUCT_PAGES * 100);
    });

    test("stops when a subsequent page repeats only duplicate rows", async () => {
        const page = [makeProduct(1), makeProduct(2)];
        const client = makeClient((url) => {
            if (url.includes("page[number]=1")) {
                return Promise.resolve(
                    makePageResponse(page, { last_page: 50, total: 100 })
                );
            }
            return Promise.resolve(
                makePageResponse(page, { last_page: 50, total: 100 })
            );
        });

        const result = await loadPaginatedProducts({ client });

        expect(result.map((product) => product.id)).toEqual([1, 2]);
        expect(client.get).toHaveBeenCalledTimes(2);
    });

    test("forwards lifecycle, warehouse, search and ordering params unchanged to every page", async () => {
        const client = makeClient((url) => {
            if (url.includes("page[number]=1")) {
                return Promise.resolve(
                    makePageResponse(
                        [
                            makeProduct(31, {
                                attributes: { is_active: false },
                            }),
                        ],
                        { last_page: 2, per_page: 100, total: 2 }
                    )
                );
            }
            return Promise.resolve(
                makePageResponse(
                    [makeProduct(30, { attributes: { is_active: false } })],
                    { last_page: 2, per_page: 100, total: 2 }
                )
            );
        });

        const result = await loadPaginatedProducts({
            client,
            params: {
                warehouse_id: 7,
                lifecycle_filter: "archived",
                include_archived: 1,
                search: "HAF-0079",
                filter: { search: "১০০ গ্রাম", brand_id: 4 },
                sort: "-products.id",
            },
        });

        expect(result.map((product) => product.id)).toEqual([31, 30]);
        expect(client.get).toHaveBeenCalledTimes(2);
        client.get.mock.calls.forEach(([url], index) => {
            expect(url).toContain(`page[number]=${index + 1}`);
            expect(url).toContain("warehouse_id=7");
            expect(url).toContain("lifecycle_filter=archived");
            expect(url).toContain("include_archived=1");
            expect(url).toContain("search=HAF-0079");
            expect(url).toContain("filter[brand_id]=4");
            expect(url).toContain(
                `filter[search]=${encodeURIComponent("১০০ গ্রাম")}`
            );
            expect(url).toContain("sort=-products.id");
        });
    });

    test("rejects on a later page failure so callers can keep their previous catalog", async () => {
        const client = makeClient((url) => {
            if (url.includes("page[number]=1")) {
                return Promise.resolve(
                    makePageResponse([makeProduct(2), makeProduct(1)], {
                        last_page: 2,
                        per_page: 100,
                        total: 3,
                    })
                );
            }
            return Promise.reject({
                response: { data: { message: "Page 2 failed" } },
            });
        });

        await expect(loadPaginatedProducts({ client })).rejects.toEqual({
            response: { data: { message: "Page 2 failed" } },
        });
        expect(client.get).toHaveBeenCalledTimes(2);
    });

    test("coalesces duplicate concurrent requests for the same client and params", async () => {
        let resolveFirstPage;
        const firstPagePromise = new Promise((resolve) => {
            resolveFirstPage = resolve;
        });
        const client = makeClient(() => firstPagePromise);

        const first = loadPaginatedProducts({
            client,
            params: { warehouse_id: 9 },
        });
        const second = loadPaginatedProducts({
            client,
            params: { warehouse_id: 9 },
        });

        expect(second).toBe(first);
        expect(client.get).toHaveBeenCalledTimes(1);

        resolveFirstPage(
            makePageResponse([makeProduct(1)], {
                last_page: 1,
                total: 1,
            })
        );
        const [firstResult, secondResult] = await Promise.all([first, second]);
        expect(firstResult).toBe(secondResult);
        expect(client.get).toHaveBeenCalledTimes(1);

        // Completed in-flight entries are released for later refresh calls.
        client.get.mockResolvedValueOnce(
            makePageResponse([makeProduct(2)], { last_page: 1, total: 1 })
        );
        const refreshed = await loadPaginatedProducts({
            client,
            params: { warehouse_id: 9 },
        });
        expect(refreshed.map((product) => product.id)).toEqual([2]);
        expect(client.get).toHaveBeenCalledTimes(2);
    });

    test("does not coalesce different warehouses", async () => {
        const client = makeClient((url) =>
            Promise.resolve(
                makePageResponse(
                    [makeProduct(url.includes("warehouse_id=1") ? 1 : 2)],
                    { last_page: 1, total: 1 }
                )
            )
        );

        const [warehouseOne, warehouseTwo] = await Promise.all([
            loadPaginatedProducts({ client, params: { warehouse_id: 1 } }),
            loadPaginatedProducts({ client, params: { warehouse_id: 2 } }),
        ]);

        expect(warehouseOne.map((product) => product.id)).toEqual([1]);
        expect(warehouseTwo.map((product) => product.id)).toEqual([2]);
        expect(client.get).toHaveBeenCalledTimes(2);
    });
});
