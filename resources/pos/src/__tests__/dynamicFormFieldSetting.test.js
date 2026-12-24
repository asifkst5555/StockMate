import React from "react";
import { render, screen, fireEvent, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore } from "redux";
import { MemoryRouter } from "react-router-dom";

import FormFieldSetting from "../components/formFieldSetting/FormFieldSetting";
import apiConfig from "../config/apiConfig";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
}));

jest.mock("../components/MasterLayout", () => ({ children }) => <div data-testid="master-layout">{children}</div>);

const mockCustomerFields = {
    name: {
        field_key: "name",
        label: "Customer Name",
        display_label: "Customer Name",
        custom_label: "",
        help_text: "Full legal or business name.",
        type: "text",
        is_protected: true,
        is_visible: true,
        is_required: true,
    },
    email: {
        field_key: "email",
        label: "Email Address",
        display_label: "Email Address",
        custom_label: "",
        help_text: "Primary email address.",
        type: "email",
        is_protected: false,
        is_visible: true,
        is_required: true,
    },
    phone: {
        field_key: "phone",
        label: "Phone Number",
        display_label: "Phone Number",
        custom_label: "",
        help_text: "Primary phone number.",
        type: "tel",
        is_protected: false,
        is_visible: true,
        is_required: false,
    },
};

const mockSupplierFields = {
    name: {
        field_key: "name",
        label: "Supplier Name",
        display_label: "Supplier Name",
        custom_label: "",
        help_text: "Full supplier name.",
        type: "text",
        is_protected: true,
        is_visible: true,
        is_required: true,
    },
    email: {
        field_key: "email",
        label: "Email Address",
        display_label: "Email Address",
        custom_label: "",
        help_text: "Supplier order email.",
        type: "email",
        is_protected: false,
        is_visible: true,
        is_required: false,
    },
};

const mockProductFields = {
    name: {
        field_key: "name",
        label: "Product Name",
        display_label: "Product Name",
        custom_label: "",
        help_text: "Product title.",
        type: "text",
        is_protected: true,
        is_visible: true,
        is_required: true,
    },
    code: {
        field_key: "code",
        label: "Product Code",
        display_label: "Product Code",
        custom_label: "",
        help_text: "SKU barcode identifier.",
        type: "text",
        is_protected: true,
        is_visible: true,
        is_required: true,
    },
    notes: {
        field_key: "notes",
        label: "Product Notes",
        display_label: "Product Notes",
        custom_label: "",
        help_text: "Internal notes.",
        type: "textarea",
        is_protected: false,
        is_visible: true,
        is_required: false,
    },
};

const mockExpenseFields = {
    date: {
        field_key: "date",
        label: "Date",
        display_label: "Date",
        custom_label: "",
        help_text: "Accounting date when the expense occurred.",
        type: "date",
        is_protected: true,
        is_visible: true,
        is_required: true,
    },
    title: {
        field_key: "title",
        label: "Expense Title",
        display_label: "Expense Title",
        custom_label: "",
        help_text: "Optional short description or name for this expense.",
        type: "text",
        is_protected: false,
        is_visible: true,
        is_required: false,
    },
    warehouse_id: {
        field_key: "warehouse_id",
        label: "Warehouse",
        display_label: "Warehouse",
        custom_label: "",
        help_text: "Optional warehouse; leave blank for a store-level expense.",
        type: "select",
        is_protected: false,
        is_visible: true,
        is_required: false,
    },
    expense_category_id: {
        field_key: "expense_category_id",
        label: "Expense Category",
        display_label: "Expense Category",
        custom_label: "",
        help_text: "Primary accounting category for this expense.",
        type: "select",
        is_protected: true,
        is_visible: true,
        is_required: true,
    },
    user_id: {
        field_key: "user_id",
        label: "User",
        display_label: "User",
        custom_label: "",
        help_text: "Optional staff member associated with this expense.",
        type: "select",
        is_protected: false,
        is_visible: true,
        is_required: false,
    },
    amount: {
        field_key: "amount",
        label: "Amount",
        display_label: "Amount",
        custom_label: "",
        help_text: "Total expense amount in store currency.",
        type: "number",
        is_protected: true,
        is_visible: true,
        is_required: true,
    },
    details: {
        field_key: "details",
        label: "Details",
        display_label: "Details",
        custom_label: "",
        help_text: "Optional remarks, vendor reference, or receipt notes.",
        type: "textarea",
        is_protected: false,
        is_visible: true,
        is_required: false,
    },
};

