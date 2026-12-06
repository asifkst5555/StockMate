import React, { useState } from "react";
import { Provider } from "react-redux";
import { createStore } from "redux";
import { fireEvent, render, screen } from "@testing-library/react";
import { IntlProvider } from "react-intl";
import ProductCartList from "../frontend/components/cart-product/ProductCartList";
import { prepareCartArray } from "../frontend/shared/PrepareCartArray";
import {
    PRICE_TYPES,
    applyPriceTypeToCartItem,
    formatPriceTypeLabel,
    getAvailablePriceOptions,
} from "../frontend/shared/PosMultiPriceHelpers";
import { calculateProductCost } from "../frontend/shared/SharedMethod";

const store = createStore(() => ({}));

const messages = {
    "pos.product-quantity-error.message": "Quantity exceeds stock",
    "sale.product-qty.limit.validate.message": "Quantity limit exceeded",
};

const makeApiProduct = (id, name, code, mrp, showroom, wholesale) => ({
    id,
    attributes: {
        name,
        code,
        stock_alert: 5,
        order_tax: 10,
        tax_type: 1,
        product_price: mrp,
        showroom_price: showroom,
        wholesale_price: wholesale,
        product_unit: 1,
        sale_unit: 1,
        sale_unit_name: { short_name: "pc" },
        stock: { quantity: 20 },
        quantity_limit: 50,
    },
});

describe("Phase 3 POS Multi-Price Cart & Selection", () => {
    test("prepareCartArray defaults to MRP and stores independent variation SKU prices", () => {
        const skuA = makeApiProduct(1, "Shirt S", "SH-S", 120, 110, 95);
        const skuB = makeApiProduct(2, "Shirt L", "SH-L", 150, null, 130);

        const cart = prepareCartArray([skuA, skuB]);
        expect(cart).toHaveLength(2);

        expect(cart[0].price_type).toBe(PRICE_TYPES.MRP);
        expect(cart[0].mrp_price).toBe(120);
        expect(cart[0].showroom_price).toBe(110);
        expect(cart[0].wholesale_price).toBe(95);
        expect(cart[0].product_price).toBe(120);

        expect(cart[1].price_type).toBe(PRICE_TYPES.MRP);
        expect(cart[1].showroom_price).toBeNull();
        expect(cart[1].wholesale_price).toBe(130);
    });

    test("applyPriceTypeToCartItem blocks unconfigured tier and recalculates discount/tax for valid tier", () => {
        const skuB = prepareCartArray([makeApiProduct(2, "Shirt L", "SH-L", 150, null, 130)])[0];
        skuB.discount_type = 1; // 10%
        skuB.discount_value = 10;

        // Unavailable tier is blocked with clear message
        const blocked = applyPriceTypeToCartItem(skuB, PRICE_TYPES.SHOWROOM);
        expect(blocked.ok).toBe(false);
        expect(blocked.error).toContain("Showroom price is not configured");
        expect(blocked.item.price_type).toBe(PRICE_TYPES.MRP);

        // Wholesale tier updates price, discount, and tax
        const updated = applyPriceTypeToCartItem(skuB, PRICE_TYPES.WHOLESALE);
        expect(updated.ok).toBe(true);
        expect(updated.item.price_type).toBe(PRICE_TYPES.WHOLESALE);
        expect(updated.item.product_price).toBe(130);
        expect(updated.item.net_unit_cost).toBe(130);
        expect(updated.item.discount_amount).toBe(13); // 10% of 130
        expect(updated.item.tax_amount).toBe(11.7); // 10% exclusive of 117
        expect(calculateProductCost(updated.item)).toBeCloseTo(128.7, 2);
    });

    test("ProductCartList supports independent per-item price selection, preserves tier on qty change, and updates grand total", () => {
        const posAllProducts = [
            makeApiProduct(1, "Item One", "IT-1", 100, 90, 80),
            makeApiProduct(2, "Item Two", "IT-2", 200, null, 160),
        ];
        const initialCart = prepareCartArray(posAllProducts).map((item) => ({
            ...item,
            tax_value: 0,
            tax_amount: 0,
        }));

        const CartHarness = () => {
            const [items, setItems] = useState(initialCart);
            const grandTotal = items.reduce(
                (sum, item) => sum + calculateProductCost(item) * item.quantity,
                0
            );

            return (
                <Provider store={store}>
                    <IntlProvider locale="en" messages={messages}>
                        <table>
                            <tbody>
                                {items.map((item, idx) => (
                                    <ProductCartList
                                        key={item.id}
                                        singleProduct={item}
                                        index={idx}
                                        posAllProducts={posAllProducts}
                                        setUpdateProducts={setItems}
                                        onClickUpdateItemInCart={jest.fn()}
                                        onDeleteCartItem={jest.fn()}
                                        frontSetting={{ value: { currency_symbol: "$" } }}
                                        allConfigData={{ is_currency_right: "false" }}
                                    />
                                ))}
                            </tbody>
                        </table>
                        <div data-testid="grand-total">{grandTotal.toFixed(2)}</div>
                        <div data-testid="checkout-payload">
                            {JSON.stringify(items.map((i) => ({ id: i.id, price_type: i.price_type, qty: i.quantity })))}
                        </div>
                    </IntlProvider>
                </Provider>
            );
        };

        render(<CartHarness />);

        // Initial total: 100 + 200 = 300.00
        expect(screen.getByTestId("grand-total").textContent).toBe("300.00");

        // Item Two's Showroom option must be disabled
        const selectTwo = screen.getByTestId("cart-price-select-2");
        const showroomOptTwo = Array.from(selectTwo.options).find((o) => o.value === "showroom");
        expect(showroomOptTwo.disabled).toBe(true);

        // Change Item One to Wholesale ($80) -> Item Two stays MRP ($200), total = 280.00
        fireEvent.change(screen.getByTestId("cart-price-select-1"), {
            target: { value: "wholesale" },
        });
        expect(screen.getByTestId("cart-price-badge-1").textContent).toBe("Wholesale");
        expect(screen.getByTestId("cart-price-badge-2").textContent).toBe("MRP");
        expect(screen.getByTestId("grand-total").textContent).toBe("280.00");

        // Increase Item One quantity to 2 -> preserves Wholesale ($80 * 2 + $200 = $360.00)
        const plusButtons = screen.getAllByText("+");
        fireEvent.click(plusButtons[0]);
        expect(screen.getByTestId("cart-price-badge-1").textContent).toBe("Wholesale");
        expect(screen.getByTestId("grand-total").textContent).toBe("360.00");

        // Checkout payload carries correct per-item price_type
        const payload = JSON.parse(screen.getByTestId("checkout-payload").textContent);
        expect(payload).toEqual([
            { id: 1, price_type: "wholesale", qty: 2 },
            { id: 2, price_type: "mrp", qty: 1 },
        ]);
    });

    test("formatPriceTypeLabel preserves null for legacy sales and formats known tiers", () => {
        expect(formatPriceTypeLabel(null)).toBeNull();
        expect(formatPriceTypeLabel(undefined)).toBeNull();
        expect(formatPriceTypeLabel("mrp")).toBe("MRP");
        expect(formatPriceTypeLabel("showroom")).toBe("Showroom");
        expect(formatPriceTypeLabel("wholesale")).toBe("Wholesale");
        expect(getAvailablePriceOptions({ product_price: 100 }).map((o) => o.available)).toEqual([true, false, false]);
    });
});
