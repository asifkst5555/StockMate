import React from "react";
import { render, screen } from "@testing-library/react";
import { IntlProvider } from "react-intl";
import PrintData from "../frontend/components/printModal/PrintData";
import PrintDataSales from "../components/sales/PrintDataSales";
import {
    THERMAL_80MM_PRINT_CSS,
    computeReceiptDueAmount,
    getCashierDisplayName,
} from "../shared/thermalReceiptStyles";

const messages = {
    "pos-sale.detail.invoice.info": "Invoice",
    "react-data-table.date.column.label": "Date",
    "globally.input.address.label": "Address",
    "globally.input.email.label": "Email",
    "pos-sale.detail.Phone.info": "Phone",
    "customer.title": "Customer",
    "price.title": "Price",
    "globally.detail.tax": "Tax",
    "pos-total-amount.title": "Total Amount",
    "pos-discount.title": "Discount",
    "pos.order-tax.title": "Order Tax",
    "pos.shipping.title": "Shipping",
    "pos-grand-total.title": "Grand Total",
    "pos.change-return.label": "Change",
    "globally.detail.paid": "Paid",
    "sale-Due.total.amount.title": "Due",
    "pos-payment-type.title": "Payment Type",
    "pos-paid-amount.title": "Paid Amount",
    "globally.detail.due": "Due",
    "payment-status.filter.unpaid.label": "Unpaid",
    "globally.input.note.label": "Note",
    "select.payment-type.label": "Payment Method",
};

describe("80mm Thermal Receipt Support", () => {
    beforeEach(() => {
        localStorage.clear();
        localStorage.setItem("first_name", "Rahim");
        localStorage.setItem("last_name", "Uddin");
    });

    test("thermal CSS enforces 80mm page size, 72mm content width, and monochrome logo", () => {
        expect(THERMAL_80MM_PRINT_CSS).toContain("size: 80mm auto");
        expect(THERMAL_80MM_PRINT_CSS).toContain("width: 72mm");
        expect(THERMAL_80MM_PRINT_CSS).toContain("grayscale(100%)");
    });

    test("computeReceiptDueAmount clamps overpayments to zero", () => {
        expect(computeReceiptDueAmount(100, 120)).toBe(0);
        expect(computeReceiptDueAmount(100, 60)).toBe(40);
        expect(computeReceiptDueAmount("invalid", null)).toBe(0);
    });

    test("getCashierDisplayName prefers explicit user_name and falls back to localStorage", () => {
        expect(getCashierDisplayName({ user_name: "Cashier One" })).toBe("Cashier One");
        expect(getCashierDisplayName({})).toBe("Rahim Uddin");
    });

    test("PrintData renders 80mm thermal layout, cashier, invoice ref, and clamped due", () => {
        const settingsAttrs = {
            currency_symbol: "$",
            show_logo_in_receipt: "1",
            show_address: "1",
            store_address: "123 Main St",
            show_email: "1",
            store_email: "pos@ddgbd.com",
            show_phone: "1",
            store_phone: "+8801700000000",
            show_customer: "1",
            show_product_code: "1",
            show_tax: "0",
            show_note: "1",
            notes: "Thank you for shopping!",
            show_barcode_in_receipt: "0",
        };
        const updateProducts = {
            reference_code: "SA_00123",
            customer_name: { label: "Walk-In Customer" },
            products: [
                {
                    name: "Coca-Cola 500ml",
                    code: "COK-500",
                    quantity: 2,
                    sale_unit_name: "pc",
                    net_unit_price: 50,
                    discount_type: 1,
                    discount_value: 0,
                    tax_type: 2,
                    tax_value: 0,
                },
            ],
            subTotal: 100,
            discount: 0,
            taxTotal: 0,
            shipping: 0,
            grandTotal: 100,
            paid_amount: 120,
            changeReturn: 20,
            payment_status: { value: 1 },
            settings: { attributes: settingsAttrs },
            frontSetting: { value: { store_logo: "https://pos.ddgbd.com/logo.png", store_name: "Demo Store" } },
        };

        const { container } = render(
            <IntlProvider locale="en" messages={messages}>
                <PrintData
                    updateProducts={updateProducts}
                    settings={{ attributes: settingsAttrs }}
                    allConfigData={{ date_format: "y-m-d" }}
                    paymentType="Cash"
                    paymentTypeOption={1}
                    taxes={[]}
                />
            </IntlProvider>
        );

        expect(container.querySelector(".print-data.thermal-80mm")).not.toBeNull();
        expect(container.querySelector("img.thermal-logo")).not.toBeNull();
        expect(screen.getAllByText("SA_00123").length).toBeGreaterThanOrEqual(1);
        expect(screen.getByText("Rahim Uddin")).toBeTruthy();
        expect(screen.getByText("Thank you for shopping!")).toBeTruthy();
        expect(container.textContent).not.toContain("-20.00");
    });

    test("PrintDataSales renders 80mm thermal layout, cashier, and clamped due on reprint", () => {
        const settingsAttrs = {
            currency_symbol: "$",
            show_logo_in_receipt: "1",
            show_address: "0",
            show_email: "0",
            show_phone: "0",
            show_customer: "1",
            show_product_code: "1",
            show_tax: "0",
            show_note: "1",
            notes: "Visit again!",
            show_barcode_in_receipt: "0",
        };
        const updateProducts = {
            reference_code: "SA_00999",
            receipt_no: "REC-999",
            user_name: "Sales Manager",
            created_at: "2026-12-01T12:00:00Z",
            customer_name: "Alice",
            sale_items: [
                {
                    product: { name: "Pepsi Can", code: "PEP-1", product_unit: 1 },
                    quantity: 1,
                    product_price: 50,
                    net_unit_price: 50,
                    discount_type: 1,
                    discount_value: 0,
                    discount_amount: 0,
                    tax_type: 2,
                    tax_value: 0,
                    tax_amount: 0,
                    sub_total: 50,
                    sale_unit: { short_name: "pc" },
                },
            ],
            sub_total: 50,
            discount: 0,
            tax_amount: 0,
            shipping: 0,
            grand_total: 50,
            paid_amount: 100,
            changeReturn: 50,
            payment_status: 1,
            payment_type: 1,
        };

        const { container } = render(
            <IntlProvider locale="en" messages={messages}>
                <PrintDataSales
                    updateProducts={updateProducts}
                    settings={{ attributes: settingsAttrs }}
                    frontSetting={{ value: { store_logo: "https://pos.ddgbd.com/logo.png", store_name: "Demo Store" } }}
                    allConfigData={{ date_format: "y-m-d" }}
                    taxes={[]}
                    paymentMethods={[{ id: 1, attributes: { name: "Cash" } }]}
                />
            </IntlProvider>
        );

        expect(container.querySelector(".print-data.thermal-80mm")).not.toBeNull();
        expect(container.querySelector("img.thermal-logo")).not.toBeNull();
        expect(screen.getAllByText("SA_00999").length).toBeGreaterThanOrEqual(1);
        expect(screen.getByText("Sales Manager")).toBeTruthy();
        expect(container.textContent).not.toContain("-50.00");
    });
});
