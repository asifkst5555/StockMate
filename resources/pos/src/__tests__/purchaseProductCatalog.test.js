import React from "react";
import {
    act,
    fireEvent,
    render,
    screen,
    waitFor,
} from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { applyMiddleware, combineReducers, createStore } from "redux";
import thunk from "redux-thunk";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";

import apiConfig from "../config/apiConfig";
import brandsReducer from "../store/reducers/brandsReducers";
import productCategoryReducer from "../store/reducers/productCategoryReducers";
import purchaseCatalogReducer from "../store/reducers/purchaseCatalogReducer";
import purchaseProductReducer from "../store/reducers/purchaseProductReducer";
import warehouseDisableReducer from "../store/reducers/warehouseDisableReducer";
import toastReducer from "../store/reducers/toastReducer";
import PurchaseForm from "../components/purchase/PurchaseForm";
import PurchaseProductCatalog from "../components/purchase/PurchaseProductCatalog";
import { fetchAllBrands } from "../store/action/brandsAction";
import { fetchAllProducts } from "../store/action/productAction";
import { editPrepareArray } from "../shared/prepareArray/editPrepareArray";
import messages from "../locales/en.json";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    put: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    patch: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    delete: jest.fn(() => Promise.resolve({ data: { data: {} } })),
}));

jest.mock("../store/action/productAction", () => {
    const actual = jest.requireActual("../store/action/productAction");
    return {
        ...actual,
        fetchAllProducts: jest.fn(() => ({ type: "MOCK_SHOULD_NOT_CALL" })),
    };
});

jest.mock("../shared/datepicker/ReactDatePicker", () => {
    return function MockDatePicker({ newStartDate }) {
        return (
            <input
                type="text"
                aria-label="Purchase Date"
                value={newStartDate ? "2026-12-24" : ""}
                readOnly
            />
        );
    };
});

jest.mock("../shared/select/ThemedSelect", () => {
    const ReactMod = require("react");
    return function MockThemedSelect(props) {
        const [selectId] = ReactMod.useState(
            () => props.inputId || `mock-themed-${Math.random().toString(36).slice(2, 9)}`
        );
        return (
            <select
                id={selectId}
                aria-label={props.ariaLabel || props.name || selectId}
                value={props.value ?? ""}
                disabled={Boolean(props.isDisabled)}
                onChange={(e) => {
                    const raw = e.target.value;
                    const matched = (props.options || []).find(
                        (o) => String(o.value) === String(raw)
                    );
                    if (typeof props.onChange === "function") {
                        props.onChange(matched ? matched.value : raw, matched);
                    }
                }}
            >
                {(props.options || []).map((opt) => (
                    <option key={String(opt.value)} value={opt.value}>
                        {opt.label}
                    </option>
                ))}
            </select>
        );
    };
});

jest.mock("../shared/select/reactSelect", () => {
    const ReactMod = require("react");
    return function MockReactSelect(props) {
        const [selectId] = ReactMod.useState(
            () => `mock-select-${Math.random().toString(36).slice(2, 9)}`
        );
        const options = props.multiLanguageOption || props.data || [];
        const label = props.title || props.name || "select";
        return (
            <div>
                <label htmlFor={selectId}>{label}</label>
                <select
                    id={selectId}
                    name={props.name || selectId}
                    value={props.value?.value ?? ""}
                    disabled={Boolean(props.isWarehouseDisable && props.isOptionDisabled)}
                    onChange={(event) => {
                        const matched = options.find(
                            (opt) => String(opt.id ?? opt.value) === event.target.value
                        );
                        if (matched && typeof props.onChange === "function") {
                            props.onChange({
                                value: matched.id ?? matched.value,
                                label:
                                    matched.attributes?.name ??
                                    matched.name ??
                                    matched.label,
                            });
                        }
                    }}
                >
                    <option value="">Select</option>
                    {options.map((opt) => (
                        <option key={opt.id ?? opt.value} value={opt.id ?? opt.value}>
                            {opt.attributes?.name ?? opt.name ?? opt.label}
                        </option>
                    ))}
                </select>
            </div>
        );
    };
});

