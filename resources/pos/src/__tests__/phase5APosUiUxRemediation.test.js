import React from "react";
import fs from "fs";
import path from "path";
import { render, screen, fireEvent, waitFor, within } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore, applyMiddleware, combineReducers } from "redux";
import thunk from "redux-thunk";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";
import PosMainPage from "../frontend/components/PosMainPage";
import { editPosSetting } from "../store/action/posSettingAction";
import posSettingReducer from "../store/reducers/posSettingReducer";
import settingReducer from "../store/reducers/settingReducers";
import apiConfig from "../config/apiConfig";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(() => Promise.resolve({ data: { data: [], meta: { total: 0 } } })),
    post: jest.fn(() => Promise.resolve({ data: { data: {} } })),
}));

jest.mock("../store/action/settingAction", () => {
    const actual = jest.requireActual("../store/action/settingAction");
    return {
        ...actual,
        fetchSetting: jest.fn(() => () => Promise.resolve()),
    };
});

jest.mock("../store/action/pos/posAllProductAction", () => ({
    posAllProduct: () => () => Promise.resolve(),
    fetchBrandClickable: () => () => Promise.resolve(),
}));
jest.mock("../store/action/pos/posfetchProductAction", () => ({
    posFetchProduct: () => () => Promise.resolve(),
    posSearchNameProduct: () => () => Promise.resolve(),
    posSearchCodeProduct: () => () => Promise.resolve(),
}));
jest.mock("../store/action/pos/posRegisterDetailsAction", () => ({
    closeRegisterAction: () => () => Promise.resolve(),
    fetchTodaySaleOverAllReport: () => () => Promise.resolve(),
    getAllRegisterDetailsAction: () => () => Promise.resolve(),
}));
jest.mock("../store/action/pos/HoldListAction", () => ({
    fetchHoldLists: () => () => Promise.resolve(),
    addHoldList: () => () => Promise.resolve(),
}));
jest.mock("../store/action/salesAction", () => ({
    fetchSales: () => () => Promise.resolve(),
}));
jest.mock("../store/action/paymentMethodAction", () => ({
    fetchPaymentMethods: () => () => Promise.resolve(),
}));
jest.mock("../store/action/productCategoryAction", () => ({
    fetchAllProductCategories: () => () => Promise.resolve(),
}));
jest.mock("../store/action/brandsAction", () => ({
    fetchAllBrands: () => () => Promise.resolve(),
}));
jest.mock("../store/action/customerAction", () => ({
    fetchAllCustomer: () => () => Promise.resolve(),
}));
jest.mock("../store/action/warehouseAction", () => ({
    fetchAllWarehouses: () => () => Promise.resolve(),
}));
jest.mock("../store/action/storeAction", () => ({
    fetchStore: () => () => Promise.resolve(),
    changeStore: () => () => Promise.resolve({ ok: true }),
}));
jest.mock("react-to-print", () => ({
    useReactToPrint: () => jest.fn(),
}));
jest.mock("react-id-swiper", () => ({ children }) => (
    <div data-testid="mock-swiper">{children}</div>
));
jest.mock("swiper/swiper.scss", () => ({}));
jest.mock("../frontend/components/paymentSlipModal/PaymentSlipModal", () => () => null);
jest.mock("../frontend/components/printModal/PrintData", () => () => null);
jest.mock("../frontend/components/printModal/PrintRegisterDetailsData", () => () => null);
jest.mock("../components/posRegister/PosCloseRegisterDetailsModel.js", () => () => null);

const messages = {
    "pos-all.categories.label": "All Categories",
    "pos-all.brands.label": "All Brands",
    "purchase.order-item.table.label": "Order Items",
    "product.title": "Product",
    "pos-qty.title": "Qty",
    "price.title": "Price",
    "pos.subtotal.small.title": "Sub Total",
    "sale.product.table.no-data.label": "No Data Available",
    "globally.detail.paid": "Paid",
    "globally.detail.tax": "Tax",
    "globally.detail.discount": "Discount",
    "globally.detail.shipping": "Shipping",
    "discount-type.filter.fixed.label": "Fixed",
    "discount-type.filter.percentage.label": "Percentage",
    "pos-total-qty.title": "Total Qty",
    "pos-sub-total.title": "Sub Total",
    "pos-total.title": "Total",
    "pos-pay-now.btn": "Pay Now",
    "pos.hold-list-btn.title": "Hold",
    "reset.title": "Reset",
    "pos.search.product.placeholder": "Scan/Search Product by Code Name",
};

