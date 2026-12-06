import React from "react";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { IntlProvider } from "react-intl";

global._ = require("lodash");
import ActionButton from "../shared/action-buttons/ActionButton";
import QuickPriceEditModal from "../components/product/QuickPriceEditModal";
import apiConfig from "../config/apiConfig";
import { Permissions } from "../constants";

let mockPermissions = [Permissions.MANAGE_PRODUCTS];

jest.mock("react-redux", () => ({
    useDispatch: () => jest.fn(),
    useSelector: jest.fn((selector) =>
        selector({
            allConfigData: { permissions: mockPermissions },
        })
    ),
}));

jest.mock("../hooks/useFormFieldConfig", () => () => ({
    isVisible: () => true,
}));

jest.mock("../config/apiConfig", () => ({
    patch: jest.fn(),
}));

describe("Product ActionButton & QuickPriceEditModal", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        mockPermissions = [Permissions.MANAGE_PRODUCTS];
    });

    test("ActionButton invokes View, Quick Edit Prices, Edit, and Delete handlers with exact item/id", () => {
        const goToDetailScreen = jest.fn();
        const onQuickPriceClick = jest.fn();
        const goToEditProduct = jest.fn();
        const onClickDeleteModel = jest.fn();
        const item = { id: 55, name: "Demo Item" };

        render(
            <IntlProvider locale="en" messages={{}}>
                <ActionButton
                    item={item}
                    isViewIcon={true}
                    goToDetailScreen={goToDetailScreen}
                    isQuickPriceMode={true}
                    onQuickPriceClick={onQuickPriceClick}
                    isEditMode={true}
                    goToEditProduct={goToEditProduct}
                    isDeleteMode={true}
                    onClickDeleteModel={onClickDeleteModel}
                />
            </IntlProvider>
        );

        fireEvent.click(screen.getByTitle(/globally\.view\.tooltip\.label/i));
        expect(goToDetailScreen).toHaveBeenCalledWith(55);

        const managePricingBtn = screen.getByTitle("Manage Pricing");
        expect(managePricingBtn).toHaveClass("text-info", "fs-3");
        expect(managePricingBtn.querySelector("svg.lucide-badge-dollar-sign")).toBeInTheDocument();
        fireEvent.click(managePricingBtn);
        expect(onQuickPriceClick).toHaveBeenCalledWith(item);

        fireEvent.click(screen.getByTitle(/globally\.edit-btn/i));
        expect(goToEditProduct).toHaveBeenCalledWith(item);

        fireEvent.click(screen.getByTitle(/globally\.delete\.tooltip\.label/i));
        expect(onClickDeleteModel).toHaveBeenCalledWith(item);
    });

    test("QuickPriceEditModal saves four prices for selected variation SKU and refreshes table", async () => {
        apiConfig.patch.mockResolvedValue({ data: { data: {} } });
        const onSuccess = jest.fn();
        const handleClose = jest.fn();

        const productRow = {
            id: 10,
            name: "Variable Shirt",
            code: "VAR-SHIRT",
            sub_products: [
                {
                    id: 101,
                    code: "VAR-SHIRT-S",
                    product_cost: 40,
                    product_price: 80,
                    showroom_price: 75,
                    wholesale_price: 65,
                    variation_type: { name: "Small" },
                },
                {
                    id: 102,
                    code: "VAR-SHIRT-L",
                    product_cost: 45,
                    product_price: 90,
                    showroom_price: null,
                    wholesale_price: 70,
                    variation_type: { name: "Large" },
                },
            ],
        };

        render(
            <QuickPriceEditModal
                show={true}
                handleClose={handleClose}
                productRow={productRow}
                onSuccess={onSuccess}
            />
        );

        // Switch to SKU 102 (Large) via searchable react-select dropdown
        const combo = screen.getByLabelText(/Select Product \/ Variation/i);
        fireEvent.keyDown(combo, { key: "ArrowDown", keyCode: 40 });
        await waitFor(() => {
            expect(screen.getByText("Variable Shirt — Large")).toBeInTheDocument();
        });
        fireEvent.click(screen.getByText("Variable Shirt — Large"));

        expect(screen.getByLabelText(/Costing/i)).toHaveValue(45);
        expect(screen.getByLabelText(/MRP/i)).toHaveValue(90);

        fireEvent.change(screen.getByLabelText(/MRP/i), { target: { value: "95" } });
        fireEvent.change(screen.getByLabelText(/Showroom Price/i), { target: { value: "88" } });

        fireEvent.click(screen.getByRole("button", { name: /Save Prices/i }));

        await waitFor(() => {
            expect(apiConfig.patch).toHaveBeenCalledWith("products/102/quick-prices", {
                product_cost: 45,
                product_price: 95,
                showroom_price: 88,
                wholesale_price: 70,
            });
            expect(onSuccess).toHaveBeenCalled();
            expect(handleClose).toHaveBeenCalled();
        });
    });

    test("QuickPriceEditModal hides Costing without cost permission and omits product_cost from payload", async () => {
        mockPermissions = [Permissions.EDIT_PRODUCTS];
        apiConfig.patch.mockResolvedValue({ data: { data: {} } });

        const productRow = {
            id: 20,
            name: "Single Item",
            code: "SGL-01",
            sub_products: [
                {
                    id: 201,
                    code: "SGL-01",
                    product_cost: 30,
                    product_price: 60,
                    showroom_price: null,
                    wholesale_price: null,
                },
            ],
        };

        render(
            <QuickPriceEditModal
                show={true}
                handleClose={jest.fn()}
                productRow={productRow}
                onSuccess={jest.fn()}
            />
        );

        expect(screen.queryByLabelText(/Costing/i)).not.toBeInTheDocument();

        fireEvent.change(screen.getByLabelText(/MRP/i), { target: { value: "65" } });
        fireEvent.click(screen.getByRole("button", { name: /Save Prices/i }));

        await waitFor(() => {
            expect(apiConfig.patch).toHaveBeenCalledWith("products/201/quick-prices", {
                product_price: 65,
                showroom_price: null,
                wholesale_price: null,
            });
        });
    });

    test("QuickPriceEditModal displays Bangla Parent + Variation with secondary SKU and supports search by variation/SKU", async () => {
        mockPermissions = [Permissions.EDIT_PRODUCTS, Permissions.MANAGE_PRODUCTS];
        const productRow = {
            id: 30,
            name: "চিয়া সিড",
            code: "HAF-CHIA",
            sub_products: [
                {
                    id: 301,
                    code: "HAF-0079",
                    product_code: "880079",
                    product_cost: 90,
                    product_price: 150,
                    showroom_price: 140,
                    wholesale_price: 130,
                    variation_product: { variation_type_name: "১০০ গ্রাম" },
                },
                {
                    id: 302,
                    code: "HAF-0080",
                    product_code: "880080",
                    product_cost: 210,
                    product_price: 340,
                    showroom_price: 320,
                    wholesale_price: 300,
                    variation_product: { variation_type_name: "২৫০ গ্রাম" },
                },
            ],
        };

        render(
            <QuickPriceEditModal
                show={true}
                handleClose={jest.fn()}
                productRow={productRow}
                onSuccess={jest.fn()}
            />
        );

        expect(screen.getAllByText("চিয়া সিড — ১০০ গ্রাম").length).toBeGreaterThanOrEqual(1);
        expect(screen.getAllByText(/SKU: HAF-0079/).length).toBeGreaterThanOrEqual(1);

        const combo = screen.getByLabelText(/Select Product \/ Variation/i);
        fireEvent.change(combo, { target: { value: "২৫০ গ্রাম" } });
        await waitFor(() => {
            expect(screen.getByText("চিয়া সিড — ২৫০ গ্রাম")).toBeInTheDocument();
        });

        fireEvent.click(screen.getByText("চিয়া সিড — ২৫০ গ্রাম"));
        expect(screen.queryByText("SKU: HAF-0079")).not.toBeInTheDocument();
        expect(screen.getAllByText(/SKU: HAF-0080/).length).toBeGreaterThanOrEqual(1);
        expect(screen.getByLabelText(/Costing/i)).toHaveValue(210);
        expect(screen.getByLabelText(/MRP/i)).toHaveValue(340);
    });
});
