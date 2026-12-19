import React from "react";
import "@testing-library/jest-dom";
import { render, screen, waitFor, fireEvent } from "@testing-library/react";
import { Provider } from "react-redux";
import { createStore } from "redux";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { IntlProvider } from "react-intl";

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));
jest.mock("../components/header/HeaderTitle", () => ({ title }) => (
    <div data-testid="header-title">{title}</div>
));
jest.mock("../shared/tab-title/TabTitle", () => () => null);
jest.mock("../store/action/paymentMethodAction", () => ({
    fetchPaymentMethods: () => () => Promise.resolve(),
}));
jest.mock("../store/action/purchaseAction", () => ({
    fetchPurchases: () => () => Promise.resolve(),
}));
jest.mock("../store/action/purchasePdfAction", () => ({
    purchasePdfAction: () => () => Promise.resolve(),
}));

const mockFetchSupplierLedger = jest.fn();
const mockRecordSupplierPayment = jest.fn();
const mockUpdateOpeningBalance = jest.fn();
const mockReversePurchasePayment = jest.fn();
const mockFetchPurchaseInfoDetail = jest.fn();

jest.mock("../store/action/supplierLedgerAction", () => ({
    fetchSupplierLedger: (...args) => mockFetchSupplierLedger(...args),
    recordSupplierPayment: (...args) => mockRecordSupplierPayment(...args),
    updateSupplierOpeningBalance: (...args) => mockUpdateOpeningBalance(...args),
    applySupplierCredit: jest.fn(() => Promise.resolve({})),
    reversePurchasePayment: (...args) => mockReversePurchasePayment(...args),
    reversePurchaseAllocation: jest.fn(() => Promise.resolve({})),
    fetchPurchaseInfoDetail: (...args) => mockFetchPurchaseInfoDetail(...args),
    generateLedgerIdempotencyKey: () => "test-idem-key-123",
}));

import SupplierLedger from "../components/supplier/SupplierLedger";
import PurchasePaymentModal from "../components/purchase/PurchasePaymentModal";

const baseState = {
    frontSetting: { value: { currency_symbol: "$" } },
    allConfigData: {
        is_currency_right: "false",
        permissions: [
            "manage_suppliers",
            "edit_suppliers",
            "create_purchase",
            "edit_purchase",
        ],
    },
    paymentMethods: [{ id: 1, name: "Cash", attributes: { id: 1, name: "Cash" } }],
};

const makeStore = (state = baseState) => {
    const store = createStore((s = state) => s);
    store.dispatch = jest.fn((action) => (typeof action === "function" ? action(store.dispatch) : action));
    return store;
};