const makeSampleProducts = (count = 12) =>
    Array.from({ length: count }, (_, idx) => {
        const num = idx + 1;
        return {
            id: 100 + num,
            attributes: {
                name:
                    num === 1
                        ? "QA Wireless Ergonomic Mouse Ultra Long Title Edition For Layout Wrap Safety"
                        : `QA Product ${num}`,
                code: `QA-${String(num).padStart(3, "0")}`,
                product_price: 10 * num,
                product_cost: 5 * num,
                tax_type: { value: 1 },
                order_tax: 0,
                sale_unit: 1,
                product_unit: 1,
                stock_alert: 5,
                stock: { quantity: 50, warehouse_id: 1 },
                brand_name: num % 2 === 1 ? "QA Essentials" : "",
                product_category_name: "QA Electronics",
                images: {
                    imageUrls: [`https://example.test/img-${num}.png`],
                },
                sale_unit_name: { short_name: "pc" },
                product_unit_name: { name: "Piece" },
            },
        };
    });

const createPosStore = (settingOverrides = {}, products = makeSampleProducts(4)) =>
    createStore(
        combineReducers({
            stores: (
                state = [
                    {
                        id: 1,
                        attributes: {
                            name: "QA Flagship Store",
                            tenant_id: "qa_t1",
                            status: 1,
                            active: true,
                        },
                    },
                ]
            ) => state,
            posAllProducts: (state = products) => state,
            frontSetting: (state = { value: { currency_symbol: "$" } }) => state,
            settings: (
                state = {
                    attributes: {
                        default_customer: "1",
                        customer_name: "Walk-in Customer",
                        default_warehouse: "1",
                        warehouse_name: "QA Main Warehouse",
                        currency_symbol: "$",
                        enable_pos_click_audio: "false",
                        show_pos_stock_product: "false",
                        pos_grid_columns: "4",
                        ...settingOverrides,
                    },
                }
            ) => state,
            cashPayment: (state = {}) => state,
            allConfigData: (
                state = {
                    open_register: false,
                    permissions: [],
                    is_currency_right: "false",
                }
            ) => state,
            posAllTodaySaleOverAllReport: (state = {}) => state,
            holdListData: (state = []) => state,
            taxes: (state = []) => state,
            sales: (state = []) => state,
            paymentMethods: (
                state = [{ id: 1, attributes: { name: "Cash", status: 1 } }]
            ) => state,
            productCategories: (
                state = [{ id: 10, attributes: { name: "QA Electronics" } }]
            ) => state,
            brands: (
                state = [{ id: 1, attributes: { name: "QA Essentials" } }]
            ) => state,
            customers: (
                state = [
                    {
                        id: 1,
                        attributes: { name: "Walk-in Customer", phone: "0170000" },
                    },
                ]
            ) => state,
            warehouses: (
                state = [{ id: 1, attributes: { name: "QA Main Warehouse" } }]
            ) => state,
            cart: (state = { cartProduct: [] }) => state,
            config: (state = ["manage_dashboard", "manage_pos_screen"]) => state,
            closeRegisterDetails: (state = {}) => state,
            totalProductRecord: (state = products.length) => state,
            isLoading: (state = false) => state,
            toasts: (state = []) => state,
        }),
        applyMiddleware(thunk)
    );

const renderPos = (store) =>
    render(
        <Provider store={store}>
            <MemoryRouter>
                <IntlProvider locale="en" messages={messages} onError={() => {}}>
                    <PosMainPage onClickFullScreen={jest.fn()} />
                </IntlProvider>
            </MemoryRouter>
        </Provider>
    );

