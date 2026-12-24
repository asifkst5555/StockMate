import React from "react";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { applyMiddleware, combineReducers, createStore } from "redux";
import thunk from "redux-thunk";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";

import apiConfig from "../config/apiConfig";
import apiConfigWthFormData from "../config/apiConfigWthFormData";
import productReducer from "../store/reducers/productReducers";
import posAllProductReducer from "../store/reducers/pos/posAllProductReducres";
import purchaseCatalogReducer from "../store/reducers/purchaseCatalogReducer";
import {
    fetchAllProducts,
    fetchProductsByWarehouse,
} from "../store/action/productAction";
import {
    fetchBrandClickable,
    posAllProduct,
    posAllProductAction,
} from "../store/action/pos/posAllProductAction";
import PurchaseForm from "../components/purchase/PurchaseForm";
import SalesForm from "../components/sales/SalesForm";
import PurchaseReturnForm from "../components/purchaseReturn/PurchaseReturnForm";
import SaleReturnForm from "../components/saleReturn/SaleReturnForm";
import QuotationForm from "../components/quotations/QuotationForm";
import TransferForm from "../components/transfers/TransferForm";
import AdjustmentForm from "../components/adjustments/AdjustmentForm";
import PrintBarcode from "../components/printBarcode/PrintBarcode";
import { constants, productActionType, toastType } from "../constants";
import { searchPurchaseProduct } from "../store/action/purchaseProductAction";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(() => Promise.resolve({ data: { data: [], meta: { total: 0 } } })),
    post: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    put: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    patch: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    delete: jest.fn(() => Promise.resolve({ data: { data: {} } })),
}));

jest.mock("../config/apiConfigWthFormData", () => ({
    get: jest.fn(() =>
        Promise.resolve({
            data: {
                data: [],
                meta: { current_page: 1, last_page: 1, per_page: 100, total: 0 },
            },
        })
    ),
    post: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    put: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    patch: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    delete: jest.fn(() => Promise.resolve({ data: { data: {} } })),
}));

jest.mock("../store/action/warehouseAction", () => ({
    fetchAllWarehouses: () => ({ type: "MOCK_FETCH_ALL_WAREHOUSES" }),
}));

jest.mock("../store/action/purchaseProductAction", () => ({
    searchPurchaseProduct: jest.fn(() => ({
        type: "MOCK_SEARCH_PURCHASE_PRODUCT",
    })),
}));

jest.mock("../shared/select/reactSelect", () => {
    return function MockReactSelect(props) {
        const options = props.multiLanguageOption || props.data || [];
        const label = props.title || props.name || "select";
        return (
            <div>
                <label htmlFor={`select-${label}`}>{label}</label>
                <select
                    id={`select-${label}`}
                    aria-label={label}
                    defaultValue=""
                    onChange={(event) => {
                        const matched = options.find(
                            (option) =>
                                String(option.id ?? option.value) === event.target.value
                        );
                        if (matched && typeof props.onChange === "function") {
                            props.onChange({
                                value: matched.id ?? matched.value,
                                label:
                                    matched.name ??
                                    matched.attributes?.name ??
                                    matched.label,
                            });
                        }
                    }}
                >
                    <option value="">Select</option>
                    {options.map((option) => (
                        <option
                            key={option.id ?? option.value}
                            value={option.id ?? option.value}
                        >
                            {option.name ??
                                option.attributes?.name ??
                                option.label}
                        </option>
                    ))}
                </select>
            </div>
        );
    };
});

jest.mock("../shared/datepicker/ReactDatePicker", () => {
    return function MockReactDatePicker() {
        return <input data-testid="mock-datepicker" readOnly />;
    };
});