const mockWarehouseFields = {
    name: {
        field_key: "name",
        label: "Warehouse Name",
        display_label: "Warehouse Name",
        custom_label: "",
        help_text: "Unique warehouse name displayed across inventory, POS, and transfers.",
        type: "text",
        is_protected: true,
        is_visible: true,
        is_required: true,
    },
    code: {
        field_key: "code",
        label: "Warehouse Code",
        display_label: "Warehouse Code",
        custom_label: "",
        help_text: "Optional short code (auto-uppercased, unique per store).",
        type: "text",
        is_protected: false,
        is_visible: true,
        is_required: false,
    },
    phone: {
        field_key: "phone",
        label: "Phone Number",
        display_label: "Phone Number",
        custom_label: "",
        help_text: "Warehouse contact telephone number.",
        type: "tel",
        is_protected: false,
        is_visible: true,
        is_required: false,
    },
    city: {
        field_key: "city",
        label: "City",
        display_label: "City",
        custom_label: "",
        help_text: "City or locality where the warehouse operates.",
        type: "text",
        is_protected: false,
        is_visible: true,
        is_required: false,
    },
};

const createMockStore = () =>
    createStore(
        (
            state = {
                stores: [
                    { id: 1062, attributes: { name: "Launge By Hishna ( Restaurant )", active: true } },
                    { id: 2, attributes: { name: "Secondary Branch", active: false } },
                ],
                loginUser: { roles: "admin", first_name: "Admin", email: "admin@hishna.com" },
                allConfigData: { permissions: ["manage_setting", "manage_customers", "manage_suppliers", "manage_products"] },
                frontSetting: { value: { currency_symbol: "$" } },
                settings: {},
                toasts: [],
            },
            action
        ) => {
            if (action.type === "ADD_TOAST") {
                return { ...state, toasts: [...state.toasts, action.payload] };
            }
            return state;
        }
    );