describe("Phase 5A — POS Display Options & Cart UI/UX Remediation", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        localStorage.clear();
        const { fetchSetting } = require("../store/action/settingAction");
        fetchSetting.mockImplementation(() => () => Promise.resolve());
        apiConfig.get.mockResolvedValue({
            data: { data: [], meta: { total: 0 } },
        });
        apiConfig.post.mockResolvedValue({
            data: { success: true, message: "POS settings updated successfully." },
        });
    });

    describe("TASK 1: POS Display Options (all 8 toggles & defaults)", () => {
        test("preserves store defaults when no display settings are saved (SKU hidden, others shown)", () => {
            renderPos(createPosStore({}));

            const card1 = screen.getByTestId("pos-product-card-101");
            const card2 = screen.getByTestId("pos-product-card-102");

            expect(card1.querySelector("img")).toBeInTheDocument();
            expect(within(card1).getByText(/Ergonomic Mouse/)).toBeInTheDocument();
            expect(within(card1).getByText("$ 10.00")).toBeInTheDocument();
            expect(within(card1).getByText("50 in stock")).toBeInTheDocument();
            // Brand shown when present, NOT confused with category when empty
            expect(within(card1).getByText("QA Essentials")).toBeInTheDocument();
            expect(within(card2).queryByText("QA Electronics")).not.toBeInTheDocument();
            // SKU hidden by default
            expect(within(card1).queryByText("QA-001")).not.toBeInTheDocument();
            // Both filters visible by default
            expect(screen.getByTestId("pos-category-column")).toBeInTheDocument();
            expect(
                screen.getByTestId("pos-catalog-column").querySelector(".pos-catalog-panel__brands")
            ).toBeInTheDocument();
        });

        test("each Show/Hide toggle independently controls its exact POS element", () => {
            // 1. Hide Product Image (while keeping Stock Badge shown inline)
            const r1 = renderPos(
                createPosStore({
                    pos_show_product_image: "false",
                    pos_show_stock_badge: "true",
                })
            );
            const cardNoImg = r1.getByTestId("pos-product-card-101");
            expect(cardNoImg.querySelector(".fm-pos-img-stage")).not.toBeInTheDocument();
            expect(cardNoImg.querySelector("img")).not.toBeInTheDocument();
            expect(within(cardNoImg).getByText("50 in stock")).toBeInTheDocument();
            r1.unmount();

            // 2. Hide Product Name
            const r2 = renderPos(createPosStore({ pos_show_product_name: "false" }));
            const cardNoName = r2.getByTestId("pos-product-card-101");
            expect(cardNoName.querySelector(".fm-pos-title")).not.toBeInTheDocument();
            r2.unmount();

            // 3. Hide Product Price
            const r3 = renderPos(createPosStore({ pos_show_product_price: "false" }));
            const cardNoPrice = r3.getByTestId("pos-product-card-101");
            expect(cardNoPrice.querySelector(".fm-pos-price-row")).not.toBeInTheDocument();
            r3.unmount();

            // 4. Hide Stock Badge
            const r4 = renderPos(createPosStore({ pos_show_stock_badge: "false" }));
            const cardNoStock = r4.getByTestId("pos-product-card-101");
            expect(cardNoStock.querySelector(".fm-stock-pill")).not.toBeInTheDocument();
            r4.unmount();

            // 5. Show SKU / Barcode -> QA-001 renders; Hide -> does not render
            const r5 = renderPos(createPosStore({ pos_show_sku: "true" }));
            expect(within(r5.getByTestId("pos-product-card-101")).getByText("QA-001")).toBeInTheDocument();
            r5.unmount();

            // 6. Hide Brand Name -> QA Essentials AND category fallback do not render on card
            const r6 = renderPos(createPosStore({ pos_show_brand: "false" }));
            const cardNoBrand = r6.getByTestId("pos-product-card-101");
            expect(within(cardNoBrand).queryByText("QA Essentials")).not.toBeInTheDocument();
            expect(within(cardNoBrand).queryByText("QA Electronics")).not.toBeInTheDocument();
            expect(cardNoBrand.querySelector(".fm-pos-meta")).not.toBeInTheDocument();
            r6.unmount();

            // 7. Hide Category Filter -> sidebar removed & workspace uses no-category layout
            const r7 = renderPos(createPosStore({ pos_show_category_filter: "false" }));
            expect(r7.queryByTestId("pos-category-column")).not.toBeInTheDocument();
            expect(r7.container.querySelector(".pos-workspace")).toHaveClass(
                "pos-workspace--no-category"
            );
            r7.unmount();

            // 8. Hide Brand Filter -> brands bar removed
            const r8 = renderPos(createPosStore({ pos_show_brand_filter: "false" }));
            expect(
                r8.container.querySelector(".pos-catalog-panel__brands")
            ).not.toBeInTheDocument();
            r8.unmount();
        });

        test("handles multiple simultaneous hidden fields cleanly without empty space wrappers", () => {
            const { container } = renderPos(
                createPosStore({
                    pos_show_product_image: "false",
                    pos_show_stock_badge: "false",
                    pos_show_sku: "false",
                    pos_show_brand: "false",
                    pos_show_category_filter: "false",
                    pos_show_brand_filter: "false",
                    pos_show_product_name: "true",
                    pos_show_product_price: "true",
                })
            );

            const card = screen.getByTestId("pos-product-card-101");
            expect(card.querySelector(".fm-pos-img-stage")).not.toBeInTheDocument();
            expect(card.querySelector(".fm-stock-pill")).not.toBeInTheDocument();
            expect(card.querySelector(".fm-pos-meta")).not.toBeInTheDocument();
            expect(within(card).getByText(/Ergonomic Mouse/)).toBeInTheDocument();
            expect(within(card).getByText("$ 10.00")).toBeInTheDocument();
            expect(screen.queryByTestId("pos-category-column")).not.toBeInTheDocument();
            expect(container.querySelector(".pos-catalog-panel__brands")).not.toBeInTheDocument();
        });

        test("editPosSetting refreshes both posSettings and settings in Redux for immediate POS updates", async () => {
            const { fetchSetting } = require("../store/action/settingAction");
            const store = createStore(
                combineReducers({
                    posSettings: posSettingReducer,
                    settings: settingReducer,
                    isLoading: (state = false) => state,
                    toasts: (state = []) => state,
                }),
                applyMiddleware(thunk)
            );

            const fd = new FormData();
            fd.append("pos_show_brand", "false");
            fd.append("pos_show_sku", "false");

            const res = await store.dispatch(editPosSetting(fd));
            expect(res.ok).toBe(true);
            await waitFor(() => expect(fetchSetting).toHaveBeenCalledWith({}, false));
        });
    });

    describe("TASK 2, 3, 4 & 7: Cart Density, Horizontal Summary, Adjustments & Financial Integrity", () => {
        test("handles carts with 1, 3, 7, 8, and 12 items, qty +/-, and removal", () => {
            const products = makeSampleProducts(12);
            renderPos(createPosStore({}, products));

            // Add 1, 3, 7, 8, 12 items
            [1, 2, 3].forEach((n) => fireEvent.click(screen.getByTestId(`pos-product-card-${100 + n}`)));
            expect(screen.getAllByTestId(/^cart-item-/)).toHaveLength(3);
            expect(screen.getByTestId("pos-summary-qty-value")).toHaveTextContent("3.00");
            expect(screen.getByTestId("pos-summary-subtotal-value")).toHaveTextContent("$ 60.00");

            [4, 5, 6, 7].forEach((n) => fireEvent.click(screen.getByTestId(`pos-product-card-${100 + n}`)));
            expect(screen.getAllByTestId(/^cart-item-/)).toHaveLength(7);

            fireEvent.click(screen.getByTestId("pos-product-card-108"));
            expect(screen.getAllByTestId(/^cart-item-/)).toHaveLength(8);

            [9, 10, 11, 12].forEach((n) => fireEvent.click(screen.getByTestId(`pos-product-card-${100 + n}`)));
            expect(screen.getAllByTestId(/^cart-item-/)).toHaveLength(12);
            // Sum of 10*(1..12) = 10 * 78 = 780.00
            expect(screen.getByTestId("pos-summary-qty-value")).toHaveTextContent("12.00");
            expect(screen.getByTestId("pos-summary-subtotal-value")).toHaveTextContent("$ 780.00");
            expect(screen.getByTestId("pos-summary-total-value")).toHaveTextContent("$ 780.00");

            // Increment & decrement first item ($10)
            const incBtn = screen.getByLabelText(/Increase quantity of QA Wireless Ergonomic Mouse/);
            fireEvent.click(incBtn);
            expect(screen.getByTestId("pos-summary-qty-value")).toHaveTextContent("13.00");
            expect(screen.getByTestId("pos-summary-total-value")).toHaveTextContent("$ 790.00");

            const decBtn = screen.getByLabelText(/Decrease quantity of QA Wireless Ergonomic Mouse/);
            fireEvent.click(decBtn);
            expect(screen.getByTestId("pos-summary-qty-value")).toHaveTextContent("12.00");
            expect(screen.getByTestId("pos-summary-total-value")).toHaveTextContent("$ 780.00");

            // Remove 12th item ($120)
            fireEvent.click(screen.getByTestId("cart-remove-btn-112"));
            expect(screen.getAllByTestId(/^cart-item-/)).toHaveLength(11);
            expect(screen.getByTestId("pos-summary-total-value")).toHaveTextContent("$ 660.00");
        });

        test("Adjustments is collapsed by default, preserves fixed/percentage discount, tax, and shipping on collapse, and shows active summary pills", () => {
            const products = makeSampleProducts(2); // $10 + $20 = $30
            renderPos(createPosStore({}, products));

            fireEvent.click(screen.getByTestId("pos-product-card-101")); // $10
            fireEvent.click(screen.getByTestId("pos-product-card-102")); // $20
            fireEvent.click(screen.getByTestId("pos-product-card-102")); // qty 2 -> $40; subtotal = $50 (10 + 40)

            // Wait: clicking card 102 twice increments qty -> 10 + 20*2 = $50.00
            expect(screen.getByTestId("pos-summary-subtotal-value")).toHaveTextContent("$ 50.00");

            const toggle = screen.getByTestId("pos-adjustments-toggle");
            expect(toggle).toHaveAttribute("aria-expanded", "false");
            expect(screen.queryByTestId("pos-adjustments-panel")).not.toBeInTheDocument();

            // Expand Adjustments
            fireEvent.click(toggle);
            expect(toggle).toHaveAttribute("aria-expanded", "true");
            expect(screen.getByTestId("pos-adjustments-panel")).toBeInTheDocument();

            // Fixed discount $10 -> discountTotal = 40; Tax 10% -> 4; Shipping $5 -> Grand Total = 49.00
            fireEvent.change(screen.getByPlaceholderText("Discount"), { target: { value: "10" } });
            fireEvent.change(screen.getByPlaceholderText("Tax"), { target: { value: "10" } });
            fireEvent.change(screen.getByPlaceholderText("Shipping"), { target: { value: "5" } });

            expect(screen.getByTestId("pos-summary-subtotal-value")).toHaveTextContent("$ 50.00");
            expect(screen.getByTestId("pos-summary-total-value")).toHaveTextContent("$ 49.00");

            // Collapse Adjustments -> values MUST NOT reset, active pills visible, total unchanged!
            fireEvent.click(toggle);
            expect(toggle).toHaveAttribute("aria-expanded", "false");
            expect(screen.queryByTestId("pos-adjustments-panel")).not.toBeInTheDocument();
            expect(screen.getByTestId("pos-summary-total-value")).toHaveTextContent("$ 49.00");
            expect(screen.getByTestId("pos-adj-pill-tax")).toHaveTextContent("Tax 10%");
            expect(screen.getByTestId("pos-adj-pill-discount")).toHaveTextContent("Disc -$ 10.00");
            expect(screen.getByTestId("pos-adj-pill-shipping")).toHaveTextContent("Ship +$ 5.00");

            // Re-expand and switch to Percentage discount (20% of 50 = 10 -> same 40, +10% tax = 44, +5 = 49)
            fireEvent.click(toggle);
            expect(screen.getByPlaceholderText("Tax")).toHaveValue("10");
            expect(screen.getByPlaceholderText("Discount")).toHaveValue("10");
            expect(screen.getByPlaceholderText("Shipping")).toHaveValue("5");

            fireEvent.click(screen.getByLabelText("Percentage"));
            fireEvent.change(screen.getByPlaceholderText("Discount"), { target: { value: "20" } });
            // 50 - 20% (10) = 40; + 10% tax (4) = 44; + 5 shipping = 49.00
            expect(screen.getByTestId("pos-summary-total-value")).toHaveTextContent("$ 49.00");

            fireEvent.click(toggle);
            expect(screen.getByTestId("pos-adj-pill-discount")).toHaveTextContent("Disc -20%");

            // Verify cart-sync payload integrity
            const synced = JSON.parse(localStorage.getItem("cart-sync"));
            expect(synced.subTotal).toBe(50);
            expect(synced.grandTotal).toBe(49);
            expect(Number(synced.cartItemValue.tax)).toBe(10);
            expect(Number(synced.cartItemValue.discount)).toBe(10);
            expect(Number(synced.cartItemValue.shipping)).toBe(5);
        });
    });

    describe("TASK 5: CSS Responsive Rules & Empty State", () => {
        test("pos-redesign.css includes horizontal summary, collapsible adjustments, compact cart rules, and responsive breakpoints", () => {
            const cssPath = path.resolve(
                __dirname,
                "../frontend/components/pos-redesign.css"
            );
            const css = fs.readFileSync(cssPath, "utf8");

            expect(css).toContain(".pos-workspace.pos-workspace--no-category");
            expect(css).toContain(".pos-cart-summary");
            expect(css).toContain(".pos-adjustments__toggle");
            expect(css).toContain(".pos-empty-cart");
            expect(css).toContain("@media (max-width: 1199.98px)");
            expect(css).toContain("@media (max-width: 991.98px)");
            expect(css).toContain("@media (max-width: 575.98px)");
        });
    });
});
