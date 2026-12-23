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
import apiConfig from "../config/apiConfig";
import {
    normalizeBangladeshDigits,
    normalizePhoneInput,
    resolveDefaultPhoneCountry,
    validatePhoneInput,
} from "../shared/utils/phoneUtils";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    patch: jest.fn(),
    put: jest.fn(),
    delete: jest.fn(),
}));

const sampleRoles = [
    {
        id: 201,
        type: "roles",
        attributes: {
            name: "system_preset_admin",
            display_name: "Admin",
            description: "Full store administration including product deletion.",
            is_system_preset: true,
            permission_names: ["view_products", "delete_products", "manage_users"],
            permission_ids: [31, 32, 95],
            permission_groups: [
                {
                    category: "Catalog & Products",
                    permissions: [
                        { id: 31, name: "view_products", display_name: "View Products" },
                        { id: 32, name: "delete_products", display_name: "Delete Products" },
                    ],
                },
            ],
        },
    },
    {
        id: 202,
        type: "roles",
        attributes: {
            name: "system_preset_manager",
            display_name: "Manager",
            description: "Operations without product deletion.",
            is_system_preset: true,
            permission_names: ["view_products"],
            permission_ids: [31],
            permission_groups: [
                {
                    category: "Catalog & Products",
                    permissions: [{ id: 31, name: "view_products", display_name: "View Products" }],
                },
            ],
        },
    },
    {
        id: 203,
        type: "roles",
        attributes: {
            name: "custom_supervisor",
            display_name: "Store Supervisor",
            description: "Custom floor role.",
            is_system_preset: false,
            permission_names: ["view_products"],
            permission_ids: [31],
            permission_groups: [],
        },
    },
];