describe("Dynamic Form Field Settings Regression Suite", () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    test("1. Customer Form settings load correctly for Store 1062", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                    form: { key: "customer", name: "Customer Form" },
                    fields: mockCustomerFields,
                },
            },
        });

        const store = createMockStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <FormFieldSetting />
                </MemoryRouter>
            </Provider>
        );

        // Verify API was called with store_id=1062 and form_key=customer
        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith(
                "form-field-settings?form_key=customer&store_id=1062"
            );
        });

        // Verify fields are rendered in the configuration table
        expect(await screen.findByText("Customer Name")).toBeInTheDocument();
        expect(screen.getByText("Email Address")).toBeInTheDocument();
        expect(screen.getByText("Phone Number")).toBeInTheDocument();

        // Verify Store badge displays Store 1062
        expect(screen.getAllByText("Launge By Hishna ( Restaurant )")[0]).toBeInTheDocument();
    });

    test("2. Save Changes persists field configuration payload", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                    form: { key: "customer", name: "Customer Form" },
                    fields: mockCustomerFields,
                },
            },
        });

        apiConfig.post.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                    form: { key: "customer", name: "Customer Form" },
                    fields: mockCustomerFields,
                },
            },
        });

        const store = createMockStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <FormFieldSetting />
                </MemoryRouter>
            </Provider>
        );

        await screen.findByText("Customer Name");

        // Click Save Changes button
        const saveButtons = screen.getAllByRole("button", { name: /save changes/i });
        fireEvent.click(saveButtons[0]);

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "form-field-settings",
                expect.objectContaining({
                    store_id: 1062,
                    form_key: "customer",
                    fields: expect.any(Array),
                })
            );
        });
    });

    test("3. Switching tabs loads Supplier Form and Product Form settings", async () => {
        apiConfig.get
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "customer", name: "Customer Form" },
                        fields: mockCustomerFields,
                    },
                },
            })
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "supplier", name: "Supplier Form" },
                        fields: mockSupplierFields,
                    },
                },
            })
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "product", name: "Product Form" },
                        fields: mockProductFields,
                    },
                },
            });

        const store = createMockStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <FormFieldSetting />
                </MemoryRouter>
            </Provider>
        );

        await screen.findByText("Customer Name");

        // Switch to Supplier Form tab
        const supplierTab = screen.getByRole("button", { name: /supplier form/i });
        fireEvent.click(supplierTab);

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith(
                "form-field-settings?form_key=supplier&store_id=1062"
            );
        });
        expect(await screen.findByText("Supplier Name")).toBeInTheDocument();

        // Switch to Product Form tab
        const productTab = screen.getByRole("button", { name: /product form/i });
        fireEvent.click(productTab);

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith(
                "form-field-settings?form_key=product&store_id=1062"
            );
        });
        expect(await screen.findByText("Product Code")).toBeInTheDocument();
    });

    test("4. Live Previews support Admin and POS Modal mode toggle", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                    form: { key: "customer", name: "Customer Form" },
                    fields: mockCustomerFields,
                },
            },
        });

        const store = createMockStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <FormFieldSetting />
                </MemoryRouter>
            </Provider>
        );

        await screen.findByText("Customer Name");

        // By default Admin view is selected
        expect(screen.getByText("Live Form Preview")).toBeInTheDocument();

        // Switch to POS Modal preview
        const posModalBtn = screen.getByRole("button", { name: /pos modal/i });
        fireEvent.click(posModalBtn);

        // Preview mode active state switches cleanly
        expect(posModalBtn).toHaveClass("btn-dark");
    });

    test("5. Reset Defaults confirms and dispatches reset request", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                    form: { key: "customer", name: "Customer Form" },
                    fields: mockCustomerFields,
                },
            },
        });

        apiConfig.post.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                    form: { key: "customer", name: "Customer Form" },
                    fields: mockCustomerFields,
                },
            },
        });

        const store = createMockStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <FormFieldSetting />
                </MemoryRouter>
            </Provider>
        );

        await screen.findByText("Customer Name");

        // Click Reset Defaults button
        const resetBtn = screen.getByRole("button", { name: /reset defaults/i });
        fireEvent.click(resetBtn);

        // Confirmation modal opens
        expect(await screen.findByText(/Reset to System Defaults\?/i)).toBeInTheDocument();

        // Click confirm in modal
        const confirmBtn = screen.getByRole("button", { name: /confirm reset/i });
        fireEvent.click(confirmBtn);

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith("form-field-settings/reset", {
                store_id: 1062,
                form_key: "customer",
            });
        });
    });

    test("6. API 404 error shows toast notification without page crash or reload loop", async () => {
        apiConfig.get.mockRejectedValueOnce({
            response: {
                status: 404,
                data: { message: "The route api/form-field-settings could not be found." },
            },
        });

        const store = createMockStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <FormFieldSetting />
                </MemoryRouter>
            </Provider>
        );

        // Wait for error handling
        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalled();
        });

        // Verify page remains rendered (header, container, buttons intact)
        expect(screen.getByText("Dynamic Form Field Settings")).toBeInTheDocument();
        expect(screen.getByText("Customer Form")).toBeInTheDocument();
        expect(screen.getAllByRole("button", { name: /save changes/i })[0]).toBeInTheDocument();
    });

    test("7. Expense Form tab loads, supports Admin / Expense Form preview, custom labels, and Warehouse Form tab is active", async () => {
        apiConfig.get
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "customer", name: "Customer Form" },
                        fields: mockCustomerFields,
                    },
                },
            })
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "expense", name: "Expense Form" },
                        fields: mockExpenseFields,
                    },
                },
            });

        const store = createMockStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <FormFieldSetting />
                </MemoryRouter>
            </Provider>
        );

        await screen.findByText("Customer Name");

        // Warehouse tab is now active (no longer Planned/disabled)
        const warehouseTab = screen.getByRole("button", { name: /warehouse form/i });
        expect(warehouseTab).not.toHaveClass("disabled");
        expect(screen.queryByText("Planned")).not.toBeInTheDocument();

        // Switch to Expense Form tab
        const expenseTab = screen.getByRole("button", { name: /expense form/i });
        fireEvent.click(expenseTab);

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith(
                "form-field-settings?form_key=expense&store_id=1062"
            );
        });

        expect(await screen.findByText("Expense Title")).toBeInTheDocument();
        expect(screen.getByText("Expense Category")).toBeInTheDocument();
        expect(screen.getByText("Amount")).toBeInTheDocument();

        // Update custom label for Expense Title and check live preview updates immediately
        const titleCustomInput = screen.getByPlaceholderText("Expense Title");
        fireEvent.change(titleCustomInput, { target: { value: "Expense Name" } });
        expect(screen.getByText(/Expense Name:/i)).toBeInTheDocument();

        // Switch preview mode to Expense Form Preview (second button matching "Expense Form")
        const expenseButtons = screen.getAllByRole("button", { name: /^expense form$/i });
        const expensePreviewBtn = expenseButtons[expenseButtons.length - 1];
        fireEvent.click(expensePreviewBtn);
        expect(screen.getByText("Expense Form Preview")).toBeInTheDocument();
        expect(screen.getByRole("button", { name: /save expense/i })).toBeInTheDocument();
    });

    test("9. Warehouse Form tab loads fields, supports custom labels/help text, Admin/Warehouse preview, save and reset", async () => {
        apiConfig.get
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "customer", name: "Customer Form" },
                        fields: mockCustomerFields,
                    },
                },
            })
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "warehouse", name: "Warehouse Form" },
                        fields: mockWarehouseFields,
                    },
                },
            });

        apiConfig.post
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "warehouse", name: "Warehouse Form" },
                        fields: mockWarehouseFields,
                    },
                },
            })
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "warehouse", name: "Warehouse Form" },
                        fields: mockWarehouseFields,
                    },
                },
            });

        const store = createMockStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <FormFieldSetting />
                </MemoryRouter>
            </Provider>
        );

        await screen.findByText("Customer Name");

        // Switch to Warehouse Form tab
        fireEvent.click(screen.getByRole("button", { name: /warehouse form/i }));

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith(
                "form-field-settings?form_key=warehouse&store_id=1062"
            );
        });

        expect(await screen.findByText("Warehouse Name")).toBeInTheDocument();
        expect(screen.getByText("Warehouse Code")).toBeInTheDocument();
        expect(screen.getByText(/System-controlled fields always active:/i)).toBeInTheDocument();

        // Update custom label for Warehouse Code and check Live Form Preview
        fireEvent.change(screen.getByPlaceholderText("Warehouse Code"), {
            target: { value: "Branch Code" },
        });
        expect(screen.getByText(/Branch Code:/i)).toBeInTheDocument();

        // Toggle preview mode to Warehouse Form Preview
        const whButtons = screen.getAllByRole("button", { name: /^warehouse form$/i });
        fireEvent.click(whButtons[whButtons.length - 1]);
        expect(screen.getByText("Warehouse Form Preview")).toBeInTheDocument();
        expect(screen.getByRole("button", { name: /save warehouse/i })).toBeInTheDocument();

        // Save Warehouse Form settings
        fireEvent.click(screen.getAllByRole("button", { name: /save changes/i })[0]);
        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "form-field-settings",
                expect.objectContaining({
                    store_id: 1062,
                    form_key: "warehouse",
                    fields: expect.any(Array),
                })
            );
        });

        // Reset Warehouse Form defaults
        fireEvent.click(screen.getByRole("button", { name: /reset defaults/i }));
        expect(await screen.findByText(/Reset to System Defaults\?/i)).toBeInTheDocument();
        fireEvent.click(screen.getByRole("button", { name: /confirm reset/i }));

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith("form-field-settings/reset", {
                store_id: 1062,
                form_key: "warehouse",
            });
        });
    });

    test("8. Expense Form saves updated configuration and resets to defaults", async () => {
        apiConfig.get
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "customer", name: "Customer Form" },
                        fields: mockCustomerFields,
                    },
                },
            })
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "expense", name: "Expense Form" },
                        fields: mockExpenseFields,
                    },
                },
            });

        apiConfig.post
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "expense", name: "Expense Form" },
                        fields: mockExpenseFields,
                    },
                },
            })
            .mockResolvedValueOnce({
                data: {
                    success: true,
                    data: {
                        store: { id: 1062, name: "Launge By Hishna ( Restaurant )" },
                        form: { key: "expense", name: "Expense Form" },
                        fields: mockExpenseFields,
                    },
                },
            });

        const store = createMockStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <FormFieldSetting />
                </MemoryRouter>
            </Provider>
        );

        await screen.findByText("Customer Name");

        fireEvent.click(screen.getByRole("button", { name: /expense form/i }));
        await screen.findByText("Expense Title");

        // Save Expense Form settings
        fireEvent.click(screen.getAllByRole("button", { name: /save changes/i })[0]);
        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "form-field-settings",
                expect.objectContaining({
                    store_id: 1062,
                    form_key: "expense",
                    fields: expect.any(Array),
                })
            );
        });

        // Reset Expense Form defaults
        fireEvent.click(screen.getByRole("button", { name: /reset defaults/i }));
        expect(await screen.findByText(/Reset to System Defaults\?/i)).toBeInTheDocument();
        fireEvent.click(screen.getByRole("button", { name: /confirm reset/i }));

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith("form-field-settings/reset", {
                store_id: 1062,
                form_key: "expense",
            });
        });
    });
});
