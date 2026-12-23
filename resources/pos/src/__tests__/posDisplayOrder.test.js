import React from "react";
import { act, fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { MemoryRouter } from "react-router-dom";

import PosDisplayOrder from "../components/settings/PosDisplayOrder";
import apiConfig from "../config/apiConfig";
import { fetchAllProductCategories } from "../store/action/productCategoryAction";
import { fetchBrandClickable } from "../store/action/pos/posAllProductAction";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
}));

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));
jest.mock("../shared/tab-title/TabTitle", () => () => null);
jest.mock("../components/header/HeaderTitle", () => ({ title }) => <h1>{title}</h1>);
jest.mock("../shared/components/loaders/TopProgressBar", () => () => null);

const makeStore = () => ({
    getState: () => ({
        frontSetting: { value: { currency_symbol: "$" } },
        config: ["manage_setting"],
        allConfigData: { permissions: ["manage_setting"] },
    }),
    subscribe: () => () => {},
    dispatch: jest.fn(),
});

const storeACategoriesPayload = {
    data: {
        data: {
            store: { id: 101, name: "NorthStar Manhattan", tenant_id: "t-a" },
            stores: [
                { id: 101, name: "NorthStar Manhattan", tenant_id: "t-a" },
                { id: 102, name: "Hishna Brooklyn", tenant_id: "t-b" },
            ],
            categories: [
                { id: 11, name: "Beverages", products_count: 2, sort_order: 1, has_custom_order: false },
                { id: 12, name: "Snacks", products_count: 1, sort_order: 2, has_custom_order: false },
            ],
        },
    },
};

const storeBCategoriesPayload = {
    data: {
        data: {
            store: { id: 102, name: "Hishna Brooklyn", tenant_id: "t-b" },
            stores: [
                { id: 101, name: "NorthStar Manhattan", tenant_id: "t-a" },
                { id: 102, name: "Hishna Brooklyn", tenant_id: "t-b" },
            ],
            categories: [
                { id: 21, name: "Spices", products_count: 0, sort_order: 1, has_custom_order: true },
            ],
        },
    },
};

const cat11ProductsPayload = {
    data: {
        data: {
            store_id: 101,
            category: { id: 11, name: "Beverages" },
            products: [
                { id: 501, name: "Cola", code: "COL-1", product_price: 2.5, has_custom_order: false },
                { id: 502, name: "Water", code: "WAT-1", product_price: 1.5, has_custom_order: false },
            ],
            inactive_preserved_count: 1,
        },
    },
};

const emptyCatProductsPayload = {
    data: {
        data: {
            store_id: 102,
            category: { id: 21, name: "Spices" },
            products: [],
            inactive_preserved_count: 0,
        },
    },
};

beforeEach(() => {
    jest.clearAllMocks();
});

