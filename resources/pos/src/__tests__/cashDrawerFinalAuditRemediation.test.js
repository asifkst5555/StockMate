import React from "react";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { IntlProvider } from "react-intl";
import { Provider } from "react-redux";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { applyMiddleware, createStore } from "redux";
import thunk from "redux-thunk";
import apiConfig from "../config/apiConfig";
import { downloadUniversalPdf } from "../shared/documents/UniversalPdfDownload";
import DocumentActionMenu from "../shared/documents/DocumentActionMenu";
import SaleDetails from "../components/sales/SaleDetails";
import { PRINT_FORMATS } from "../shared/documents/PrintSettings";

jest.mock("../config/apiConfig", () => ({
    __esModule: true,
    default: {
        get: jest.fn(),
        post: jest.fn(),
    },
}));

jest.mock("../components/MasterLayout", () => ({
    __esModule: true,
    default: ({ children }) => <div data-testid="mock-master-layout">{children}</div>,
}));

jest.mock("../components/header/HeaderTitle", () => () => null);
jest.mock("../shared/tab-title/TabTitle", () => () => null);
jest.mock("../shared/components/loaders/TopProgressBar", () => () => null);

const MESSAGES = {
    "sale.details.title": "Sale Details",
    "globally.detail.reference": "Reference",
    "globally.detail.status": "Status",
    "warehouse.title": "Warehouse",
    "globally.detail.payment.status": "Payment Status",
    "globally.detail.paid": "Paid",
    "globally.detail.grand.total": "Grand Total",
    "globally.detail.order.tax": "Order Tax",
    "globally.detail.discount": "Discount",
    "globally.detail.shipping": "Shipping",
    "globally.detail.payment.details": "Payment Details",
    "globally.detail.order.summary": "Order Summary",
    "globally.detail.customer.info": "Customer Info",
    "globally.detail.company.info": "Company Info",
    "globally.detail.invoice.info": "Invoice Info",
    "globally.detail.net-unit-price": "Net Unit Price",
    "globally.detail.quantity": "Quantity",
    "globally.detail.unit-price": "Unit Price",
    "globally.detail.discount": "Discount",
    "globally.detail.tax": "Tax",
    "globally.detail.subtotal": "Subtotal",
    "product.title": "Product",
    "select.payment-type.label": "Payment Method",
    "react-data-table.date.column.label": "Date",
    "status.filter.received.label": "Received",
};

const makeStore = (saleDetailsOverride = {}) => {
    const state = {
        frontSetting: {
            value: {
                company_name: "Alpha Store",
                currency_symbol: "৳",
            },
        },
        allConfigData: {},
        saleDetails: {
            id: 55,
            reference_code: "SA-55",
            date: "2026-12-25",
            status: 1,
            payment_status: 1,
            tax_rate: 0,
            tax_amount: 0,
            discount: 0,
            shipping: 0,
            grand_total: 400,
            paid_amount: 400,
            customer: { name: "Walk-in" },
            warehouse: { name: "Main" },
            sale_items: [],
            payment_allocations: [
                {
                    id: 10,
                    payment_date: "2026-12-25",
                    reference: "PAY-10",
                    payment_method_name: "Cash",
                    is_cash: true,
                    amount_applied: 400,
                    cash_tendered: 500,
                    change_returned: 100,
                    payment_status_label: "Paid",
                    lifecycle_state: "posted",
                },
            ],
            payment_summary: {
                grand_total: 400,
                applied_total: 400,
                cash_tendered_total: 500,
                change_returned_total: 100,
                due_amount: 0,
            },
            cash_counts: [
                {
                    id: 1,
                    context: "checkout_tendered",
                    currency_symbol: "৳",
                    total_amount: 500,
                    items: [{ id: 1, display_label: "৳500", quantity: 1, subtotal: 500 }],
                },
            ],
            ...saleDetailsOverride,
        },
    };
    return createStore((s = state) => s, applyMiddleware(thunk));
};

describe("P2-01 Universal PDF denomination export", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        apiConfig.get.mockResolvedValue({ data: { data: {} } });
        apiConfig.post.mockResolvedValue({ data: { data: { pdf_url: "https://example.test/sale-55.pdf" } } });
    });

    test("downloadUniversalPdf omits include_denominations by default and passes include_denominations=1 when enabled", async () => {
        await downloadUniversalPdf({
            documentType: "sale",
            documentId: 55,
            format: PRINT_FORMATS.A4,
            documentData: { title: "SALES INVOICE", reference: "SA-55" },
        });

        expect(apiConfig.post).toHaveBeenNthCalledWith(1, "documents/pdf", {
            document_type: "sale",
            document_id: 55,
            store_id: null,
            format: "a4",
            document_data: { title: "SALES INVOICE", reference: "SA-55" },
        });

        await downloadUniversalPdf({
            documentType: "sale",
            documentId: 55,
            format: PRINT_FORMATS.A4,
            documentData: { title: "SALES INVOICE", reference: "SA-55" },
            includeDenominations: true,
        });

        expect(apiConfig.post).toHaveBeenNthCalledWith(2, "documents/pdf?include_denominations=1", {
            document_type: "sale",
            document_id: 55,
            store_id: null,
            format: "a4",
            document_data: { title: "SALES INVOICE", reference: "SA-55" },
            include_denominations: 1,
        });
    });

    test("DocumentActionMenu forwards includeDenominations to Save as PDF", async () => {
        render(
            <DocumentActionMenu
                documentType="sale"
                documentId={55}
                includeDenominations={true}
                documentData={{ title: "SALES INVOICE", reference: "SA-55", items: [] }}
            />
        );

        fireEvent.click(screen.getByRole("button", { name: /Save as PDF/i }));
        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "documents/pdf?include_denominations=1",
                expect.objectContaining({
                    document_type: "sale",
                    document_id: 55,
                    include_denominations: 1,
                })
            );
        });
    });

    test("SaleDetails sends include_denominations=1 on Save as PDF when denomination breakdown is toggled on", async () => {
        const store = makeStore();
        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={MESSAGES}>
                    <MemoryRouter initialEntries={["/user/sales/detail/55"]}>
                        <Routes>
                            <Route path="/user/sales/detail/:id" element={<SaleDetails />} />
                        </Routes>
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        // Toggle Cash Denomination Breakdown on
        fireEvent.click(screen.getByTestId("toggle-denomination-breakdown"));
        expect(screen.getByTestId("denomination-breakdown-panel")).toBeInTheDocument();

        fireEvent.click(screen.getByRole("button", { name: /Save as PDF/i }));
        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "documents/pdf?include_denominations=1",
                expect.objectContaining({
                    document_type: "sale",
                    document_id: 55,
                    include_denominations: 1,
                })
            );
        });
    });
});
