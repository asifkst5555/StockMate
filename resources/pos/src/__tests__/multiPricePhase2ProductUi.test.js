import React from "react";
import { render, screen, waitFor } from "@testing-library/react";
import {
    canViewProductCost,
    formatOptionalPrice,
    formatPriceTierSummary,
} from "../components/product/productPriceHelpers";
import { Permissions } from "../constants";
import useFormFieldConfig from "../hooks/useFormFieldConfig";
import apiBaseURL from "../config/apiConfig";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
}));

describe("Phase 2 Product Multi-Price Helpers", () => {
    const mockConfig = { is_currency_right: "false" };

    test("canViewProductCost allows authorized roles/permissions and blocks cashiers", () => {
        expect(canViewProductCost([])).toBe(false);
        expect(canViewProductCost(null)).toBe(false);
        expect(canViewProductCost([Permissions.MANAGE_POS_SCREEN, Permissions.MANAGE_SALE])).toBe(false);

        expect(canViewProductCost([Permissions.MANAGE_PRODUCTS])).toBe(true);
        expect(canViewProductCost([Permissions.MANAGE_PURCHASE])).toBe(true);
        expect(canViewProductCost([Permissions.MANAGE_REPORTS])).toBe(true);
    });

    test("formatOptionalPrice returns null for unconfigured values and formatted string for numbers", () => {
        expect(formatOptionalPrice(null, mockConfig, "$")).toBeNull();
        expect(formatOptionalPrice(undefined, mockConfig, "$")).toBeNull();
        expect(formatOptionalPrice("", mockConfig, "$")).toBeNull();
        expect(formatOptionalPrice("abc", mockConfig, "$")).toBeNull();

        expect(formatOptionalPrice(140.5, mockConfig, "$")).toContain("140.50");
    });

    test("formatPriceTierSummary handles single value, min-max variation range, and unconfigured SKUs", () => {
        expect(
            formatPriceTierSummary(
                [
                    { showroom_price: null, wholesale_price: null },
                    { showroom_price: "", wholesale_price: undefined },
                ],
                "showroom_price",
                mockConfig,
                "$"
            )
        ).toBeNull();

        const singleTier = formatPriceTierSummary(
            [{ showroom_price: 120 }, { showroom_price: 120 }],
            "showroom_price",
            mockConfig,
            "$"
        );
        expect(singleTier).toContain("120.00");
        expect(singleTier).not.toContain("-");

        const rangeTier = formatPriceTierSummary(
            [{ wholesale_price: 90 }, { wholesale_price: null }, { wholesale_price: 115 }],
            "wholesale_price",
            mockConfig,
            "$"
        );
        expect(rangeTier).toContain("90.00");
        expect(rangeTier).toContain("115.00");
        expect(rangeTier).toContain(" - ");
    });

    test("field visibility and RBAC remain independent for product_cost and optional prices", () => {
        const cashierPerms = [Permissions.MANAGE_POS_SCREEN, Permissions.MANAGE_SALE];
        const adminPerms = [Permissions.MANAGE_PRODUCTS];

        // Even when visibility for product_cost is true, cashier RBAC blocks cost
        const visibilityProductCost = true;
        expect(canViewProductCost(cashierPerms) && visibilityProductCost).toBe(false);
        expect(canViewProductCost(adminPerms) && visibilityProductCost).toBe(true);
    });

    test("useFormFieldConfig allows hiding and showing all four price fields independently", async () => {
        apiBaseURL.get.mockResolvedValueOnce({
            data: {
                data: {
                    fields: {
                        product_cost: { is_visible: false, is_required: false, is_protected: false },
                        product_price: { is_visible: false, is_required: false, is_protected: false },
                        showroom_price: { is_visible: false, is_required: false, is_protected: false },
                        wholesale_price: { is_visible: true, is_required: true, is_protected: false },
                    },
                },
            },
        });

        const VisibilityProbe = () => {
            const { isVisible, isRequired, loading } = useFormFieldConfig("product");
            if (loading) return <div>loading</div>;
            return (
                <div>
                    <span data-testid="vis-cost">{String(isVisible("product_cost"))}</span>
                    <span data-testid="vis-mrp">{String(isVisible("product_price"))}</span>
                    <span data-testid="vis-showroom">{String(isVisible("showroom_price"))}</span>
                    <span data-testid="vis-wholesale">{String(isVisible("wholesale_price"))}</span>
                    <span data-testid="req-wholesale">{String(isRequired("wholesale_price"))}</span>
                </div>
            );
        };

        render(<VisibilityProbe />);
        await waitFor(() => expect(screen.getByTestId("vis-cost")).toBeTruthy());

        expect(screen.getByTestId("vis-cost").textContent).toBe("false");
        expect(screen.getByTestId("vis-mrp").textContent).toBe("false");
        expect(screen.getByTestId("vis-showroom").textContent).toBe("false");
        expect(screen.getByTestId("vis-wholesale").textContent).toBe("true");
        expect(screen.getByTestId("req-wholesale").textContent).toBe("true");
    });
});
