import { prepareCartArray } from "../frontend/shared/PrepareCartArray";

const makeProduct = (taxType, orderTax = 10) => ({
    id: 101,
    attributes: {
        name: "Test Widget",
        code: "TW-101",
        stock_alert: 5,
        order_tax: orderTax,
        tax_type: taxType,
        product_price: 100,
        showroom_price: null,
        wholesale_price: null,
        product_cost: 60,
        product_unit: 1,
        sale_unit: 1,
        sale_unit_name: { short_name: "pc" },
        stock: { quantity: 10 },
        quantity_limit: 20,
    },
});

describe("prepareCartArray tax_type null-safety regression", () => {
    test("handles tax_type = null without crashing and preserves null", () => {
        const cart = prepareCartArray([makeProduct(null, 10)]);
        expect(cart).toHaveLength(1);
        expect(cart[0].tax_type).toBeNull();
        expect(cart[0].tax_amount).toBe(0);
    });

    test("preserves scalar tax_type = 1 and string '1' with exclusive tax calculation", () => {
        const numCart = prepareCartArray([makeProduct(1, 10)]);
        const strCart = prepareCartArray([makeProduct("1", 10)]);
        expect(numCart[0].tax_type).toBe(1);
        expect(numCart[0].tax_amount).toBe(10);
        expect(strCart[0].tax_type).toBe("1");
        expect(strCart[0].tax_amount).toBe(10);
    });

    test("preserves scalar tax_type = 2 and string '2' with inclusive tax calculation", () => {
        const numCart = prepareCartArray([makeProduct(2, 10)]);
        const strCart = prepareCartArray([makeProduct("2", 10)]);
        expect(numCart[0].tax_type).toBe(2);
        expect(numCart[0].tax_amount).toBe(9.09);
        expect(strCart[0].tax_type).toBe("2");
        expect(strCart[0].tax_amount).toBe(9.09);
    });

    test("preserves numeric conversion when tax_type is an object with .value", () => {
        const cart = prepareCartArray([makeProduct({ value: "2" }, 0), makeProduct({ value: 1 }, 0)]);
        expect(cart[0].tax_type).toBe(2);
        expect(cart[1].tax_type).toBe(1);
    });

    test("handles undefined tax_type without crashing", () => {
        const p = makeProduct(null, 0);
        delete p.attributes.tax_type;
        const cart = prepareCartArray([p]);
        expect(cart[0].tax_type).toBeNull();
    });
});