const makeSimpleMainProduct = (id, name, sku, opts = {}) => {
    const cost = "cost" in opts ? opts.cost : 12.5;
    const price = "price" in opts ? opts.price : 99;
    const stock = "stock" in opts ? opts.stock : 5;
    const stockAlert = "stockAlert" in opts ? opts.stockAlert : 5;
    const brandName = "brandName" in opts ? opts.brandName : "Alpha";
    const imageUrl = "image" in opts ? opts.image : `/img/${sku}.jpg`;
    return {
        id,
        attributes: {
            name,
            code: sku,
            product_type: 1,
            product_category_id: 10,
            product_category_name: "Grains",
            brand_id: 1,
            brand_name: brandName,
            variations_count: 1,
            warehouse_stock_total: stock,
            ...(cost !== undefined ? { min_cost: cost, max_cost: cost } : {}),
            min_price: price,
            max_price: price,
            images: imageUrl ? { thumbUrl: imageUrl, imageUrls: [imageUrl] } : "",
            products: [
                {
                    id: id * 10,
                    name,
                    code: sku,
                    product_code: `BAR-${sku}`,
                    ...(cost !== undefined ? { product_cost: cost } : {}),
                    product_price: price,
                    product_unit: "1",
                    purchase_unit: "1",
                    purchase_unit_name: { short_name: "pc" },
                    stock_alert: stockAlert,
                    order_tax: 0,
                    tax_type: "1",
                    in_stock: stock,
                    stock: { warehouse_id: 1, quantity: stock },
                    warehouse: [{ warehouse_id: 1, name: "Main Warehouse", total_quantity: stock }],
                    images: imageUrl ? { thumbUrl: imageUrl, imageUrls: [imageUrl] } : "",
                },
            ],
        },
    };
};

const makeVariableMainProduct = (id = 99) => ({
    id,
    attributes: {
        name: "Chia Seeds",
        code: "CHIA-PARENT",
        product_type: 2,
        product_category_id: 10,
        product_category_name: "Grains",
        brand_id: 1,
        brand_name: "Alpha",
        variations_count: 2,
        warehouse_stock_total: 8,
        min_cost: 1.8,
        max_cost: 3.9,
        min_price: 3.5,
        max_price: 7.0,
        images: { imageUrls: ["/img/chia.jpg"] },
        products: [
            {
                id: 991,
                name: "Chia Seeds",
                code: "CHIA-100",
                product_code: "890444400100",
                product_cost: 1.8,
                product_price: 3.5,
                product_unit: "1",
                purchase_unit: "1",
                purchase_unit_name: { short_name: "pk" },
                order_tax: 0,
                tax_type: "1",
                in_stock: 8,
                stock: { warehouse_id: 1, quantity: 8 },
                warehouse: [{ warehouse_id: 1, name: "Main Warehouse", total_quantity: 8 }],
                variation_product: { variation_name: "Pack", variation_type_name: "100g" },
            },
            {
                id: 992,
                name: "Chia Seeds",
                code: "CHIA-250",
                product_code: "890444400250",
                product_cost: 3.9,
                product_price: 7.0,
                product_unit: "1",
                purchase_unit: "1",
                purchase_unit_name: { short_name: "pk" },
                order_tax: 0,
                tax_type: "1",
                in_stock: 0,
                stock: null,
                warehouse: [],
                variation_product: { variation_name: "Pack", variation_type_name: "250g" },
            },
        ],
    },
});

const createTestStore = ({ isSaving = false } = {}) =>
    createStore(
        combineReducers({
            brands: brandsReducer,
            productCategories: productCategoryReducer,
            purchaseCatalog: purchaseCatalogReducer,
            purchaseProducts: purchaseProductReducer,
            isOptionDisabled: warehouseDisableReducer,
            toasts: toastReducer,
            productUnits: (s = []) => s,
            isSaving: (s = isSaving) => s,
            frontSetting: (s = { value: { currency_symbol: "$" } }) => s,
            allConfigData: (s = { is_currency_right: "false" }) => s,
        }),
        applyMiddleware(thunk)
    );

const renderWithProviders = (ui, store = createTestStore()) =>
    render(
        <Provider store={store}>
            <IntlProvider locale="en" messages={messages}>
                <MemoryRouter>{ui}</MemoryRouter>
            </IntlProvider>
        </Provider>
    );

