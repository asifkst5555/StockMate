import React from "react";
import { render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { IntlProvider } from "react-intl";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { Provider } from "react-redux";
import ProductDetail from "../components/product/ProductDetail";
import { Permissions } from "../constants";

global._ = require("lodash");

jest.mock("../assets/images/brand_logo.png", () => "brand_logo.png");
jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));
jest.mock("../components/header/HeaderTitle", () => ({ title }) => <h1>{title}</h1>);
jest.mock("../shared/tab-title/TabTitle", () => () => null);
jest.mock("../shared/components/loaders/TopProgressBar", () => () => null);
jest.mock("../shared/components/loaders/Spinner", () => () => (
    <div data-testid="detail-spinner">Loading...</div>
));
jest.mock("../components/product/WareHouseDetailsModal", () => () => null);
jest.mock("../components/product/EditSubProductModal", () => () => null);
jest.mock("../components/product/CreateSubProductModal", () => () => null);
jest.mock("../components/product/DeleteProduct", () => () => null);
jest.mock("../store/action/productAction", () => ({
    fetchMainProduct: jest.fn(),
}));

import { fetchMainProduct } from "../store/action/productAction";

const createMockStore = (state) => {
    const dispatch = jest.fn((action) =>
        typeof action === "function" ? action(dispatch) : action
    );
    return {
        getState: () => state,
        subscribe: () => () => {},
        dispatch,
    };
};

const renderDetail = (storeState, initialUrl = "/user/products/detail/312") => {
    const store = createMockStore(storeState);
    return render(
        <Provider store={store}>
            <IntlProvider locale="en" messages={{}}>
                <MemoryRouter initialEntries={[initialUrl]}>
                    <Routes>
                        <Route path="/user/products/detail/:id" element={<ProductDetail />} />
                        <Route path="/user/products" element={<div>Products List</div>} />
                    </Routes>
                </MemoryRouter>
            </IntlProvider>
        </Provider>
    );
};

describe("ProductDetail Rendering & Error Handling", () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    test("renders loading spinner when isLoading=true and product not yet loaded", () => {
        fetchMainProduct.mockReturnValue(() => Promise.resolve(null));

        renderDetail({
            products: [],
            isLoading: true,
            frontSetting: { value: { currency_symbol: "$" } },
            allConfigData: { permissions: [Permissions.MANAGE_PRODUCTS], is_currency_right: "false" },
        });

        expect(screen.getByTestId("detail-spinner")).toBeInTheDocument();
    });

    test("renders normal single product details cleanly", () => {
        fetchMainProduct.mockReturnValue(() => Promise.resolve(null));

        renderDetail({
            products: [
                {
                    type: "products",
                    id: 312,
                    attributes: {
                        name: "Miniket Rice 1kg",
                        code: "FMC-001",
                        product_type: 1,
                        images: { imageUrls: [] },
                        product_unit: { name: "kilogram" },
                        products: [
                            {
                                id: 501,
                                name: "Miniket Rice 1kg",
                                code: "FMC-001",
                                product_category_name: "Rice",
                                brand_name: "FreshMart",
                                product_unit_name: { name: "kilogram" },
                                product_cost: 65,
                                product_price: 78,
                                showroom_price: 75,
                                wholesale_price: 70,
                                order_tax: 0,
                                in_stock: 25,
                                stock_alert: 5,
                            },
                        ],
                    },
                },
            ],
            isLoading: false,
            frontSetting: { value: { currency_symbol: "$" } },
            allConfigData: { permissions: [Permissions.MANAGE_PRODUCTS], is_currency_right: "false" },
        });

        expect(screen.getByText("Miniket Rice 1kg")).toBeInTheDocument();
        expect(screen.getByText("FMC-001")).toBeInTheDocument();
        expect(screen.getByText("Rice")).toBeInTheDocument();
        expect(screen.getByText("FreshMart")).toBeInTheDocument();
    });

    test("renders product with empty child products array without crashing", () => {
        fetchMainProduct.mockReturnValue(() => Promise.resolve(null));

        renderDetail({
            products: [
                {
                    type: "products",
                    id: 312,
                    attributes: {
                        name: "Empty Child Product",
                        code: "EMP-001",
                        product_type: 1,
                        images: { imageUrls: [] },
                        product_unit: { name: "piece" },
                        products: [],
                    },
                },
            ],
            isLoading: false,
            frontSetting: { value: { currency_symbol: "$" } },
            allConfigData: { permissions: [Permissions.MANAGE_PRODUCTS], is_currency_right: "false" },
        });

        expect(screen.getByText("Empty Child Product")).toBeInTheDocument();
        expect(screen.getByText("EMP-001")).toBeInTheDocument();
    });

    test("renders useful error alert and Back to Products button when product fails to load", async () => {
        fetchMainProduct.mockReturnValue(() =>
            Promise.reject({ data: { message: "Product not found." } })
        );

        renderDetail({
            products: [],
            isLoading: false,
            frontSetting: { value: { currency_symbol: "$" } },
            allConfigData: { permissions: [Permissions.MANAGE_PRODUCTS], is_currency_right: "false" },
        });

        await waitFor(() => {
            expect(screen.getByText("Unable to load product")).toBeInTheDocument();
            expect(screen.getByText("Product not found.")).toBeInTheDocument();
            expect(screen.getByRole("button", { name: /Back to Products/i })).toBeInTheDocument();
        });
    });
});
