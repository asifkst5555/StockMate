import React from "react";
import { render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { IntlProvider } from "react-intl";
import { createStore } from "redux";

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));
jest.mock("../components/report/supplier-report/supplier-tab/PurchaseTabs", () => () => (
    <div>PurchaseTabMock</div>
));
jest.mock("../components/report/supplier-report/supplier-tab/PurchaseReturnTabs", () => () => (
    <div>PurchaseReturnTabsMock</div>
));
jest.mock("../shared/documents/DocumentActionMenu", () => () => (
    <div>DocumentActionMenuMock</div>
));
jest.mock("../store/action/supplierReportWidgetAction", () => ({
    fetchSupplierReportWidget: () => ({ type: "NOOP" }),
}));

jest.mock("../config/apiConfig", () => ({
    post: jest.fn(),
    get: jest.fn(),
    put: jest.fn(),
    delete: jest.fn(),
}));

import SupplierReportDetails from "../components/report/supplier-report/SupplierReportDetails";
import apiConfig from "../config/apiConfig";
import { addPurchase } from "../store/action/purchaseAction";

describe("Phase 3.1 Supplier UI Formatting & Purchase Idempotency", () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    test("SupplierReportDetails formats purchase/return counts as integers while keeping currency two decimals", () => {
        const store = createStore(() => ({
            supplierReportWidgetData: {
                purchases_count: 2,
                purchases_returns_count: 3,
                purchases_total_amount: 350.8,
                purchases_returns_total_amount: 68,
            },
            frontSetting: { value: { currency_symbol: "$" } },
            allConfigData: {},
        }));

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{
                    "supplier.report.details.title": "Supplier Report Details",
                    "purchases.title": "Purchases",
                    "dashboard.purchaseReturn.title": "Purchases Return",
                    "purchases.total.amount.title": "Purchases Total Amount",
                    "purchases-return.total.amount.title": "Purchases Return Total Amount",
                    "purchase.title": "Purchase",
                    "purchases.return.title": "Purchases Returns",
                }}>
                    <MemoryRouter initialEntries={["/user/report/suppliers/details/1205"]}>
                        <Routes>
                            <Route path="/user/report/suppliers/details/:id" element={<SupplierReportDetails />} />
                        </Routes>
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByText("2")).toBeInTheDocument();
        expect(screen.getByText("3")).toBeInTheDocument();
        expect(screen.queryByText("2.00")).not.toBeInTheDocument();
        expect(screen.queryByText("3.00")).not.toBeInTheDocument();
        expect(screen.getByText("$ 350.80")).toBeInTheDocument();
        expect(screen.getByText("$ 68.00")).toBeInTheDocument();
    });

    test("addPurchase attaches Idempotency-Key header and invokes onSuccess on 2xx", async () => {
        apiConfig.post.mockResolvedValue({ data: { data: { id: 99, reference_code: "PU_11199" } } });
        const dispatch = jest.fn();
        const navigate = jest.fn();
        const onSuccess = jest.fn();

        await addPurchase({ supplier_id: 1 }, navigate, {
            idempotencyKey: "pur_idem_test_123",
            onSuccess,
        })(dispatch);

        expect(apiConfig.post).toHaveBeenCalledWith(
            expect.any(String),
            { supplier_id: 1 },
            { headers: { "Idempotency-Key": "pur_idem_test_123" } }
        );
        expect(onSuccess).toHaveBeenCalledWith({ id: 99, reference_code: "PU_11199" });
    });
});