describe("POS Display Order UI & POS Fetch Integration", () => {
    test("loads store categories & products, supports Up/Down & drag-drop, saves, and shows inactive preservation notice", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url.startsWith("pos-display-order/categories")) {
                return Promise.resolve(storeACategoriesPayload);
            }
            if (url.startsWith("pos-display-order/products")) {
                return Promise.resolve(cat11ProductsPayload);
            }
            return Promise.resolve({ data: { data: {} } });
        });
        apiConfig.post.mockImplementation((url) => {
            if (url === "pos-display-order/categories/reorder") {
                return Promise.resolve({
                    data: {
                        message: "POS category order saved successfully.",
                        data: {
                            categories: [
                                { id: 12, name: "Snacks", products_count: 1, sort_order: 1, has_custom_order: true },
                                { id: 11, name: "Beverages", products_count: 2, sort_order: 2, has_custom_order: true },
                            ],
                        },
                    },
                });
            }
            return Promise.resolve({
                data: {
                    message: "POS product order saved successfully.",
                    data: {
                        products: [
                            { id: 502, name: "Water", code: "WAT-1", product_price: 1.5, has_custom_order: true },
                            { id: 501, name: "Cola", code: "COL-1", product_price: 2.5, has_custom_order: true },
                        ],
                        inactive_preserved_count: 1,
                    },
                },
            });
        });

        const store = makeStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <PosDisplayOrder />
                </MemoryRouter>
            </Provider>
        );

        await screen.findByTestId("pos-order-category-row-11");
        expect(screen.getByTestId("inactive-preserved-notice")).toHaveTextContent(
            "1 archived/inactive product sort entry is preserved automatically"
        );

        // Move "Snacks" up via Up button
        fireEvent.click(screen.getByLabelText("Move Snacks up"));
        expect(screen.getByTestId("categories-unsaved-badge")).toBeInTheDocument();

        await act(async () => {
            fireEvent.click(screen.getByTestId("save-category-order-btn"));
        });

        await waitFor(() => expect(apiConfig.post).toHaveBeenCalledWith(
            "pos-display-order/categories/reorder",
            { store_id: 101, category_ids: [12, 11] }
        ));

        // Reorder product via HTML5 Drag & Drop (Water 502 onto Cola 501)
        const waterRow = screen.getByTestId("pos-order-product-row-502");
        const colaRow = screen.getByTestId("pos-order-product-row-501");
        fireEvent.dragStart(waterRow);
        fireEvent.dragOver(colaRow);
        fireEvent.drop(colaRow);
        expect(screen.getByTestId("products-unsaved-badge")).toBeInTheDocument();

        await act(async () => {
            fireEvent.click(screen.getByTestId("save-product-order-btn"));
        });

        await waitFor(() => expect(apiConfig.post).toHaveBeenCalledWith(
            "pos-display-order/products/reorder",
            { store_id: 101, category_id: 11, product_ids: [502, 501] }
        ));
    });

    test("guards unsaved changes when switching stores and supports empty category + reset confirmation", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url === "pos-display-order/categories?store_id=102") {
                return Promise.resolve(storeBCategoriesPayload);
            }
            if (url.startsWith("pos-display-order/categories")) {
                return Promise.resolve(storeACategoriesPayload);
            }
            if (url.includes("category_id=21")) {
                return Promise.resolve(emptyCatProductsPayload);
            }
            return Promise.resolve(cat11ProductsPayload);
        });
        apiConfig.post.mockResolvedValue({
            data: {
                message: "POS category order reset to default.",
                data: storeACategoriesPayload.data.data,
            },
        });

        const store = makeStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <PosDisplayOrder />
                </MemoryRouter>
            </Provider>
        );

        await screen.findByTestId("pos-order-category-row-11");

        // Make product order dirty, then trigger store switch -> shows discard confirmation
        fireEvent.click(screen.getByLabelText("Move Water up"));
        const storeSelect = screen.getByLabelText("Target store");
        fireEvent.keyDown(storeSelect, { key: "ArrowDown" });
        const storeBOption = await screen.findByText("Hishna Brooklyn");
        fireEvent.click(storeBOption);

        await screen.findByText("Discard Unsaved Order Changes?");
        await act(async () => {
            fireEvent.click(screen.getByTestId("confirm-discard-order-btn"));
        });

        await screen.findByTestId("pos-order-category-row-21");
        expect(screen.getByTestId("products-empty")).toBeInTheDocument();

        // Reset category order via confirmation dialog
        const resetBtns = screen.getAllByRole("button", { name: /Reset Order/i });
        fireEvent.click(resetBtns[0]);
        await screen.findByText("Reset Category Display Order?");
        await act(async () => {
            fireEvent.click(screen.getByTestId("confirm-reset-order-btn"));
        });

        await waitFor(() => expect(apiConfig.post).toHaveBeenCalledWith(
            "pos-display-order/categories/reset",
            { store_id: 102 }
        ));
    });

    test("displays error alert when category load fails", async () => {
        apiConfig.get.mockRejectedValueOnce({
            response: { data: { message: "Unauthorized store requested." } },
        });

        const store = makeStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <PosDisplayOrder />
                </MemoryRouter>
            </Provider>
        );

        await waitFor(() =>
            expect(screen.getByRole("alert")).toHaveTextContent("Unauthorized store requested.")
        );
    });

    test("POS fetch actions request store-wise pos_sort=1 automatically", async () => {
        apiConfig.get.mockResolvedValue({ data: { data: [], meta: { total: 0 } } });
        const dispatch = jest.fn();

        await fetchAllProductCategories(true)(dispatch);
        expect(apiConfig.get).toHaveBeenCalledWith("product-categories?page[size]=100&pos_sort=1");

        await fetchBrandClickable(undefined, 11, 5, 2, "cola", false, false, true)(dispatch);
        expect(apiConfig.get).toHaveBeenLastCalledWith(
            "products?filter[brand_id]=&filter[product_category_id]=11&warehouse_id=5&filter[search]=cola&pos_sort=1&in_stock_only=1&page[size]=24&page[number]=2"
        );
    });
});