jest.mock("../shared/components/modelFooter", () => () => null);
jest.mock("../shared/components/purchase/PurchaseTable", () => () => null);
jest.mock("../shared/components/sales/ProductRowTable", () => () => null);
jest.mock("../shared/components/adjustments/AdjustmentRowTable", () => () => null);
jest.mock("../shared/components/transfers/TransfersTable", () => () => null);
jest.mock("../components/sales/ProductMainCalculation", () => () => null);
jest.mock("../components/quotations/ProductMainCalculation", () => () => null);
// The forms are tested with a lightweight ProductSearch probe; the separate
// ProductSearch suite below uses the real component.
jest.mock("../shared/components/product-cart/search/ProductSearch", () => {
    return function MockProductSearch(props) {
        return (
            <div data-testid="product-search-props">
                {Array.isArray(props.products) ? props.products.length : -1}
            </div>
        );
    };
});
const ActualProductSearch = jest.requireActual(
    "../shared/components/product-cart/search/ProductSearch"
).default;
jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div>{children}</div>
));
jest.mock("../shared/components/loaders/TopProgressBar", () => () => null);
jest.mock("../shared/tab-title/TabTitle", () => () => null);
jest.mock("../components/printBarcode/PrintTable", () => () => null);
jest.mock("../components/printBarcode/BarcodeShow", () => () => null);
jest.mock("../components/printBarcode/PrintButton", () => () => null);
jest.mock("react-to-print", () => ({ useReactToPrint: () => jest.fn() }));

jest.mock("../shared/sharedMethod", () => {
    const actual = jest.requireActual("../shared/sharedMethod");
    return {
        ...actual,
        getFormattedMessage: (key) => key,
        placeholderText: (key) => key,
        getFormattedOptions: (options) => options || [],
        currencySymbolHandling: (_config, symbol, amount) =>
            `${symbol || "$"}${amount}`,
    };
});

// ProductSearch uses ReactSearchAutocomplete's local Fuse index. This mock
// mirrors the Fuse keys used by the component so module tests can verify that
// variation rows outside the first page are searchable and selectable.
jest.mock("react-search-autocomplete", () => ({
    ReactSearchAutocomplete: function MockReactSearchAutocomplete(props) {
        const query = String(props.inputSearchString || "").toLowerCase();
        const filtered = (props.items || []).filter((item) => {
            if (!query) {
                return true;
            }
            return [
                item.name,
                item.variation_name,
                item.code,
                item.product_code,
            ].some((value) =>
                String(value || "")
                    .toLowerCase()
                    .includes(query)
            );
        });
        return (
            <div>
                <input
                    data-testid="product-search-input"
                    value={props.inputSearchString || ""}
                    onChange={(event) => props.onSearch?.(event.target.value)}
                />
                <button
                    type="button"
                    data-testid="product-search-select-first"
                    onClick={() => props.onSelect?.(filtered[0])}
                >
                    Select first
                </button>
                <ul data-testid="product-search-items">
                    {(props.items || []).map((item) => (
                        <li key={item.id} data-code={item.code}>
                            {item.name}|{item.variation_name}|{item.code}|
                            {item.product_code}
                        </li>
                    ))}
                </ul>
            </div>
        );
    },
}));

const WAREHOUSE_ID = 21;
const warehouses = [
    { id: WAREHOUSE_ID, attributes: { name: "Main Warehouse", pos_enabled: true } },
    { id: 22, attributes: { name: "Branch Warehouse", pos_enabled: true } },
];
const suppliers = [{ id: 1, attributes: { name: "Supplier One" } }];
const customers = [{ id: 2, attributes: { name: "Customer One" } }];
const frontSetting = { value: { currency_symbol: "$" } };
const allConfigData = { is_currency_right: "false", permissions: [] };

const makeProduct = (id, overrides = {}) => {
    const {
        name = `Product ${id}`,
        code = `SKU-${id}`,
        productCode = `PC-${id}`,
        variationTypeName = "",
        quantity = 10,
        warehouseId = WAREHOUSE_ID,
        isActive = true,
        ...rest
    } = overrides;
    const attributes = {
        name,
        code,
        product_code: productCode,
        main_product_id: null,
        product_cost: 60,
        product_price: 80,
        showroom_price: 75,
        wholesale_price: 70,
        product_unit: 1,
        sale_unit: 1,
        purchase_unit: 1,
        tax_type: 1,
        order_tax: 0,
        stock_alert: 5,
        quantity_limit: null,
        is_active: isActive,
        stock: { quantity, warehouse_id: warehouseId },
        in_warehouse_stock: [
            {
                warehouse_id: warehouseId,
                total_quantity: quantity,
                name: "Main Warehouse",
            },
        ],
        warehouse: [
            {
                warehouse_id: warehouseId,
                total_quantity: quantity,
                name: "Main Warehouse",
            },
        ],
        images: { imageUrls: [] },
        ...(variationTypeName
            ? {
                  variation_product: {
                      variation_name: "Pack Size",
                      variation_type_name: variationTypeName,
                  },
              }
            : {}),
        ...(rest.attributes || {}),
    };
    return { id, attributes };
};