describe("Create/Edit User UI Redesign & Bangladesh (+880) Phone Default", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        apiConfig.get.mockResolvedValue({
            data: {
                data: sampleRoles,
                meta: {
                    roles_permission_enabled: true,
                    can_customize_permissions: true,
                    requires_create_role_first: false,
                },
            },
        });
    });

    test("phoneUtils defaults to Bangladesh (bd / +880) and respects non-legacy global country codes", () => {
        expect(resolveDefaultPhoneCountry({})).toBe("bd");
        expect(resolveDefaultPhoneCountry({ value: { default_country_code: null } })).toBe("bd");
        expect(resolveDefaultPhoneCountry({ value: { default_country_code: "" } })).toBe("bd");
        expect(resolveDefaultPhoneCountry({ value: { default_country_code: "in" } })).toBe("bd");
        expect(resolveDefaultPhoneCountry({ value: { default_country_code: "us" } })).toBe("us");
        expect(resolveDefaultPhoneCountry({ value: { default_country_code: "GB" } })).toBe("gb");
    });

    test("phoneUtils normalizes Bangladesh formats without duplicating 880 and validates international numbers safely", () => {
        expect(normalizeBangladeshDigits("01712345678")).toBe("8801712345678");
        expect(normalizeBangladeshDigits("1712345678")).toBe("8801712345678");
        expect(normalizeBangladeshDigits("+8801712345678")).toBe("8801712345678");
        expect(normalizeBangladeshDigits("88001712345678")).toBe("8801712345678");
        expect(normalizeBangladeshDigits("8808801712345678")).toBe("8801712345678");

        expect(validatePhoneInput("01712345678", { countryCode: "bd", dialCode: "880" })).toBe(true);
        expect(validatePhoneInput("1712345678", { countryCode: "bd", dialCode: "880" })).toBe(true);
        expect(validatePhoneInput("8801812345678", { countryCode: "bd", dialCode: "880" })).toBe(true);
        expect(validatePhoneInput("88017123", { countryCode: "bd", dialCode: "880" })).toBe(false);
        expect(validatePhoneInput("8801212345678", { countryCode: "bd", dialCode: "880" })).toBe(false);

        // International numbers are NOT coerced into Bangladesh formatting
        expect(normalizePhoneInput("+14155552671", { countryCode: "us", dialCode: "1" })).toBe("14155552671");
        expect(validatePhoneInput("14155552671", { countryCode: "us", dialCode: "1" })).toBe(true);
        expect(normalizePhoneInput("+447911123456", { countryCode: "gb", dialCode: "44" })).toBe("447911123456");
        expect(validatePhoneInput("447911123456", { countryCode: "gb", dialCode: "44" })).toBe(true);
    });

    test("UserForm renders redesigned layout with +880 default, Select a Role placeholder, and normalized Bangladesh phone submission", async () => {
        const store = createStore(
            (
                state = {
                    roles: [],
                    stores: [{ id: 10, attributes: { name: "FreshMart Central", status: 1 } }],
                    frontSetting: { value: {} },
                    isSaving: false,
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

        const addUserData = jest.fn();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={enMessages}>
                        <UserForm addUserData={addUserData} />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        await waitFor(() => {
            expect(screen.getByText("Store Access & Role Assignment")).toBeInTheDocument();
        });

        expect(screen.getByText("Personal Information & Credentials")).toBeInTheDocument();
        expect(screen.getByText("Profile Photo")).toBeInTheDocument();
        expect(screen.getByText("Assignment Overview")).toBeInTheDocument();
        expect(screen.getByText("Select a Role")).toBeInTheDocument();

        // Phone input defaults to +880 (Bangladesh) instead of +91
        const phoneEl = document.querySelector("#user-phone");
        expect(phoneEl).toBeTruthy();
        expect(phoneEl.value).toMatch(/^\+?880/);

        // Select store and role
        fireEvent.click(screen.getByLabelText("FreshMart Central"));
        const roleCombo = screen.getByRole("combobox");
        fireEvent.keyDown(roleCombo, { key: "ArrowDown", code: "ArrowDown" });
        await waitFor(() => {
            expect(screen.getByText("Manager (Predefined Template)")).toBeInTheDocument();
            expect(screen.getByText("Store Supervisor (Custom Role)")).toBeInTheDocument();
        });
        fireEvent.click(screen.getByText("Manager (Predefined Template)"));

        fireEvent.change(screen.getByLabelText(/First Name/i), { target: { name: "first_name", value: "Rahim" } });
        fireEvent.change(screen.getByLabelText(/Last Name/i), { target: { name: "last_name", value: "Uddin" } });
        fireEvent.change(screen.getByLabelText(/Email/i), { target: { name: "email", value: "rahim@stockmate.test" } });
        fireEvent.change(phoneEl, { target: { value: "+880 01712-345678" } });
        fireEvent.change(document.querySelector("#user-password"), { target: { name: "password", value: "Secret@123" } });
        fireEvent.change(document.querySelector("#user-confirm-password"), { target: { name: "confirm_password", value: "Secret@123" } });

        fireEvent.click(screen.getByRole("button", { name: enMessages["globally.save-btn"] }));

        expect(addUserData).toHaveBeenCalledTimes(1);
        const formData = addUserData.mock.calls[0][0];
        expect(formData.get("phone")).toBe("8801712345678");
        expect(formData.get("role_id")).toBe("202");
    });

    test("UserForm prevents duplicate submissions while isSaving is true", async () => {
        const store = createStore(
            (
                state = {
                    roles: sampleRoles,
                    stores: [{ id: 10, attributes: { name: "FreshMart Central", status: 1 } }],
                    frontSetting: { value: {} },
                    isSaving: true,
                }
            ) => state,
            applyMiddleware(thunk)
        );

        const addUserData = jest.fn();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={enMessages}>
                        <UserForm addUserData={addUserData} />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalled();
        });

        const savingBtn = screen.getByRole("button", { name: enMessages["globally-saving-btn-label"] });
        expect(savingBtn).toBeDisabled();
        fireEvent.click(savingBtn);
        expect(addUserData).not.toHaveBeenCalled();
    });

    test("UserForm Edit mode preserves existing international phone number and current role untouched", async () => {
        const store = createStore(
            (
                state = {
                    roles: sampleRoles,
                    stores: [{ id: 10, attributes: { name: "FreshMart Central", status: 1 } }],
                    frontSetting: { value: {} },
                    isSaving: false,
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
                        <UserForm
                            id={55}
                            isEdit={true}
                            singleUser={[
                                {
                                    id: 55,
                                    first_name: "Alex",
                                    last_name: "Rivera",
                                    email: "alex@stockmate.test",
                                    phone: "14155552671",
                                    image: "",
                                    stores: [10],
                                    role_id: { value: 202, label: "Manager" },
                                },
                            ]}
                        />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith("roles/assignable");
        });

        const phoneEl = document.querySelector("#user-phone");
        expect(phoneEl.value).toContain("1");
        expect(phoneEl.value).not.toContain("+880");
        expect(screen.getByTestId("user-role-permission-summary")).toHaveTextContent("Manager");
    });
});
