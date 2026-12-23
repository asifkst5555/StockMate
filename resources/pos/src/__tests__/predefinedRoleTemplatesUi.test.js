import React from "react";
import { render, screen, fireEvent, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";
import { Provider } from "react-redux";
import { createStore, applyMiddleware } from "redux";
import thunk from "redux-thunk";
import enMessages from "../locales/en.json";
import UserForm from "../components/users/UserForm";
import RoleForm from "../components/roles/RoleForm";
import apiConfig from "../config/apiConfig";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    patch: jest.fn(),
    put: jest.fn(),
    delete: jest.fn(),
}));

const sampleRolesPayload = [
    {
        id: 101,
        type: "roles",
        attributes: {
            name: "system_preset_admin",
            display_name: "Admin",
            description: "Full store administration including product deletion.",
            template_key: "admin",
            is_system_preset: true,
            permission_names: ["view_products", "create_products", "delete_products", "manage_users"],
            permission_ids: [31, 29, 32, 95],
            permission_groups: [
                {
                    category: "Catalog & Products",
                    permissions: [
                        { id: 31, name: "view_products", display_name: "View Products" },
                        { id: 29, name: "create_products", display_name: "Create Products" },
                        { id: 32, name: "delete_products", display_name: "Delete Products" },
                    ],
                },
            ],
        },
    },
    {
        id: 102,
        type: "roles",
        attributes: {
            name: "system_preset_manager",
            display_name: "Manager",
            description: "Operational management without deleting products.",
            template_key: "manager",
            is_system_preset: true,
            permission_names: ["view_products", "create_products", "view_operational_reports"],
            permission_ids: [31, 29, 112],
            permission_groups: [
                {
                    category: "Catalog & Products",
                    permissions: [
                        { id: 31, name: "view_products", display_name: "View Products" },
                        { id: 29, name: "create_products", display_name: "Create Products" },
                    ],
                },
                {
                    category: "Reports & Analytics",
                    permissions: [
                        { id: 112, name: "view_operational_reports", display_name: "View Operational Reports" },
                    ],
                },
            ],
        },
    },
    {
        id: 103,
        type: "roles",
        attributes: {
            name: "system_preset_pos_operator",
            display_name: "POS Operator / Cashier",
            description: "Checkout and sales.",
            template_key: "pos_operator",
            is_system_preset: true,
            permission_names: ["view_pos_screen", "create_sale"],
            permission_ids: [55, 60],
            permission_groups: [
                {
                    category: "Sales, POS & Customers",
                    permissions: [
                        { id: 55, name: "view_pos_screen", display_name: "View Pos Screen" },
                        { id: 60, name: "create_sale", display_name: "Create Sale" },
                    ],
                },
            ],
        },
    },
    {
        id: 104,
        type: "roles",
        attributes: {
            name: "system_preset_inventory_staff",
            display_name: "Inventory Staff",
            description: "Stock & warehouse operations.",
            template_key: "inventory_staff",
            is_system_preset: true,
            permission_names: ["view_products", "create_adjustments"],
            permission_ids: [31, 1],
            permission_groups: [],
        },
    },
    {
        id: 105,
        type: "roles",
        attributes: {
            name: "system_preset_accountant",
            display_name: "Accountant",
            description: "Financial reporting and ledgers.",
            template_key: "accountant",
            is_system_preset: true,
            permission_names: ["view_profit_loss_reports"],
            permission_ids: [114],
            permission_groups: [],
        },
    },
];