// 105 unique products across two pages. Page 2 overlaps the last id of page 1
// and contains the চিয়া সিড variations outside page 1 (>100 rows).
const page1Products = Array.from({ length: 100 }, (_, index) =>
    makeProduct(205 - index, {
        quantity: index === 0 ? 0 : 10,
        warehouseId: index === 0 ? 22 : WAREHOUSE_ID,
    })
);
const chia100 = makeProduct(102, {
    name: "চিয়া সিড",
    code: "HAF-0079",
    productCode: "880079",
    variationTypeName: "১০০ গ্রাম",
    quantity: 14,
});
const chia250 = makeProduct(101, {
    name: "চিয়া সিড",
    code: "HAF-0080",
    productCode: "880080",
    variationTypeName: "২৫০ গ্রাম",
    quantity: 7,
});
// Archived rows are filtered by the backend lifecycle filter; the mock
// response mirrors that contract and never includes archived products.
const page2Products = [
    makeProduct(106),
    makeProduct(105, { quantity: 3 }),
    makeProduct(104),
    makeProduct(103),
    chia100,
    chia250,
];

const pageResponse = (items, number, total = 105) => ({
    data: {
        data: items,
        meta: {
            current_page: number,
            last_page: 2,
            per_page: 100,
            total,
            from: number === 1 ? 1 : 101,
            to: number === 1 ? 100 : total,
        },
    },
});

const catalogGet = (url) => {
    if (url.includes("page[number]=2")) {
        return Promise.resolve(pageResponse(page2Products, 2));
    }
    return Promise.resolve(pageResponse(page1Products, 1));
};

const mockFullCatalogApi = () => {
    apiConfigWthFormData.get.mockImplementation(catalogGet);
    apiConfig.get.mockImplementation(catalogGet);
};

const makeStore = (overrides = {}) => {
    const rootReducer = combineReducers({
        products: productReducer,
        posAllProducts: posAllProductReducer,
        purchaseCatalog: purchaseCatalogReducer,
        brands: (state = []) => state,
        isLoading: (state = false, action) =>
            action.type === constants.IS_LOADING ? action.payload : state,
        purchaseProducts: (state = []) => state,
        frontSetting: (state = frontSetting) => state,
        allConfigData: (state = allConfigData) => state,
        printQuantity: (state = 1) => state,
        warehouses: (state = warehouses) => state,
        toasts: (state = [], action) =>
            action.type === "ADD_TOAST" ? [...state, action] : state,
    });
    return createStore(rootReducer, overrides, applyMiddleware(thunk));
};

const renderForm = (Component, props = {}) => {
    const store = makeStore();
    const utils = render(
        <Provider store={store}>
            <MemoryRouter>
                <IntlProvider locale="en" messages={{}} onError={() => {}}>
                    <Component {...props} />
                </IntlProvider>
            </MemoryRouter>
        </Provider>
    );
    return { store, ...utils };
};

const waitForCatalog = async (store) => {
    await waitFor(() => {
        expect(store.getState().products).toHaveLength(105);
    });
};

