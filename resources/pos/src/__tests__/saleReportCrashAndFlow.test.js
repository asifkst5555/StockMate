import React from "react";
import "@testing-library/jest-dom";
import { render, screen, waitFor } from "@testing-library/react";
import { Provider } from "react-redux";
import { IntlProvider } from "react-intl";
import { createStore, applyMiddleware, combineReducers } from "redux";
import thunk from "redux-thunk";
import { MemoryRouter } from "react-router-dom";
import saleReducer from "../store/reducers/saleReducer";
import purchaseReducer from "../store/reducers/purchaseReducer";
import SaleReport from "../components/report/saleReport/SaleReport";
import PurchaseReport from "../components/report/purchaseReport/PurchaseReport";
import { saleActionType, purchaseActionType } from "../constants";
import apiConfig from "../config/apiConfig";

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="mock-master-layout">{children}</div>
));
jest.mock("../shared/tab-title/TabTitle", () => () => null);
jest.mock("../shared/components/loaders/TopProgressBar", () => () => null);
jest.mock("../shared/reports/ReportCustomizationPanel", () => ({ rows = [] }) => (
    <div data-testid="mock-report-panel" data-row-count={rows.length} />
));

jest.mock("../config/apiConfig", () => ({
    __esModule: true,
    default: {
        get: jest.fn(),
        post: jest.fn(),
    },
}));

const makeStore = (overrides = {}) => {
    const rootReducer = combineReducers({
        sales: saleReducer,
        purchases: purchaseReducer,
        frontSetting: (state = { value: { currency_symbol: "৳" } }) => state,
        isLoading: (state = false, action) => (action.type === "IS_LOADING" ? action.payload : state),
        totalRecord: (state = 0, action) => (action.type === "UPDATE_TOTAL_RECORD" ? action.payload : state),
        dates: (state = {}) => state,
        allConfigData: (state = { date_format: "y-m-d", is_currency_right: "0", permissions: ["manage_reports"] }) => state,
        customers: (state = [{ id: 10, attributes: { name: "Alpha Cust" } }]) => state,
        warehouses: (state = [{ id: 20, attributes: { name: "Main Hub" } }]) => state,
        suppliers: (state = []) => state,
        paymentMethods: (state = []) => state,
        resetOption: (state = false) => state,
        dropDownToggle: (state = false) => state,
        selectedLanguage: (state = "en") => state,
        base: (state = []) => state,
        brands: (state = []) => state,
        productCategories: (state = []) => state,
    });
    return createStore(rootReducer, overrides, applyMiddleware(thunk));
};

const renderWithProviders = (store, ui) =>
    render(
        <Provider store={store}>
            <IntlProvider locale="en" onError={() => {}} messages={{
                "sale.reports.title": "Sale Reports",
                "warehouse.title": "Warehouse",
                "customer.title": "Customer",
                "globally.react-table.column.created-date.label": "Created On",
                "globally.detail.reference": "Reference",
                "globally.detail.status": "Status",
                "globally.detail.discount": "Discount",
                "globally.detail.tax": "Tax",
                "globally.detail.grand.total": "Grand Total",
                "globally.detail.paid": "Paid",
                "globally.detail.due": "Due",
                "globally.detail.payment.status": "Payment Status",
                "status.filter.complated.label": "Completed",
                "status.filter.pending.label": "Pending",
                "status.filter.ordered.label": "Ordered",
                "payment-status.filter.unpaid.label": "Unpaid",
                "payment-status.filter.partial.label": "Partial",
            }}>
                <MemoryRouter>{ui}</MemoryRouter>
            </IntlProvider>
        </Provider>
    );

describe("Sales Report & Purchase Report array-safety and workflow", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        localStorage.clear();
    });

    test("saleReducer and purchaseReducer initialize as arrays and safely handle FETCH_SALES/DELETE", () => {
        expect(saleReducer(undefined, { type: "INIT" })).toEqual([]);
        expect(purchaseReducer(undefined, { type: "INIT" })).toEqual([]);

        const appended = saleReducer({ id: 99, attributes: {} }, {
            type: saleActionType.FETCH_SALES,
            payload: [{ id: 1 }],
            meta: { append: true },
        });
        expect(appended).toEqual([{ id: 1 }]);

        const afterDelete = purchaseReducer({ id: 99, attributes: {} }, {
            type: purchaseActionType.DELETE_PURCHASE,
            payload: 99,
        });
        expect(afterDelete).toEqual({ id: 99, attributes: {} });
    });

    test("SaleReport does not crash when Redux sales state is an object or empty, and renders summary & rows", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url.includes("/sales")) {
                return Promise.resolve({
                    data: {
                        data: [
                            {
                                id: 501,
                                attributes: {
                                    date: "2026-12-19",
                                    created_at: "2026-12-19T10:00:00Z",
                                    reference_code: "SA_501",
                                    customer_name: "Alpha Cust",
                                    warehouse_name: "Main Hub",
                                    status: 1,
                                    payment_status: 3,
                                    discount: 50,
                                    tax_amount: 0,
                                    grand_total: 950,
                                    paid_amount: 400,
                                    due_amount: 550,
                                },
                            },
                        ],
                        meta: { total: 1 },
                        report_summary: {
                            sales_count: 1,
                            grand_total: 950,
                            paid_amount: 400,
                            due_amount: 550,
                            discount: 50,
                            tax_amount: 0,
                            returns_count: 1,
                            return_amount: 100,
                            net_sales_total: 850,
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        // Pre-seed state.sales with an OBJECT (simulating post-EditSale / legacy state)
        const store = makeStore({ sales: { id: 99, attributes: {} } });

        renderWithProviders(store, <SaleReport />);

        await waitFor(() => {
            expect(screen.getByText("SA_501")).toBeInTheDocument();
        });

        expect(screen.getByTestId("sale-report-summary")).toHaveTextContent("950.00");
        expect(screen.getByTestId("sale-report-summary")).toHaveTextContent("400.00");
        expect(screen.getByTestId("sale-report-summary")).toHaveTextContent("550.00");
        expect(screen.getByTestId("mock-report-panel")).toHaveAttribute("data-row-count", "1");
    });

    test("SaleReport surfaces clear error banner and Retry when API request fails", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url.includes("/sales")) {
                return Promise.reject({ response: { data: { message: "Sales query failed." } } });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        const store = makeStore();
        renderWithProviders(store, <SaleReport />);

        await waitFor(() => {
            expect(screen.getByTestId("sale-report-error")).toHaveTextContent("Sales query failed.");
        });
        expect(screen.getByRole("button", { name: "Retry" })).toBeInTheDocument();
    });

    test("PurchaseReport does not crash when Redux purchases state is an object before fetch completes", async () => {
        apiConfig.get.mockResolvedValue({ data: { data: [], meta: { total: 0 } } });
        const store = makeStore({ purchases: { id: 88, attributes: {} } });

        renderWithProviders(store, <PurchaseReport />);

        expect(screen.getByTestId("mock-report-panel")).toHaveAttribute("data-row-count", "0");
    });
});