describe("Purchase Product Catalog — Server-Paginated UX & Integration", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        jest.useRealTimers();
    });

    const mockDefaultApi = ({
        catalogItems = [
            makeSimpleMainProduct(1, "Basmati Rice 5kg", "BR-005", { cost: 11.5, price: 25, stock: 15 }),
            makeSimpleMainProduct(2, "Zero Stock Lentils", "ZL-002", { cost: 4.0, price: 9, stock: 0 }),
            makeVariableMainProduct(99),
        ],
        total = 3,
        lastPage = 1,
        currentPage = 1,
        brandsCount = 12,
    } = {}) => {
        const brandRows = Array.from({ length: brandsCount }, (_, i) => ({
            id: i + 1,
            attributes: { name: `Brand ${i + 1}` },
        }));

        apiConfig.get.mockImplementation((url) => {
            if (url.startsWith("brands")) {
                return Promise.resolve({
                    data: {
                        data: brandRows,
                        meta: { current_page: 1, last_page: 1, per_page: 100, total: brandRows.length },
                    },
                });
            }
            if (url.startsWith("product-categories")) {
                return Promise.resolve({
                    data: {
                        data: [
                            { id: 10, attributes: { name: "Grains", catalog_products_count: 3 } },
                            { id: 20, attributes: { name: "Oils", catalog_products_count: 1 } },
                        ],
                        meta: { current_page: 1, last_page: 1, per_page: 100, total: 2 },
                    },
                });
            }
            if (url.startsWith("main-products/99")) {
                return Promise.resolve({
                    data: { data: makeVariableMainProduct(99) },
                });
            }
            if (url.startsWith("main-products?")) {
                return Promise.resolve({
                    data: {
                        data: catalogItems,
                        meta: {
                            current_page: currentPage,
                            last_page: lastPage,
                            per_page: 24,
                            total,
                        },
                    },
                });
            }
            if (url.startsWith("products/by-barcode")) {
                return Promise.resolve({
                    data: {
                        data: {
                            id: 10,
                            attributes: makeSimpleMainProduct(1, "Basmati Rice 5kg", "BR-005").attributes.products[0],
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: [], meta: { total: 0 } } });
        });
    };

    test("loads page[size]=24 on mount, renders product_cost (never selling price), shows >10 brands, and never calls fetchAllProducts", async () => {
        mockDefaultApi();
        const store = createTestStore();

        renderWithProviders(
            <PurchaseForm
                warehouses={[{ id: 1, name: "Main Warehouse" }]}
                suppliers={[{ id: 5, attributes: { name: "Prime Supplier" } }]}
                addPurchaseData={jest.fn()}
            />,
            store
        );

        await waitFor(() => {
            expect(screen.getByText("Basmati Rice 5kg")).toBeInTheDocument();
        });

        expect(fetchAllProducts).not.toHaveBeenCalled();
        expect(
            apiConfig.get.mock.calls.some(([u]) =>
                u.includes("main-products?purchase_catalog=1") && u.includes("page%5Bsize%5D=24")
            )
        ).toBe(true);

        // Displays purchase cost ($11.50) and NEVER selling price ($25.00)
        expect(screen.getByTestId("purchase-catalog-card-1")).toHaveTextContent("11.50");
        expect(screen.getByTestId("purchase-catalog-card-1")).not.toHaveTextContent("25.00");

        // All 12 brands loaded in dropdown (>10 ceiling)
        const brandSelect = screen.getByLabelText("Filter by brand");
        expect(brandSelect.querySelectorAll("option").length).toBe(13); // All Brands + 12 brands

        // When no warehouse is selected, stock filter is disabled and cards show "Select warehouse" (never global stock)
        expect(screen.getByLabelText("Filter by warehouse stock")).toBeDisabled();
        expect(screen.getByTestId("purchase-card-stock-1")).toHaveTextContent("Select warehouse");
    });

    test("handles restricted cost safely without rendering NaN or undefined", async () => {
        mockDefaultApi({
            catalogItems: [
                makeSimpleMainProduct(5, "Protected Item", "PR-05", { cost: undefined, price: 88, stock: 4 }),
            ],
            total: 1,
        });

        renderWithProviders(
            <PurchaseProductCatalog
                purchaseValue={{ warehouse_id: { value: 1, label: "Main Warehouse" } }}
                updateProducts={[]}
                setUpdateProducts={jest.fn()}
            />
        );

        await waitFor(() => {
            expect(screen.getByText("Protected Item")).toBeInTheDocument();
        });
        const card = screen.getByTestId("purchase-catalog-card-5");
        expect(card).toHaveTextContent("Cost restricted");
        expect(card).not.toHaveTextContent("88");
        expect(card).not.toHaveTextContent("NaN");
    });

    test("supports category selection, debounced search within category, clearing search preserves category, and brand filter", async () => {
        jest.useFakeTimers();
        mockDefaultApi();

        renderWithProviders(
            <PurchaseProductCatalog
                purchaseValue={{ warehouse_id: { value: 1, label: "Main Warehouse" } }}
                updateProducts={[]}
                setUpdateProducts={jest.fn()}
            />
        );

        await waitFor(() => {
            expect(screen.getByTestId("purchase-category-10")).toHaveTextContent("Grains");
        });

        fireEvent.click(screen.getByTestId("purchase-category-10"));
        await waitFor(() => {
            expect(
                apiConfig.get.mock.calls.some(([u]) => u.includes("category_id=10"))
            ).toBe(true);
        });

        const searchInput = screen.getByTestId("purchase-catalog-search-input");
        fireEvent.change(searchInput, { target: { value: "Basmati" } });

        act(() => {
            jest.advanceTimersByTime(350);
        });

        await waitFor(() => {
            expect(
                apiConfig.get.mock.calls.some(
                    ([u]) => u.includes("category_id=10") && u.includes("search=Basmati")
                )
            ).toBe(true);
        });

        // Clear search keeps active category 10
        fireEvent.click(screen.getByLabelText("Clear search"));
        act(() => {
            jest.advanceTimersByTime(350);
        });
        await waitFor(() => {
            const lastCatalogCall = apiConfig.get.mock.calls
                .map(([u]) => u)
                .filter((u) => u.startsWith("main-products?"))
                .pop();
            expect(lastCatalogCall).toContain("category_id=10");
            expect(lastCatalogCall).not.toContain("search=");
        });

        // Brand filter triggers updated query
        fireEvent.change(screen.getByLabelText("Filter by brand"), {
            target: { value: "3" },
        });
        await waitFor(() => {
            expect(
                apiConfig.get.mock.calls.some(([u]) => u.includes("brand_id=3"))
            ).toBe(true);
        });

        // Stock status dropdown switches All Products -> In Stock -> Out of Stock
        const stockSelect = screen.getByLabelText("Filter by warehouse stock");
        expect(stockSelect).not.toBeDisabled();
        fireEvent.change(stockSelect, { target: { value: "in_stock" } });
        await waitFor(() => {
            expect(
                apiConfig.get.mock.calls.some(([u]) => u.includes("stock_status=in_stock"))
            ).toBe(true);
        });
        fireEvent.change(stockSelect, { target: { value: "out_of_stock" } });
        await waitFor(() => {
            expect(
                apiConfig.get.mock.calls.some(([u]) => u.includes("stock_status=out_of_stock"))
            ).toBe(true);
        });

        // Clear Filters restores defaults
        fireEvent.click(screen.getByTestId("purchase-catalog-clear-filters"));
        expect(screen.getByLabelText("Filter by warehouse stock")).toHaveValue("all");
        expect(screen.getByLabelText("Filter by brand")).toHaveValue("0");
    });

    test("supports Load More pagination, empty state reset, error retry, and stale-response protection", async () => {
        const page1Items = Array.from({ length: 24 }, (_, idx) =>
            makeSimpleMainProduct(idx + 1, `Grain Item ${idx + 1}`, `GR-${idx + 1}`)
        );
        const page2Items = [
            makeSimpleMainProduct(25, "Grain Item 25", "GR-25"),
            makeSimpleMainProduct(26, "Grain Item 26", "GR-26"),
        ];

        apiConfig.get.mockImplementation((url) => {
            if (url.startsWith("brands") || url.startsWith("product-categories")) {
                return Promise.resolve({ data: { data: [], meta: { total: 0 } } });
            }
            if (url.includes("page%5Bnumber%5D=2")) {
                return Promise.resolve({
                    data: {
                        data: page2Items,
                        meta: { current_page: 2, last_page: 2, per_page: 24, total: 26 },
                    },
                });
            }
            if (url.includes("search=EmptyCase")) {
                return Promise.resolve({
                    data: { data: [], meta: { current_page: 1, last_page: 1, per_page: 24, total: 0 } },
                });
            }
            if (url.includes("search=ErrCase")) {
                return Promise.reject(new Error("Network error 503"));
            }
            return Promise.resolve({
                data: {
                    data: page1Items,
                    meta: { current_page: 1, last_page: 2, per_page: 24, total: 26 },
                },
            });
        });

        renderWithProviders(
            <PurchaseProductCatalog
                purchaseValue={{ warehouse_id: { value: 1, label: "Main" } }}
                updateProducts={[]}
                setUpdateProducts={jest.fn()}
            />
        );

        await waitFor(() => {
            expect(screen.getByText("Showing 24 of 26 products")).toBeInTheDocument();
        });

        await waitFor(() => {
            expect(screen.getByTestId("purchase-catalog-load-more")).toBeInTheDocument();
        });
        fireEvent.click(screen.getByTestId("purchase-catalog-load-more"));
        await waitFor(() => {
            expect(screen.getByText("Grain Item 25")).toBeInTheDocument();
            expect(screen.getByText("Showing 26 of 26 products")).toBeInTheDocument();
        });

        // Empty state + Reset Filters
        jest.useFakeTimers();
        const searchEl = screen.getByTestId("purchase-catalog-search-input");
        fireEvent.change(searchEl, { target: { value: "EmptyCase" } });
        act(() => jest.advanceTimersByTime(310));
        jest.useRealTimers();
        expect(await screen.findByText("No matching products found.")).toBeInTheDocument();
        fireEvent.click(screen.getByText("Reset Filters"));
        expect(await screen.findByText("Grain Item 1")).toBeInTheDocument();

        // API error + Retry
        jest.useFakeTimers();
        fireEvent.change(screen.getByTestId("purchase-catalog-search-input"), { target: { value: "ErrCase" } });
        act(() => jest.advanceTimersByTime(310));
        jest.useRealTimers();
        expect(await screen.findByText("Network error 503")).toBeInTheDocument();
        fireEvent.click(screen.getByText("Retry"));
        await waitFor(() => {
            expect(apiConfig.get.mock.calls.filter(([u]) => u.includes("search=ErrCase")).length).toBeGreaterThanOrEqual(2);
        });

        // Stale-response protection: verify out-of-order first promise does not overwrite newer query
        let resolveSlow;
        let resolveFast;
        apiConfig.get.mockImplementation((url) => {
            if (url.includes("search=slow")) {
                return new Promise((r) => {
                    resolveSlow = r;
                });
            }
            if (url.includes("search=fast")) {
                return new Promise((r) => {
                    resolveFast = r;
                });
            }
            return Promise.resolve({ data: { data: [], meta: { total: 0 } } });
        });

        jest.useFakeTimers();
        const searchInput = screen.getByTestId("purchase-catalog-search-input");
        fireEvent.change(searchInput, { target: { value: "slow" } });
        act(() => jest.advanceTimersByTime(310));
        fireEvent.change(searchInput, { target: { value: "fast" } });
        act(() => jest.advanceTimersByTime(310));
        jest.useRealTimers();

        await act(async () => {
            resolveFast({
                data: {
                    data: [makeSimpleMainProduct(77, "Fast Fresh Match", "FF-77")],
                    meta: { current_page: 1, last_page: 1, per_page: 24, total: 1 },
                },
            });
        });
        expect(screen.getByText("Fast Fresh Match")).toBeInTheDocument();

        await act(async () => {
            resolveSlow({
                data: {
                    data: [makeSimpleMainProduct(88, "Stale Old Result", "ST-88")],
                    meta: { current_page: 1, last_page: 1, per_page: 24, total: 1 },
                },
            });
        });
        expect(screen.getByText("Fast Fresh Match")).toBeInTheDocument();
        expect(screen.queryByText("Stale Old Result")).not.toBeInTheDocument();
    });

    test("Quick Add adds simple product, increments duplicate clicks, and preserves Order Items calculations", async () => {
        mockDefaultApi();
        const store = createTestStore();

        renderWithProviders(
            <PurchaseForm
                warehouses={[{ id: 1, name: "Main Warehouse" }]}
                suppliers={[{ id: 5, attributes: { name: "Prime Supplier" } }]}
                addPurchaseData={jest.fn()}
            />,
            store
        );

        fireEvent.change(screen.getByLabelText("Warehouse"), {
            target: { value: "1" },
        });

        await waitFor(() => {
            expect(screen.getByTestId("purchase-catalog-add-1")).toBeInTheDocument();
        });

        // Quick Add Basmati Rice (simple child product_id 10, cost 11.50)
        fireEvent.click(screen.getByTestId("purchase-catalog-add-1"));
        expect(await screen.findByText(/In Order \(1\)/i)).toBeInTheDocument();

        // Click again increments qty to 2 rather than creating duplicate row
        fireEvent.click(screen.getByTestId("purchase-catalog-add-1"));
        expect(await screen.findByText(/In Order \(2\)/i)).toBeInTheDocument();

        // Zero-stock product is also selectable
        fireEvent.click(screen.getByTestId("purchase-catalog-add-2"));
        expect(await screen.findByTestId("purchase-catalog-add-2")).toHaveTextContent(
            "In Order (1)"
        );

        // Supplier selection does NOT hide any catalog items
        fireEvent.change(screen.getByLabelText(/Supplier/i), {
            target: { value: "5" },
        });
        expect(screen.getByTestId("purchase-catalog-card-1")).toHaveTextContent("Basmati Rice 5kg");
        expect(screen.getByTestId("purchase-catalog-card-2")).toHaveTextContent("Zero Stock Lentils");
    });

    test("variable product opens Variation Modal on demand and adds exact child product_id + barcode fast-add", async () => {
        mockDefaultApi();
        const setUpdateProducts = jest.fn();

        renderWithProviders(
            <PurchaseProductCatalog
                purchaseValue={{ warehouse_id: { value: 1, label: "Main Warehouse" } }}
                updateProducts={[]}
                setUpdateProducts={setUpdateProducts}
            />
        );

        await waitFor(() => {
            expect(screen.getByTestId("purchase-catalog-add-99")).toHaveTextContent(
                "Select Variation"
            );
        });

        // Clicking variable product opens modal and calls GET main-products/99
        fireEvent.click(screen.getByTestId("purchase-catalog-add-99"));
        await waitFor(() => {
            expect(screen.getByTestId("select-variation-btn-992")).toBeInTheDocument();
        });
        expect(
            apiConfig.get.mock.calls.some(([u]) =>
                u.includes("main-products/99?purchase_catalog=1")
            )
        ).toBe(true);

        // Selecting 250g variation passes child id 992, SKU CHIA-250, cost 3.90, and renders child stock "Stock: 0" vs "Stock: 8"
        expect(screen.getByTestId("variation-row-991")).toHaveTextContent("Stock: 8");
        expect(screen.getByTestId("variation-row-992")).toHaveTextContent("Stock: 0");
        fireEvent.click(screen.getByTestId("select-variation-btn-992"));
        expect(setUpdateProducts).toHaveBeenCalledTimes(1);
        const addedRows = setUpdateProducts.mock.calls[0][0];
        expect(addedRows).toHaveLength(1);
        expect(addedRows[0].product_id).toBe(992);
        expect(addedRows[0].code).toBe("CHIA-250");
        expect(addedRows[0].product_cost).toBe(3.9);
        expect(addedRows[0].name).toContain("Chia Seeds");
        expect(addedRows[0].name).toContain("250g");

        // Barcode / SKU Fast-Add via Enter triggers products/by-barcode
        const searchInput = screen.getByTestId("purchase-catalog-search-input");
        fireEvent.change(searchInput, { target: { value: "BAR-BR-005" } });
        fireEvent.keyDown(searchInput, { key: "Enter", code: "Enter" });

        await waitFor(() => {
            expect(
                apiConfig.get.mock.calls.some(([u]) =>
                    u.includes("products/by-barcode?barcode=BAR-BR-005&warehouse_id=1")
                )
            ).toBe(true);
        });
    });

    test("Purchase Edit compatibility retains existing edit items and allows adding additional items cleanly", async () => {
        mockDefaultApi();
        const existingItems = editPrepareArray(
            [
                {
                    id: 501,
                    product_id: 10,
                    name: "Basmati Rice 5kg",
                    product_cost: 11.5,
                    tax_type: 1,
                    tax_value: 0,
                    tax_amount: 0,
                    discount_type: 2,
                    discount_value: 0,
                    discount_amount: 0,
                    purchase_unit: { id: 1, short_name: "pc" },
                    quantity: 3,
                    sub_total: 34.5,
                    product: {
                        code: "BR-005",
                        product_unit: 1,
                        stock_alert: 5,
                        stocks: [{ warehouse_id: 1, quantity: 15 }],
                    },
                },
            ],
            1
        );

        renderWithProviders(
            <PurchaseForm
                id="77"
                warehouses={[{ id: 1, name: "Main Warehouse" }]}
                suppliers={[{ id: 5, attributes: { name: "Prime Supplier" } }]}
                singlePurchase={{
                    date: "2026-12-24",
                    warehouse_id: { value: 1, label: "Main Warehouse" },
                    supplier_id: { value: 5, label: "Prime Supplier" },
                    tax_rate: 0,
                    tax_amount: 0,
                    discount: 0,
                    shipping: 0,
                    grand_total: 34.5,
                    notes: "",
                    purchase_items: existingItems,
                }}
                editPurchase={jest.fn()}
                addPurchaseData={jest.fn()}
            />
        );

        await waitFor(() => {
            expect(screen.getByTestId("purchase-catalog-add-2")).toBeInTheDocument();
        });
        expect(screen.getByTestId("purchase-catalog-add-1")).toHaveTextContent(
            "In Order (3)"
        );
        expect(screen.getByTestId("purchase-order-item-10")).toBeInTheDocument();
        expect(screen.getByTestId("purchase-order-items-count")).toHaveTextContent("1 item");
        expect(screen.getByTestId("purchase-grand-total")).toHaveTextContent("34.50");
    });

    test("60/40 workspace layout, sort/type/list-view controls, square placeholder, stock badges, card qty stepper, save & duplicate-submit protection", async () => {
        mockDefaultApi({
            catalogItems: [
                makeSimpleMainProduct(10, "In Stock Rice", "ISR-10", { cost: 10, stock: 25, stockAlert: 5 }),
                makeSimpleMainProduct(11, "Low Stock Sugar", "LSS-11", { cost: 5, stock: 3, stockAlert: 5 }),
                makeSimpleMainProduct(12, "No Image Oil", "NIO-12", { cost: 8, stock: 0, stockAlert: 5, image: "" }),
            ],
            total: 3,
        });

        const addPurchaseData = jest.fn();
        const store = createTestStore({ isSaving: false });

        renderWithProviders(
            <PurchaseForm
                warehouses={[{ id: 1, name: "Main Warehouse" }]}
                suppliers={[{ id: 5, attributes: { name: "Prime Supplier" } }]}
                addPurchaseData={addPurchaseData}
            />,
            store
        );

        const workspace = screen.getByTestId("purchase-workspace");
        const catalog = screen.getByTestId("purchase-product-catalog");
        const rightColumn = screen.getByTestId("purchase-right-column");
        const infoCard = screen.getByTestId("purchase-info-card");
        const orderPanel = screen.getByTestId("purchase-order-panel");

        // Verify left column = Product Catalog, right column = Purchase Information directly above Purchase Order
        expect(Array.from(workspace.children)).toEqual([catalog, rightColumn]);
        expect(Array.from(rightColumn.children)).toEqual([infoCard, orderPanel]);
        expect(catalog.contains(infoCard)).toBe(false);
        expect(infoCard).toHaveTextContent("Purchase Information");

        // Wait for cards + verify square image containers & stock state indicators before warehouse selection
        await waitFor(() => {
            expect(screen.getByTestId("purchase-catalog-card-10")).toBeInTheDocument();
        });
        expect(screen.getByTestId("purchase-product-image-10")).toHaveClass("purchase-product-image");
        expect(screen.getByTestId("purchase-image-placeholder")).toBeInTheDocument();
        expect(screen.getByTestId("purchase-catalog-card-10")).toHaveTextContent("Select warehouse");

        // Select Warehouse + Supplier
        fireEvent.change(screen.getByLabelText("Warehouse"), { target: { value: "1" } });
        fireEvent.change(screen.getByLabelText("Supplier"), { target: { value: "5" } });

        await waitFor(() => {
            expect(screen.getByTestId("purchase-card-stock-10")).toHaveTextContent("Stock: 25");
            expect(screen.getByTestId("purchase-card-stock-11")).toHaveTextContent("Stock: 3 (Low)");
            expect(screen.getByTestId("purchase-card-stock-12")).toHaveTextContent("Stock: 0");
        });

        // Test List View toggle, Product Type filter, and Sort dropdown
        fireEvent.click(screen.getByTestId("catalog-view-list"));
        expect(screen.getByTestId("purchase-catalog-grid")).toHaveClass("is-list-view");
        expect(screen.getByTestId("purchase-catalog-card-10")).toHaveClass("is-list-card");

        fireEvent.change(screen.getByLabelText("Filter by product type"), { target: { value: "2" } });
        fireEvent.change(screen.getByLabelText("Sort catalog"), { target: { value: "name" } });
        await waitFor(() => {
            expect(
                apiConfig.get.mock.calls.some(([u]) => u.includes("product_type=2") && u.includes("sort=name"))
            ).toBe(true);
        });

        // Increase card quantity stepper for In Stock Rice to 3 and click + Add
        fireEvent.click(screen.getByLabelText("Increase quantity for In Stock Rice"));
        fireEvent.click(screen.getByLabelText("Increase quantity for In Stock Rice"));
        fireEvent.click(screen.getByTestId("purchase-catalog-add-10"));

        await waitFor(() => {
            expect(screen.getByTestId("purchase-order-item-100")).toBeInTheDocument();
            expect(screen.getByTestId("purchase-grand-total")).toHaveTextContent("30.00");
        });

        // Order tax / discount / shipping update Financial Summary live
        fireEvent.change(screen.getByLabelText("Shipping Cost"), { target: { value: "5" } });
        expect(screen.getByTestId("purchase-grand-total")).toHaveTextContent("35.00");

        // Save Purchase invokes addPurchaseData with correct total & items
        fireEvent.click(screen.getByRole("button", { name: /Save/i }));
        expect(addPurchaseData).toHaveBeenCalledTimes(1);
        expect(addPurchaseData.mock.calls[0][0].grand_total).toBe("35.00");
        expect(addPurchaseData.mock.calls[0][0].purchase_items[0].quantity).toBe(3);

        // Removing order item clears order back to empty state
        fireEvent.click(screen.getByTestId("purchase-order-remove-100"));
        expect(await screen.findByTestId("purchase-order-empty")).toBeInTheDocument();

        // Verify duplicate-submit lock disables Save button when isSaving === true
        const lockedStore = createTestStore({ isSaving: true });
        renderWithProviders(
            <PurchaseForm
                warehouses={[{ id: 1, name: "Main Warehouse" }]}
                suppliers={[{ id: 5, attributes: { name: "Prime Supplier" } }]}
                addPurchaseData={jest.fn()}
            />,
            lockedStore
        );
        const saveButtons = screen.getAllByRole("button", { name: /Saving|Save/i });
        expect(saveButtons[saveButtons.length - 1]).toBeDisabled();
    });

    test("fetchAllBrands uses bounded pagination to load >10 brands without page[size]=0 truncation", async () => {
        const twelveBrands = Array.from({ length: 12 }, (_, idx) => ({
            id: idx + 1,
            attributes: { name: `Brand ${idx + 1}` },
        }));

        apiConfig.get.mockResolvedValueOnce({
            data: {
                data: twelveBrands,
                meta: { current_page: 1, last_page: 1, per_page: 100, total: 12 },
            },
        });

        const store = createTestStore();
        await store.dispatch(fetchAllBrands());

        expect(apiConfig.get).toHaveBeenCalledWith(
            "brands?page[size]=100&page[number]=1"
        );
        expect(store.getState().brands).toHaveLength(12);
    });
});