describe("Safe paginated product loader integration — catalog actions", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        mockFullCatalogApi();
    });

    test("fetchAllProducts aggregates >100 products, keeps order, deduplicates boundary rows and includes variations", async () => {
        const store = makeStore();

        await store.dispatch(fetchAllProducts());

        const products = store.getState().products;
        expect(products).toHaveLength(105);
        expect(new Set(products.map((product) => product.id)).size).toBe(105);
        expect(products.slice(0, 100).map((product) => product.id)).toEqual(
            page1Products.map((product) => product.id)
        );
        expect(products.slice(100).map((product) => product.id)).toEqual([
            105, 104, 103, 102, 101,
        ]);
        expect(products.find((product) => product.id === 102)).toEqual(chia100);
        expect(
            products.find((product) => product.id === 102).attributes
                .variation_product.variation_type_name
        ).toBe("১০০ গ্রাম");
        expect(
            products.find((product) => product.id === 102).attributes.warehouse
        ).toEqual(chia100.attributes.warehouse);
        expect(products.some((product) => product.id === 100)).toBe(false);

        expect(apiConfigWthFormData.get).toHaveBeenCalledTimes(2);
        expect(apiConfigWthFormData.get).toHaveBeenNthCalledWith(
            1,
            "products?page[size]=100&page[number]=1"
        );
        expect(apiConfigWthFormData.get).toHaveBeenNthCalledWith(
            2,
            "products?page[size]=100&page[number]=2"
        );
    });

    test("fetchProductsByWarehouse preserves warehouse_id on every page and keeps warehouse stock/order", async () => {
        const store = makeStore();

        await store.dispatch(fetchProductsByWarehouse(WAREHOUSE_ID));

        await waitForCatalog(store);
        expect(apiConfigWthFormData.get).toHaveBeenNthCalledWith(
            1,
            "products?page[size]=100&page[number]=1&warehouse_id=21"
        );
        expect(apiConfigWthFormData.get).toHaveBeenNthCalledWith(
            2,
            "products?page[size]=100&page[number]=2&warehouse_id=21"
        );
        const zeroStockRow = store
            .getState()
            .products.find((product) => product.id === 205);
        expect(zeroStockRow.attributes.stock).toEqual({
            quantity: 0,
            warehouse_id: 22,
        });
        const variation = store
            .getState()
            .products.find((product) => product.id === 102);
        expect(variation.attributes.stock.quantity).toBe(14);
        expect(variation.attributes.stock.warehouse_id).toBe(WAREHOUSE_ID);
    });

    test("later page failure keeps the previous catalog and dispatches an error toast", async () => {
        const store = makeStore();
        store.dispatch({
            type: productActionType.FETCH_ALL_PRODUCTS,
            payload: [makeProduct(999)],
        });
        apiConfigWthFormData.get.mockImplementation((url) => {
            if (url.includes("page[number]=1")) {
                return Promise.resolve(pageResponse(page1Products, 1));
            }
            return Promise.reject({
                response: { data: { message: "Page 2 unavailable" } },
            });
        });

        await store.dispatch(fetchAllProducts());

        expect(store.getState().products.map((product) => product.id)).toEqual([
            999,
        ]);
        const toastAction = store.getState().toasts[0];
        expect(toastAction).toBeDefined();
        expect(toastAction.payload.text).toBe("Page 2 unavailable");
        expect(toastAction.payload.type).toBe(toastType.ERROR);
    });

    test("stale warehouse response is discarded when warehouse changes mid-flight", async () => {
        let resolveWarehouseOne;
        const slowWarehouseOne = new Promise((resolve) => {
            resolveWarehouseOne = resolve;
        });
        const warehouseTwoProduct = makeProduct(900, {
            name: "Warehouse Two Only",
            warehouseId: 22,
        });

        apiConfigWthFormData.get.mockImplementation((url) => {
            if (url.includes("warehouse_id=21")) {
                return slowWarehouseOne;
            }
            return Promise.resolve({
                data: {
                    data: [warehouseTwoProduct],
                    meta: {
                        current_page: 1,
                        last_page: 1,
                        per_page: 100,
                        total: 1,
                    },
                },
            });
        });

        const store = makeStore();
        const first = store.dispatch(fetchProductsByWarehouse(21));
        const second = store.dispatch(fetchProductsByWarehouse(22));

        await second;
        expect(store.getState().products.map((product) => product.id)).toEqual([
            900,
        ]);

        resolveWarehouseOne(pageResponse(page1Products, 1));
        await first;

        expect(store.getState().products.map((product) => product.id)).toEqual([
            900,
        ]);
    });

    test("legacy POS full-catalog actions use bounded pages and preserve loading/warehouse contracts", async () => {
        const loadingActions = [];
        const toastActions = [];
        const legacyDispatch = (action) => {
            if (action?.type === constants.IS_LOADING) {
                loadingActions.push(action.payload);
            }
            if (action?.type?.includes("TOAST")) {
                toastActions.push(action);
            }
            return action;
        };

        const products = await posAllProduct(21, true)(legacyDispatch);
        expect(products).toHaveLength(105);
        expect(loadingActions).toEqual([true, false]);
        expect(apiConfig.get).toHaveBeenCalledWith(
            "products?page[size]=100&page[number]=1&warehouse_id=21"
        );
        expect(apiConfig.get).toHaveBeenCalledWith(
            "products?page[size]=100&page[number]=2&warehouse_id=21"
        );

        loadingActions.length = 0;
        const all = await posAllProductAction()(legacyDispatch);
        expect(all).toHaveLength(105);
        expect(loadingActions).toEqual([]);
        expect(toastActions).toEqual([]);
    });

    test("concurrent identical fetchAllProducts calls share one request sequence", async () => {
        let resolvePageOne;
        const pageOnePromise = new Promise((resolve) => {
            resolvePageOne = resolve;
        });
        apiConfigWthFormData.get.mockImplementation((url) => {
            if (url.includes("page[number]=1")) {
                return pageOnePromise;
            }
            return Promise.resolve(pageResponse(page2Products, 2));
        });

        const store = makeStore();
        const first = store.dispatch(fetchAllProducts());
        const second = store.dispatch(fetchAllProducts());

        expect(apiConfigWthFormData.get).toHaveBeenCalledTimes(1);

        resolvePageOne(pageResponse(page1Products, 1));
        await Promise.all([first, second]);

        expect(apiConfigWthFormData.get).toHaveBeenCalledTimes(2);
        expect(store.getState().products).toHaveLength(105);
    });
});