describe("Phase 3.3 Supplier Ledger & Purchase Payment Modal UI", () => {
    beforeEach(() => {
        mockFetchSupplierLedger.mockResolvedValue({
            supplier: {
                id: 12,
                name: "Apex Wholesale",
                email: "apex@test.local",
                phone: "555-0100",
                opening_balance: 300,
                opening_balance_type: "payable",
                opening_balance_date: "2026-12-01",
                opening_balance_notes: "OB Memo",
            },
            summary: {
                opening_balance: 300,
                opening_balance_type: "payable",
                opening_payable_due: 200,
                opening_advance_available: 0,
                purchases_accrued_total: 250,
                returns_completed_total: 50,
                cash_paid_total: 280,
                cash_refunded_total: 0,
                total_po_due: 70,
                deposit_held_on_open_orders: 0,
                credit_available: 50,
                statement_balance: 220,
                reconciliation_delta: 0,
                available_credit_sources: {
                    opening_advance: 0,
                    payments: [{ payment_id: 90, reference: "SPAY-90", available_amount: 50 }],
                    returns: [],
                },
                purchase_breakdown: {
                    "71": {
                        purchase_id: 71,
                        reference_code: "PU_0071",
                        date: "2026-12-10",
                        status: 1,
                        grand_total: 150,
                        paid_cash_amount: 80,
                        return_credit_amount: 0,
                        due_amount: 70,
                    },
                },
            },
            open_purchases: [
                {
                    purchase_id: 71,
                    reference_code: "PU_0071",
                    date: "2026-12-10",
                    due_amount: 70,
                },
            ],
            payments: [
                {
                    id: 90,
                    reference: "SPAY-90",
                    entry_type: "payment",
                    status: "posted",
                    payment_date: "2026-12-11",
                    payment_method_name: "Cash",
                    amount: 280,
                    allocated_amount: 230,
                    unallocated_amount: 50,
                    notes: "Batch pay",
                },
            ],
            allocations: [
                {
                    id: 140,
                    allocation_type: "payment",
                    target_type: "purchase",
                    purchase_id: 71,
                    purchase_reference: "PU_0071",
                    payment_reference: "SPAY-90",
                    amount: 80,
                    status: "posted",
                    notes: "First split",
                },
            ],
        });
        mockRecordSupplierPayment.mockResolvedValue({ payment: { id: 91 } });
        mockUpdateOpeningBalance.mockResolvedValue({ supplier: { id: 12 } });
        mockReversePurchasePayment.mockResolvedValue({});
        mockFetchPurchaseInfoDetail.mockResolvedValue({
            id: 71,
            supplier_id: 12,
            reference_code: "PU_0071",
            grand_total: 150,
            payment_summary: { paid_cash_amount: 80, return_credit_amount: 0, due_amount: 70 },
        });
    });

    test("renders SupplierLedger KPI summary, tabs, and submits payment with Idempotency-Key", async () => {
        const store = makeStore();
        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}}>
                    <MemoryRouter initialEntries={["/user/suppliers/12/ledger"]}>
                        <Routes>
                            <Route path="/user/suppliers/:id/ledger" element={<SupplierLedger />} />
                        </Routes>
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        await waitFor(() => expect(mockFetchSupplierLedger).toHaveBeenCalledWith("12"));
        expect(await screen.findByText(/Apex Wholesale — Supplier Ledger/i)).toBeInTheDocument();
        expect(screen.getByText(/Reconciled/i)).toBeInTheDocument();
        expect(screen.getAllByText("PU_0071").length).toBeGreaterThan(0);

        fireEvent.click(screen.getByRole("button", { name: /Record Payment \/ Advance/i }));
        fireEvent.click(await screen.findByRole("button", { name: /Post Payment/i }));

        await waitFor(() =>
            expect(mockRecordSupplierPayment).toHaveBeenCalledWith(
                "12",
                expect.objectContaining({
                    amount: 220,
                    payment_type: 1,
                }),
                "test-idem-key-123"
            )
        );
    });

    test("renders PurchasePaymentModal and posts payment for the selected purchase row", async () => {
        const store = makeStore();
        const onPaymentUpdated = jest.fn();

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}}>
                    <MemoryRouter>
                        <PurchasePaymentModal
                            show={true}
                            onHide={jest.fn()}
                            purchaseRow={{ id: 71, supplier_id: 12, reference_code: "PU_0071", grand_total: 150, due: 70 }}
                            currencySymbol="$"
                            onPaymentUpdated={onPaymentUpdated}
                        />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        await waitFor(() => expect(mockFetchPurchaseInfoDetail).toHaveBeenCalledWith(71));
        expect(await screen.findByText(/Purchase Settlement — PU_0071/i)).toBeInTheDocument();
        expect(screen.getByText("SPAY-90")).toBeInTheDocument();

        fireEvent.click(screen.getByRole("button", { name: /Record Payment/i }));
        await waitFor(() =>
            expect(mockRecordSupplierPayment).toHaveBeenCalledWith(
                12,
                expect.objectContaining({
                    amount: 70,
                    allocations: [{ target_type: "purchase", purchase_id: 71, amount: 70 }],
                }),
                "test-idem-key-123"
            )
        );
        expect(onPaymentUpdated).toHaveBeenCalled();
    });

    test("safely renders SupplierLedger and PurchasePaymentModal when paymentMethods initializes as {} object", async () => {
        const objectStateStore = makeStore({
            ...baseState,
            paymentMethods: {},
        });

        render(
            <Provider store={objectStateStore}>
                <IntlProvider locale="en" messages={{}}>
                    <MemoryRouter initialEntries={["/user/suppliers/12/ledger"]}>
                        <Routes>
                            <Route path="/user/suppliers/:id/ledger" element={<SupplierLedger />} />
                        </Routes>
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(await screen.findByText(/Apex Wholesale — Supplier Ledger/i)).toBeInTheDocument();
        fireEvent.click(screen.getByRole("button", { name: /Record Payment \/ Advance/i }));
        expect(await screen.findByRole("button", { name: /Post Payment/i })).toBeInTheDocument();
    });
});