describe("Predefined Role Templates & Role-First User Creation UI", () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    test("UserForm displays predefined templates, loads grouped permission summary, and supports customization toggle", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url.startsWith("roles/assignable")) {
                return Promise.resolve({
                    data: {
                        data: sampleRolesPayload,
                        meta: {
                            roles_permission_enabled: true,
                            can_customize_permissions: true,
                            requires_create_role_first: false,
                            mode: "templates_and_custom",
                        },
                    },
                });
            }
            if (url.startsWith("permissions")) {
                return Promise.resolve({
                    data: {
                        data: [
                            {
                                id: 92,
                                attributes: {
                                    name: "manage_products",
                                    display_name: "Manage Products",
                                    child_permissions: [
                                        { id: 31, name: "view_products" },
                                        { id: 29, name: "create_products" },
                                        { id: 32, name: "delete_products" },
                                    ],
                                },
                            },
                        ],
                        meta: {
                            extra_permissions: [
                                { id: 112, name: "view_operational_reports", display_name: "View Operational Reports" },
                            ],
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        const store = createStore(
            (
                state = {
                    roles: [],
                    stores: [{ id: 10, attributes: { name: "Lounge By Hishna", status: 1 } }],
                    frontSetting: { value: { default_country_code: "bd" } },
                },
                action
            ) => {
                if (action.type === "FETCH_ALL_ROLES") {
                    return { ...state, roles: action.payload };
                }
                return state;
            },
            applyMiddleware(thunk)
        );

        render(
            <Provider store={store}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={enMessages}>
                        <UserForm addUserData={jest.fn()} isCreate={true} />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith("roles/assignable");
            expect(screen.queryByTestId("create-role-first-banner")).not.toBeInTheDocument();
        });

        // Open role dropdown and confirm all 5 predefined templates render without Super Admin
        const roleInput = screen.getByRole("combobox");
        fireEvent.keyDown(roleInput, { key: "ArrowDown", code: "ArrowDown" });

        await waitFor(() => {
            expect(screen.getByText("Admin (Predefined Template)")).toBeInTheDocument();
            expect(screen.getByText("Manager (Predefined Template)")).toBeInTheDocument();
            expect(screen.getByText("POS Operator / Cashier (Predefined Template)")).toBeInTheDocument();
            expect(screen.getByText("Inventory Staff (Predefined Template)")).toBeInTheDocument();
            expect(screen.getByText("Accountant (Predefined Template)")).toBeInTheDocument();
            expect(screen.queryByText(/superadmin/i)).not.toBeInTheDocument();
        });

        // Select Manager template -> summary shows grouped permissions + Product Delete Restricted
        fireEvent.click(screen.getByText("Manager (Predefined Template)"));
        await waitFor(() => {
            const summary = screen.getByTestId("user-role-permission-summary");
            expect(summary).toHaveTextContent("Catalog & Products");
            expect(summary).toHaveTextContent("Reports & Analytics");
            expect(summary).toHaveTextContent("Product Delete: Restricted");
        });

        // Toggle customization -> loads editable permission matrix with template isolation message
        fireEvent.click(screen.getByTestId("toggle-customize-user-permissions"));
        await waitFor(() => {
            expect(screen.getByTestId("user-custom-permissions-editor")).toBeInTheDocument();
            expect(screen.getByText(/without altering the predefined template/i)).toBeInTheDocument();
        });
    });

    test("RoleForm displays assigned user impact warning on edit and system template read-only guard", () => {
        const permissionsArray = [
            {
                id: 92,
                attributes: {
                    name: "manage_products",
                    display_name: "Manage Products",
                    child_permissions: [
                        { id: 31, name: "view_products", selected: true },
                        { id: 32, name: "delete_products", selected: false },
                    ],
                },
            },
        ];

        const store = createStore((state = {}) => state);

        const { rerender } = render(
            <Provider store={store}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={enMessages}>
                        <RoleForm
                            singleRole={{ name: "Store Lead", permissions: permissionsArray }}
                            permissionsArray={permissionsArray}
                            assignedUsersCount={3}
                            id={55}
                        />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByTestId("role-assigned-users-warning")).toHaveTextContent("3 users currently use");
        expect(screen.getByText("Admin Only")).toBeInTheDocument();

        rerender(
            <Provider store={store}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={enMessages}>
                        <RoleForm
                            singleRole={{ name: "Manager", permissions: permissionsArray }}
                            permissionsArray={permissionsArray}
                            isReadOnly={true}
                            isSystemPreset={true}
                            canClone={true}
                            id={102}
                        />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByTestId("role-system-template-banner")).toBeInTheDocument();
        expect(screen.getByText("Clone to Custom Role")).toBeInTheDocument();
        expect(screen.queryByDisplayValue(enMessages["globally.save-btn"])).not.toBeInTheDocument();
    });
});
