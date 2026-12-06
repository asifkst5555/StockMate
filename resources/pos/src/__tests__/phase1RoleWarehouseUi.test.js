import React from "react";
import { render, screen, fireEvent } from "@testing-library/react";
import "@testing-library/jest-dom";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";
import { Provider } from "react-redux";
import { createStore } from "redux";
import enMessages from "../locales/en.json";
import RoleForm from "../components/roles/RoleForm";

const mockStore = createStore((state = {}) => state);

describe("Phase 1 RoleForm Null Display Name & Selected Counter", () => {
    test("renders permissions with null display_name without crashing and updates selected counter", () => {
        const permissionsArray = [
            {
                id: 1,
                attributes: {
                    name: "manage_products",
                    display_name: null,
                    child_permissions: [
                        { id: 10, name: "view_products", selected: false },
                        { id: 11, name: "create_products", selected: false },
                    ],
                },
            },
            {
                id: 2,
                attributes: {
                    name: "manage_roles",
                    display_name: "Manage Roles",
                    child_permissions: [
                        { id: 20, name: "view_roles", selected: false },
                    ],
                },
            },
        ];

        render(
            <Provider store={mockStore}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={enMessages}>
                        <RoleForm addRolesData={jest.fn()} permissionsArray={permissionsArray} />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByText("manage_products")).toBeInTheDocument();
        expect(screen.getByText("Manage Roles")).toBeInTheDocument();
        expect(screen.getByTestId("role-selected-permissions-count")).toHaveTextContent("0 selected");

        const checkboxes = screen.getAllByRole("checkbox");
        // Check create_products (the last checkbox), which also auto-selects view_products
        fireEvent.click(checkboxes[checkboxes.length - 1]);
        expect(screen.getByTestId("role-selected-permissions-count")).toHaveTextContent("2 selected");
    });
});
