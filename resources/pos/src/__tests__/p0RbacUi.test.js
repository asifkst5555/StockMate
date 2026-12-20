import React from "react";
import { render, screen, fireEvent, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";
import { Provider } from "react-redux";
import { createStore, applyMiddleware } from "redux";
import thunk from "redux-thunk";
import enMessages from "../locales/en.json";
import RoleForm from "../components/roles/RoleForm";
import UserForm from "../components/users/UserForm";
import apiConfig from "../config/apiConfig";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    patch: jest.fn(),
    put: jest.fn(),
    delete: jest.fn(),
}));

describe("P0 RBAC Frontend Security & Role-First Provisioning", () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    test("RoleForm submits flat canonical integer permission IDs without nested child_permission", () => {
        const addRolesData = jest.fn();
        const permissionsArray = [
            {
                id: 92,
                attributes: {
                    name: "manage_products",
                    display_name: "Manage Products",
                    child_permissions: [
                        { id: 31, name: "view_products", selected: false },
                        { id: 29, name: "create_products", selected: false },
                    ],
                },
            },
        ];

        const store = createStore((state = {}) => state);
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={enMessages}>
                        <RoleForm addRolesData={addRolesData} permissionsArray={permissionsArray} />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        fireEvent.change(screen.getByPlaceholderText(enMessages["globally.input.name.placeholder.label"]), {
            target: { name: "name", value: "CatalogViewer" },
        });

        const checkboxes = screen.getAllByRole("checkbox");
        // Check create_products (auto-checks view_products in UI, never includes manage_products=92)
        fireEvent.click(checkboxes[checkboxes.length - 1]);

        const saveBtn = screen.getByDisplayValue(enMessages["globally.save-btn"]);
        fireEvent.click(saveBtn);

        expect(addRolesData).toHaveBeenCalledTimes(1);
        const submitted = addRolesData.mock.calls[0][0];
        expect(submitted.permissions).toEqual(expect.arrayContaining([29, 31]));
        expect(submitted.permissions).not.toContain(92);
        submitted.permissions.forEach((item) => {
            expect(typeof item).toBe("number");
        });
    });

    test("UserForm renders Create Role First gate and disables submission when no assignable active role exists", async () => {
        apiConfig.get.mockResolvedValue({
            data: {
                data: [],
                meta: {
                    roles_permission_enabled: true,
                    requires_create_role_first: true,
                    mode: "custom_roles",
                },
            },
        });

        const store = createStore(
            (state = { roles: [], stores: [{ id: 1, attributes: { name: "Main", status: 1 } }], frontSetting: {} }, action) => {
                if (action.type === "FETCH_ALL_ROLES") {
                    return { ...state, roles: action.payload };
                }
                return state;
            },
            applyMiddleware(thunk)
        );

        const addUserData = jest.fn();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={enMessages}>
                        <UserForm addUserData={addUserData} isCreate={true} />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith("roles/assignable");
            expect(screen.getByTestId("create-role-first-banner")).toBeInTheDocument();
        });

        const submitButton = screen.getByRole("button", { name: enMessages["globally.save-btn"] });
        expect(submitButton).toBeDisabled();
        expect(addUserData).not.toHaveBeenCalled();
    });
});