describe("Affected forms load the complete catalog", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        mockFullCatalogApi();
    });

    test("PurchaseForm uses isolated PurchaseProductCatalog (page[size]=24) without full-catalog fetchAllProducts", async () => {
        renderForm(PurchaseForm, {
            warehouses,
            suppliers,
            paymentMethods: [],
        });

        await waitFor(() => {
            expect(
                apiConfig.get.mock.calls.some(([url]) => {
                    const decoded = decodeURIComponent(url);
                    return (
                        decoded.includes("main-products?") &&
                        decoded.includes("purchase_catalog=1") &&
                        decoded.includes("page[size]=24")
                    );
                })
            ).toBe(true);
        });

        fireEvent.change(screen.getByLabelText("warehouse.title"), {
            target: { value: String(WAREHOUSE_ID) },
        });

        await waitFor(() => {
            expect(
                apiConfig.get.mock.calls.some(([url]) => {
                    const decoded = decodeURIComponent(url);
                    return (
                        decoded.includes("main-products?") &&
                        decoded.includes("page[size]=24") &&
                        decoded.includes(`warehouse_id=${WAREHOUSE_ID}`)
                    );
                })
            ).toBe(true);
        });

        expect(apiConfigWthFormData.get).not.toHaveBeenCalled();
    });

    test.each([
        [
            "SalesForm",
            SalesForm,
            { warehouses, customers, paymentMethods: [] },
            "warehouse.title",
            WAREHOUSE_ID,
        ],
        [
            "PurchaseReturnForm",
            PurchaseReturnForm,
            { warehouses, suppliers },
            "warehouse.title",
            WAREHOUSE_ID,
        ],
        [
            "QuotationForm",
            QuotationForm,
            { warehouses, customers },
            "warehouse.title",
            WAREHOUSE_ID,
        ],
        [
            "TransferForm",
            TransferForm,
            { warehouses },
            "transfer.from-warehouse.title",
            WAREHOUSE_ID,
        ],
        [
            "AdjustmentForm",
            AdjustmentForm,
            { warehouses },
            "warehouse.title",
            WAREHOUSE_ID,
        ],
    ])(
        "%s fetches all pages for the selected warehouse",
        async (_name, Component, props, warehouseLabel, warehouseId) => {
            const { store } = renderForm(Component, props);

            fireEvent.change(screen.getByLabelText(warehouseLabel), {
                target: { value: String(warehouseId) },
            });

            await waitForCatalog(store);
            expect(await screen.findByTestId("product-search-props")).toHaveTextContent(
                "105"
            );
            expect(apiConfigWthFormData.get).toHaveBeenCalledTimes(2);
            apiConfigWthFormData.get.mock.calls.forEach(([url], index) => {
                expect(url).toContain(`page[size]=100`);
                expect(url).toContain(`page[number]=${index + 1}`);
                expect(url).toContain(`warehouse_id=${warehouseId}`);
            });
            expect(
                store.getState().products.some((product) => product.id === 102)
            ).toBe(true);
        }
    );

    test("SaleReturnForm loads the full warehouse catalog for an existing sale return", async () => {
        const { store } = renderForm(SaleReturnForm, {
            singleSale: {
                date: "2026-12-20",
                customer_id: 2,
                warehouse_id: { value: WAREHOUSE_ID, label: "Main Warehouse" },
                tax_rate: 0,
                tax_amount: 0,
                discount: 0,
                shipping: 0,
                grand_total: 0,
                status_id: 1,
                note: "",
                sale_id: 5,
                sale_reference: "SALE-5",
                sale_items: [],
            },
            isEdit: true,
        });

        await waitForCatalog(store);
        expect(apiConfigWthFormData.get).toHaveBeenCalledWith(
            "products?page[size]=100&page[number]=1&warehouse_id=21"
        );
        expect(apiConfigWthFormData.get).toHaveBeenCalledWith(
            "products?page[size]=100&page[number]=2&warehouse_id=21"
        );
    });

    test("PrintBarcode loads all pages for the selected warehouse", async () => {
        const { store } = renderForm(PrintBarcode);

        fireEvent.change(screen.getByLabelText("warehouse.title"), {
            target: { value: String(WAREHOUSE_ID) },
        });

        await waitForCatalog(store);
        expect(apiConfigWthFormData.get).toHaveBeenCalledTimes(2);
        apiConfigWthFormData.get.mock.calls.forEach(([url], index) => {
            expect(url).toContain(`page[size]=100`);
            expect(url).toContain(`page[number]=${index + 1}`);
            expect(url).toContain("warehouse_id=21");
        });
        expect(
            store.getState().products.some((product) => product.id === 102)
        ).toBe(true);
    });
});

