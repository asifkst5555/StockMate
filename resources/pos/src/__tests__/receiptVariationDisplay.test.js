import React from "react";
import { render } from "@testing-library/react";
import { IntlProvider } from "react-intl";
import PrintData from "../frontend/components/printModal/PrintData";
import PaymentSlipModal from "../frontend/components/paymentSlipModal/PaymentSlipModal";
import SalePaymentSlipModal from "../frontend/components/paymentSlipModal/SalePaymentSlipModal";
import PrintDataSales from "../components/sales/PrintDataSales";
import { prepareCartArray } from "../frontend/shared/PrepareCartArray";
import enMessages from "../locales/en.json";
import bnMessages from "../locales/bn.json";

describe("Receipt Variation Display across POS Modal, Browser Print, Sales Receipt Modal, and Sales Print", () => {
    const settingsAttrs = {
        store_name: "Lounge By Hishna",
        currency_symbol: "৳",
        show_logo_in_receipt: "0",
        show_product_code: "1",
        show_tax: "0",
        show_address: "0",
        show_email: "0",
        show_phone: "0",
        show_customer: "0",
        show_note: "0",
        show_barcode_in_receipt: "0",
    };

    const frontSetting = { value: { store_name: "Lounge By Hishna", store_logo: "" } };

    test("prepareCartArray preserves variation_name and variation_product without replacing with pack size", () => {
        const apiProducts = [
            {
                id: 2053,
                attributes: {
                    name: "Chicken Biryani",
                    code: "LBH-020",
                    product_price: 160,
                    product_cost: 100,
                    tax_type: 1,
                    order_tax: 0,
                    pack_size: 500,
                    pack_size_unit: "g",
                    product_unit: 1,
                    sale_unit: 1,
                    sale_unit_name: { short_name: "pc" },
                    stock: { quantity: 100 },
                    variation_product: { variation_type_name: "1:1" },
                },
            },
        ];

        const cart = prepareCartArray(apiProducts);
        expect(cart[0].variation_name).toBe("1:1");
        expect(cart[0].variation_product).toEqual({ variation_type_name: "1:1" });
    });

    test("PrintData and PaymentSlipModal show 1:1, 1:2, 1 pcs for variable products and omit variation for single products (EN & BN)", () => {
        const updateProducts = {
            reference_code: "SA_9001",
            grand_total: 480,
            tax_total: 0,
            discount: 0,
            shipping: 0,
            paid_amount: 480,
            cash_payment: 480,
            frontSetting,
            settings: { attributes: settingsAttrs },
            products: [
                {
                    name: "Chicken Biryani",
                    code: "LBH-020",
                    variation_name: "1:1",
                    price_type: "mrp",
                    quantity: 1,
                    product_price: 160,
                    net_unit_cost: 160,
                    tax_type: 1,
                    tax_value: 0,
                    tax_amount: 0,
                    discount_type: 1,
                    discount_amount: 0,
                    sale_unit_name: "pc",
                },
                {
                    name: "Chicken Biryani",
                    code: "LBH-021",
                    variation_name: "1:2",
                    price_type: "mrp",
                    quantity: 1,
                    product_price: 200,
                    net_unit_cost: 200,
                    tax_type: 1,
                    tax_value: 0,
                    tax_amount: 0,
                    discount_type: 1,
                    discount_amount: 0,
                    sale_unit_name: "pc",
                },
                {
                    name: "Cappuccino",
                    code: "LBH-067",
                    variation_name: "1 pcs",
                    price_type: "mrp",
                    quantity: 1,
                    product_price: 120,
                    net_unit_cost: 120,
                    tax_type: 1,
                    tax_value: 0,
                    tax_amount: 0,
                    discount_type: 1,
                    discount_amount: 0,
                    sale_unit_name: "pc",
                },
                {
                    name: "Plain Water",
                    code: "SW-001",
                    variation_name: "",
                    price_type: "mrp",
                    quantity: 1,
                    product_price: 20,
                    net_unit_cost: 20,
                    tax_type: 1,
                    tax_value: 0,
                    tax_amount: 0,
                    discount_type: 1,
                    discount_amount: 0,
                    sale_unit_name: "pc",
                },
            ],
        };

        // English PrintData
        const { container: enPrint } = render(
            <IntlProvider locale="en" messages={enMessages}>
                <PrintData
                    updateProducts={updateProducts}
                    settings={{ attributes: settingsAttrs }}
                    allConfigData={{}}
                    taxes={[]}
                    paymentType="Cash"
                />
            </IntlProvider>
        );
        expect(enPrint.textContent).toContain("Variation: 1:1");
        expect(enPrint.textContent).toContain("Variation: 1:2");
        expect(enPrint.textContent).toContain("Variation: 1 pcs");
        expect((enPrint.textContent.match(/Variation:/g) || []).length).toBe(3);

        // Bangla PrintData
        const { container: bnPrint } = render(
            <IntlProvider locale="bn" messages={bnMessages}>
                <PrintData
                    updateProducts={updateProducts}
                    settings={{ attributes: settingsAttrs }}
                    allConfigData={{}}
                    taxes={[]}
                    paymentType="Cash"
                />
            </IntlProvider>
        );
        expect(bnPrint.textContent).toContain("ভ্যারিয়েন্ট: 1:1");
        expect(bnPrint.textContent).toContain("ভ্যারিয়েন্ট: 1:2");
        expect(bnPrint.textContent).toContain("ভ্যারিয়েন্ট: 1 pcs");

        // POS PaymentSlipModal
        const { baseElement: modalBase } = render(
            <IntlProvider locale="en" messages={enMessages}>
                <PaymentSlipModal
                    modalShowPaymentSlip={true}
                    setModalShowPaymentSlip={() => {}}
                    updateProducts={updateProducts}
                    settings={{ attributes: settingsAttrs }}
                    frontSetting={frontSetting}
                    allConfigData={{}}
                    taxes={[]}
                    paymentDetails={{ attributes: { reference_code: "SA_111432" } }}
                    paymentType="Cash"
                    paymentTypeOption={1}
                    paymentStatus={1}
                    setPaymentValue={() => {}}
                    printPaymentReceiptPdf={() => {}}
                />
            </IntlProvider>
        );
        expect(modalBase.textContent).toContain("Variation: 1:1");
        expect(modalBase.textContent).toContain("Variation: 1:2");
        expect(modalBase.textContent).toContain("Variation: 1 pcs");
    });

    test("SalePaymentSlipModal and PrintDataSales render variation_type.name from sale_items", () => {
        const saleObj = {
            reference_code: "SA_111432",
            created_at: "2026-12-03",
            grand_total: 180,
            tax_amount: 0,
            discount: 0,
            shipping: 0,
            paid_amount: 180,
            payment_status: 1,
            payments: [{ payment_type: 1, amount: 180 }],
            sale_items: [
                {
                    quantity: 1,
                    product_price: 180,
                    net_unit_price: 180,
                    tax_type: 1,
                    tax_value: 0,
                    tax_amount: 0,
                    discount_type: 1,
                    discount_amount: 0,
                    price_type: "mrp",
                    sale_unit: { short_name: "pc" },
                    product: {
                        name: "Classic Beef Bhuna",
                        code: "LBH-002",
                        variation_product: {
                            variation_type: { name: "1:1" },
                        },
                    },
                },
            ],
        };

        const { baseElement: slipBase } = render(
            <IntlProvider locale="en" messages={enMessages}>
                <SalePaymentSlipModal
                    modalShowPaymentSlip={true}
                    setModalShowPaymentSlip={() => {}}
                    setIsShowPdf={() => {}}
                    updateProducts={saleObj}
                    settings={{ attributes: settingsAttrs }}
                    frontSetting={frontSetting}
                    allConfigData={{}}
                    taxes={[]}
                    paymentDetails={{ attributes: { reference_code: "SA_111432" } }}
                    paymentMethods={[{ id: 1, attributes: { name: "Cash" } }]}
                    printPaymentReceiptPdf={() => {}}
                />
            </IntlProvider>
        );
        expect(slipBase.textContent).toContain("Variation: 1:1");

        const { container: printSales } = render(
            <IntlProvider locale="en" messages={enMessages}>
                <PrintDataSales
                    updateProducts={saleObj}
                    settings={{ attributes: settingsAttrs }}
                    frontSetting={frontSetting}
                    allConfigData={{}}
                    taxes={[]}
                    paymentMethods={[{ id: 1, attributes: { name: "Cash" } }]}
                />
            </IntlProvider>
        );
        expect(printSales.textContent).toContain("Variation: 1:1");
    });
});
