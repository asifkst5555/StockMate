import React from "react";
import fs from "fs";
import path from "path";
import { fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { MemoryRouter } from "react-router-dom";
import { IntlProvider } from "react-intl";
import ThemedSelect from "../shared/select/ThemedSelect";
import VariationEditorModal from "../components/product/VariationEditorModal";
import ProductWarehouseStockEditor from "../components/product/ProductWarehouseStockEditor";
import ImportWizardPage from "../components/importExport/ImportWizardPage";

jest.mock("../components/MasterLayout", () => ({ children }) => <div data-testid="master-layout">{children}</div>);

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    post: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    put: jest.fn(() => Promise.resolve({ data: { data: {} } })),
}));

const createMockStore = (extraState = {}) => ({
    getState: () => ({
        config: [],
        frontSetting: { value: { currency_symbol: "$" } },
        ...extraState,
    }),
    subscribe: () => () => {},
    dispatch: jest.fn(),
});

describe("Phase 4 — Global Dropdown, Modal & Table UI/UX Excellence", () => {
    test("ThemedSelect supports disabled options while preserving clean option objects for enabled options", () => {
        const handleChange = jest.fn();
        render(
            <ThemedSelect
                inputId="phase4-select"
                value="daily"
                options={[
                    { value: "daily", label: "Daily" },
                    { value: "weekly", label: "Weekly (Coming Soon)", isDisabled: true },
                    { value: "monthly", label: "Monthly" },
                ]}
                onChange={handleChange}
                menuPortal={false}
            />
        );

        const combobox = screen.getByRole("combobox");
        fireEvent.keyDown(combobox, { key: "ArrowDown" });

        expect(screen.getByText("Weekly (Coming Soon)")).toBeInTheDocument();
        fireEvent.click(screen.getByText("Weekly (Coming Soon)"));
        expect(handleChange).not.toHaveBeenCalled();

        fireEvent.click(screen.getByText("Monthly"));
        expect(handleChange).toHaveBeenCalledWith("monthly", { value: "monthly", label: "Monthly" });
    });

    test("VariationEditorModal uses ThemedSelect for pack size unit and status", () => {
        const store = createMockStore();
        const { container } = render(
            <Provider store={store}>
                <VariationEditorModal
                    show={true}
                    handleClose={jest.fn()}
                    mainProduct={{ id: 1, name: "Coffee" }}
                    variation={{
                        id: 10,
                        name: "Coffee 250g",
                        code: "COF-250",
                        product_price: 12,
                        product_cost: 6,
                        pack_size: 250,
                        pack_size_unit: "g",
                        is_active: true,
                    }}
                    config={[]}
                    onSaved={jest.fn()}
                />
            </Provider>
        );

        expect(container.querySelectorAll("select")).toHaveLength(0);
        expect(document.body.querySelectorAll(".sm-themed-select").length).toBeGreaterThanOrEqual(2);
    });

    test("ProductWarehouseStockEditor renders ThemedSelect for warehouse selection", () => {
        const store = createMockStore();
        const warehouses = [
            { id: 1, attributes: { name: "Main Warehouse" } },
            { id: 2, attributes: { name: "Outlet B" } },
        ];
        const mainProduct = {
            id: 5,
            attributes: {
                products: [
                    {
                        id: 51,
                        name: "Item A",
                        code: "ITM-A",
                        product_price: 10,
                        product_cost: 5,
                        warehouse_stocks: [
                            { warehouse_id: 1, quantity: 14 },
                            { warehouse_id: 2, quantity: 3 },
                        ],
                    },
                ],
            },
        };

        const { container } = render(
            <Provider store={store}>
                <ProductWarehouseStockEditor mainProduct={mainProduct} warehouses={warehouses} />
            </Provider>
        );

        expect(container.querySelectorAll("select")).toHaveLength(0);
        expect(container.querySelector(".sm-themed-select")).toBeInTheDocument();
        expect(screen.getByText("Main Warehouse")).toBeInTheDocument();
    });

    test("ImportWizardPage uses ThemedSelect for module, mode, and duplicate strategy", () => {
        const store = createMockStore({ stores: [] });
        const { container } = render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}}>
                    <MemoryRouter>
                        <ImportWizardPage />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );
        expect(container.querySelectorAll("select")).toHaveLength(0);
        expect(container.querySelectorAll(".sm-themed-select")).toHaveLength(3);
    });

    test("stockmate-theme.css defines Phase 4 global modal, ReactDataTable, and pagination orange rules", () => {
        const cssPath = path.resolve(__dirname, "../assets/css/stockmate-theme.css");
        const css = fs.readFileSync(cssPath, "utf8");

        expect(css).toContain("PHASE 4 — GLOBAL MODAL, TABLE & PAGINATION UI/UX EXCELLENCE");
        expect(css).toContain(".modal .modal-content");
        expect(css).toContain(".rdt_Table .rdt_TableHead .rdt_TableHeadRow");
        expect(css).toContain(".rdt_Table .rdt_TableBody .rdt_TableRow:hover");
        expect(css).toContain(".rdt_Pagination");
        expect(css).toContain(".page-item.active .page-link");
    });
});