describe("ProductSearch uses the complete catalog for variation search and child ID selection", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        mockFullCatalogApi();
        searchPurchaseProduct.mockImplementation(() => ({
            type: "MOCK_SEARCH_PURCHASE_PRODUCT",
        }));
    });

    test("maps variation label/SKU beyond page 1 and adds the child product id for a variation-name search", async () => {
        const store = makeStore();
        await store.dispatch(fetchProductsByWarehouse(WAREHOUSE_ID));

        const setUpdateProducts = jest.fn();
        const customProducts = [
            {
                product_id: 102,
                id: 102,
                name: "চিয়া সিড — ১০০ গ্রাম",
                code: "HAF-0079",
            },
            {
                product_id: 101,
                id: 101,
                name: "চিয়া সিড — ২৫০ গ্রাম",
                code: "HAF-0080",
            },
            ...Array.from({ length: 103 }, (_, index) => ({
                product_id: 1000 + index,
                id: 1000 + index,
                name: `Row ${index}`,
                code: `ROW-${index}`,
            })),
        ];

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}} onError={() => {}}>
                    <ActualProductSearch
                        values={{
                            warehouse_id: {
                                value: WAREHOUSE_ID,
                                label: "Main Warehouse",
                            },
                        }}
                        products={store.getState().products}
                        updateProducts={[]}
                        setUpdateProducts={setUpdateProducts}
                        customProducts={customProducts}
                        searchPurchaseProduct={searchPurchaseProduct}
                        handleValidation={jest.fn()}
                        isAllProducts={true}
                    />
                </IntlProvider>
            </Provider>
        );

        const items = screen.getByTestId("product-search-items");
        expect(items).toHaveTextContent("চিয়া সিড — ১০০ গ্রাম");
        expect(items).toHaveTextContent("HAF-0079");
        expect(items).toHaveTextContent("880079");
        expect(items).toHaveTextContent("HAF-0080");

        // Type a variation label (not an exact SKU), then select the mapped row.
        fireEvent.change(screen.getByTestId("product-search-input"), {
            target: { value: "১০০ গ্রাম" },
        });
        expect(searchPurchaseProduct).not.toHaveBeenCalled();
        expect(setUpdateProducts).not.toHaveBeenCalled();

        fireEvent.click(screen.getByTestId("product-search-select-first"));
        expect(searchPurchaseProduct).toHaveBeenCalledWith(102);
        expect(setUpdateProducts).toHaveBeenCalledWith([
            expect.objectContaining({
                product_id: 102,
                id: 102,
                code: "HAF-0079",
            }),
        ]);
    });

    test("exact child SKU entry beyond page 1 selects the variation product id", async () => {
        const store = makeStore();
        await store.dispatch(fetchAllProducts());
        const products = store.getState().products;

        const setUpdateProducts = jest.fn();
        const customProducts = [
            { product_id: 102, id: 102, name: "চিয়া সিড — ১০০ গ্রাম", code: "HAF-0079" },
            { product_id: 101, id: 101, name: "চিয়া সিড — ২৫০ গ্রাম", code: "HAF-0080" },
        ];

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}} onError={() => {}}>
                    <ActualProductSearch
                        values={{ warehouse_id: { value: WAREHOUSE_ID } }}
                        products={products}
                        updateProducts={[]}
                        setUpdateProducts={setUpdateProducts}
                        customProducts={customProducts}
                        searchPurchaseProduct={searchPurchaseProduct}
                        handleValidation={jest.fn()}
                        isAllProducts={true}
                    />
                </IntlProvider>
            </Provider>
        );

        const variationItem = Array.from(
            screen.getByTestId("product-search-items").querySelectorAll("li")
        ).find((node) => node.dataset.code === "HAF-0079");
        expect(variationItem).toHaveTextContent("চিয়া সিড — ১০০ গ্রাম");
        expect(variationItem).toHaveTextContent("১০০ গ্রাম");

        fireEvent.change(screen.getByTestId("product-search-input"), {
            target: { value: "HAF-0079" },
        });
        expect(searchPurchaseProduct).toHaveBeenCalledWith(102);
        expect(setUpdateProducts).toHaveBeenCalledWith([
            expect.objectContaining({
                product_id: 102,
                id: 102,
                code: "HAF-0079",
            }),
        ]);
    });
});

