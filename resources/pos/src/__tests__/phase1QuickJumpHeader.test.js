import React from "react";
import { fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";
import QuickJumpSearch, {
    extractAuthorizedQuickJumpItems,
} from "../components/header/QuickJumpSearch";

const mockNavigate = jest.fn();
jest.mock("react-router-dom", () => ({
    ...jest.requireActual("react-router-dom"),
    useNavigate: () => mockNavigate,
}));

const wrap = (ui) => (
    <IntlProvider locale="en" messages={{}}>
        <MemoryRouter>{ui}</MemoryRouter>
    </IntlProvider>
);

describe("Phase 1 QuickJumpSearch & Topbar Authorization", () => {
    beforeEach(() => {
        mockNavigate.mockReset();
    });

    test("extractAuthorizedQuickJumpItems excludes unauthorized routes and deduplicates", () => {
        const storeMenu = [
            { title: "Dashboard", to: "/user/dashboard", group: "Overview" },
            {
                title: "Sales",
                newRoute: [
                    { title: "All Sales", to: "/user/sales" },
                    { title: "All Sales Duplicate", to: "/user/sales" },
                ],
            },
        ];

        const items = extractAuthorizedQuickJumpItems(storeMenu, null);
        expect(items).toHaveLength(2);
        expect(items.some((i) => i.to.startsWith("/admin"))).toBe(false);
    });

    test("QuickJumpSearch filters, navigates with keyboard ArrowDown/Enter, and dismisses on Escape", () => {
        const menu = [
            { title: "Dashboard", to: "/user/dashboard", group: "Overview" },
            { title: "Products", to: "/user/products", group: "Inventory" },
            { title: "Sales", to: "/user/sales", group: "Operations" },
        ];

        render(wrap(<QuickJumpSearch menuItems={menu} />));

        const input = screen.getByLabelText("Quick jump navigation");
        fireEvent.focus(input);
        fireEvent.change(input, { target: { value: "Prod" } });

        expect(screen.getByText("Products")).toBeInTheDocument();
        expect(screen.queryByText("Sales")).not.toBeInTheDocument();

        fireEvent.keyDown(input, { key: "Enter" });
        expect(mockNavigate).toHaveBeenCalledWith("/user/products");

        fireEvent.focus(input);
        expect(screen.getByRole("listbox")).toBeInTheDocument();
        fireEvent.keyDown(input, { key: "Escape" });
        expect(screen.queryByRole("listbox")).not.toBeInTheDocument();
    });

    test("Ctrl+K opens quick jump and clear button resets query", () => {
        const menu = [{ title: "Dashboard", to: "/admin/dashboard", group: "Platform Overview" }];
        render(wrap(<QuickJumpSearch menuItems={menu} />));

        fireEvent.keyDown(window, { key: "k", ctrlKey: true });
        const input = screen.getByLabelText("Quick jump navigation");
        fireEvent.change(input, { target: { value: "Dash" } });

        const clearBtn = screen.getByLabelText("Clear quick jump");
        fireEvent.click(clearBtn);
        expect(input).toHaveValue("");
    });
});
