import fs from "fs";
import path from "path";
import React from "react";
import "@testing-library/jest-dom";
import { render, screen } from "@testing-library/react";
import { IntlProvider } from "react-intl";
import enMessages from "../locales/en.json";
import { Provider } from "react-redux";
import { createStore } from "redux";
import { MemoryRouter } from "react-router-dom";
import CashPaymentModel from "../frontend/components/cart-product/paymentModel/CashPaymentModel";
import {
    computeCashAndSplitAllocation,
    isCashPaymentDetail,
} from "../frontend/shared/cashPaymentAllocation";

describe("Phase A Cash Drawer & Checkout Allocation Foundations", () => {
    it("allocates single cash over-tender with exact change and zero float drift", () => {
        const res = computeCashAndSplitAllocation(
            [
                {
                    amount: "1500",
                    payment_type: { value: 1, label: "Cash", drawer_impact_type: "cash" },
                },
            ],
            1350
        );

        expect(res.nonCashExceedsTotal).toBe(false);
        expect(res.totalTenderedAmount).toBe(1500);
        expect(res.totalAppliedAmount).toBe(1350);
        expect(res.totalChangeAmount).toBe(150);
        expect(res.paymentDetailsPayload[0].amount).toBe(1350);
        expect(res.paymentDetailsPayload[0].tendered_amount).toBe(1500);
        expect(res.paymentDetailsPayload[0].change_amount).toBe(150);
    });

    it("supports multi-payment Card + over-tendered Cash checkout cleanly", () => {
        const res = computeCashAndSplitAllocation(
            [
                {
                    amount: "500",
                    payment_type: { value: 2, label: "Card", drawer_impact_type: "non_cash" },
                },
                {
                    amount: "1000",
                    payment_type: { value: 1, label: "Cash", drawer_impact_type: "cash" },
                },
            ],
            1350
        );

        expect(res.nonCashExceedsTotal).toBe(false);
        expect(res.totalTenderedAmount).toBe(1500);
        expect(res.totalAppliedAmount).toBe(1350);
        expect(res.totalChangeAmount).toBe(150);
        expect(res.paymentDetailsPayload[0].amount).toBe(500);
        expect(res.paymentDetailsPayload[0].change_amount).toBe(0);
        expect(res.paymentDetailsPayload[1].amount).toBe(850);
        expect(res.paymentDetailsPayload[1].tendered_amount).toBe(1000);
        expect(res.paymentDetailsPayload[1].change_amount).toBe(150);
    });

    it("flags non-cash split overpayment exceeding invoice total", () => {
        const res = computeCashAndSplitAllocation(
            [
                {
                    amount: "1400",
                    payment_type: { value: 2, label: "Card", drawer_impact_type: "non_cash" },
                },
                {
                    amount: "100",
                    payment_type: { value: 1, label: "Cash", drawer_impact_type: "cash" },
                },
            ],
            1350
        );

        expect(res.nonCashExceedsTotal).toBe(true);
    });

    it("detects localized cash methods and explicit drawer_impact_type", () => {
        expect(isCashPaymentDetail({ payment_type: { label: "Efectivo" } })).toBe(true);
        expect(
            isCashPaymentDetail({
                payment_type: { label: "Petty Counter", drawer_impact_type: "cash" },
            })
        ).toBe(true);
        expect(
            isCashPaymentDetail({
                payment_type: { label: "bKash", drawer_impact_type: "non_cash" },
            })
        ).toBe(false);
    });

    it("renders CashPaymentModel multi-payment change calculation without blocking cash over-tender", () => {
        const store = createStore(() => ({}));
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={enMessages}>
                        <CashPaymentModel
                            cashPayment={true}
                            handleCashPayment={jest.fn()}
                            cashPaymentValue={{
                                notes: "",
                                payment_status: { value: 1, label: "Paid" },
                                payment_details: [
                                    {
                                        amount: "500",
                                        payment_type: { value: 2, label: "Card", drawer_impact_type: "non_cash" },
                                    },
                                    {
                                        amount: "1000",
                                        payment_type: { value: 1, label: "Cash", drawer_impact_type: "cash" },
                                    },
                                ],
                            }}
                            onPaymentStatusChange={jest.fn()}
                            onChangeInput={jest.fn()}
                            onCashPayment={jest.fn()}
                            grandTotal="1350.00"
                            totalQty="1.00"
                            cartItemValue={{ discount: 0, shipping: 0, tax: 0 }}
                            taxTotal="0.00"
                            settings={{ attributes: { currency: "৳" } }}
                            subTotal="1350.00"
                            errors={{}}
                            paymentTypeDefaultValue={[
                                { value: 1, label: "Cash", drawer_impact_type: "cash" },
                            ]}
                            paymentTypeFilterOptions={[]}
                            onChangeReturnChange={jest.fn()}
                            handlePaymentDetailChange={jest.fn()}
                            handleAddPayment={jest.fn()}
                            handleRemovePayment={jest.fn()}
                            isSubmitting={false}
                        />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByText("150.00")).toBeInTheDocument();
        expect(screen.queryByText(/exceed the total/i)).not.toBeInTheDocument();
    });

    it("removes legacy permissions.length === 1 restriction on PosRegisterModel in PosMainPage", () => {
        const posMainSrc = fs.readFileSync(
            path.join(process.cwd(), "resources/pos/src/frontend/components/PosMainPage.js"),
            "utf8"
        );

        expect(posMainSrc).not.toContain("allConfigData?.permissions?.length === 1");
        expect(posMainSrc).toContain("pos_cash_drawer_enabled");
        expect(posMainSrc).toContain("computeCashAndSplitAllocation");
    });
});