describe("POS pagination/barcode/search contracts remain intact with variations", () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    test("fetchBrandClickable requests server search page and appends page 2 with dedupe", async () => {
        const firstPage = Array.from({ length: 24 }, (_, index) =>
            makeProduct(500 + index)
        );
        const variation = makeProduct(102, {
            name: "চিয়া সিড",
            code: "HAF-0079",
            productCode: "880079",
            variationTypeName: "১০০ গ্রাম",
        });
        apiConfig.get.mockImplementation((url) => {
            if (url.includes("page[number]=2")) {
                return Promise.resolve({
                    data: {
                        data: [makeProduct(523), variation],
                        meta: { total: 26 },
                    },
                });
            }
            return Promise.resolve({
                data: { data: firstPage, meta: { total: 26 } },
            });
        });

        const store = makeStore();
        await store.dispatch(
            fetchBrandClickable("", "", WAREHOUSE_ID, 1, "HAF-0079", false, true, true)
        );
        await store.dispatch(
            fetchBrandClickable("", "", WAREHOUSE_ID, 2, "HAF-0079", false, true, true)
        );

        expect(apiConfig.get).toHaveBeenNthCalledWith(
            1,
            "products?filter[brand_id]=&filter[product_category_id]=&warehouse_id=21&filter[search]=HAF-0079&pos_sort=1&in_stock_only=1&page[size]=24&page[number]=1"
        );
        expect(apiConfig.get).toHaveBeenNthCalledWith(
            2,
            "products?filter[brand_id]=&filter[product_category_id]=&warehouse_id=21&filter[search]=HAF-0079&pos_sort=1&in_stock_only=1&page[size]=24&page[number]=2"
        );
        const ids = store.getState().posAllProducts.map((product) => product.id);
        expect(new Set(ids).size).toBe(ids.length);
        expect(ids).toContain(102);
        expect(
            store
                .getState()
                .posAllProducts.find((product) => product.id === 102).attributes
                .variation_product.variation_type_name
        ).toBe("১০০ গ্রাম");
    });
});
