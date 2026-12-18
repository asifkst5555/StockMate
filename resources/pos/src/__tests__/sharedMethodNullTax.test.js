import { calculateTax, calculateProductCost } from "../frontend/shared/SharedMethod";

const makeCartItem = (taxType, taxValue = 10, netUnitCost = 100, discountValue = 0, discountType = 1) => ({
    net_unit_cost: netUnitCost,
    discount_type: discountType,
    discount_value: discountValue,
    tax_type: taxType,
    tax_value: taxValue,
});

describe("SharedMethod calculateTax & calculateProductCost null-tax regression", () => {
    test("tax_type = null returns base numeric amount (zero tax, finite number, no NaN)", () => {
        const item = makeCartItem(null, 10, 100);
        const taxResult = calculateTax(item, 100);
        const costResult = calculateProductCost(item);

        expect(typeof taxResult).toBe("number");
        expect(Number.isFinite(taxResult)).toBe(true);
        expect(taxResult).toBe(100);

        expect(typeof costResult).toBe("number");
        expect(Number.isFinite(costResult)).toBe(true);
        expect(costResult).toBe(100);
    });

    test("tax_type = undefined returns base numeric amount without NaN or object", () => {
        const item = makeCartItem(undefined, 10, 100);
        expect(calculateTax(item, 100)).toBe(100);
        expect(calculateProductCost(item)).toBe(100);
    });

    test("tax_type = 1 and '1' preserve exclusive tax calculation", () => {
        expect(calculateTax(makeCartItem(1, 10, 100), 100)).toBe(110);
        expect(calculateTax(makeCartItem("1", 10, 100), 100)).toBe(110);
        expect(calculateProductCost(makeCartItem(1, 10, 100))).toBe(110);
        expect(calculateProductCost(makeCartItem("1", 10, 100))).toBe(110);
    });

    test("tax_type = 2 and '2' preserve inclusive tax calculation", () => {
        expect(calculateTax(makeCartItem(2, 10, 100), 100)).toBe(100);
        expect(calculateTax(makeCartItem("2", 10, 100), 100)).toBe(100);
        expect(calculateProductCost(makeCartItem(2, 10, 100))).toBe(100);
        expect(calculateProductCost(makeCartItem("2", 10, 100))).toBe(100);
    });
});
