import React from "react";
import { render, screen, fireEvent, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore } from "redux";
import { MemoryRouter } from "react-router-dom";
import { IntlProvider } from "react-intl";

import ExpenseForm from "../components/expense/ExpenseForm";
import Expenses from "../components/expense/Expenses";
import ExpensesTab from "../components/report/warehouseReport/ExpensesTab";
import apiConfig from "../config/apiConfig";
import enMessages from "../locales/en.json";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    put: jest.fn(),
    delete: jest.fn(),
}));

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));

jest.mock("../shared/reports/ReportCustomizationPanel", () => () => (
    <div data-testid="report-panel" />
));

jest.mock("../store/action/userAction", () => ({
    fetchUsers: () => ({ type: "NOOP_FETCH_USERS" }),
}));

jest.mock("../store/action/warehouseAction", () => ({
    fetchAllWarehouses: () => ({ type: "NOOP_FETCH_WAREHOUSES" }),
}));

jest.mock("../store/action/expenseAction", () => ({
    editExpense: jest.fn(() => ({ type: "NOOP_EDIT_EXPENSE" })),
    fetchExpenses: jest.fn(() => ({ type: "NOOP_FETCH_EXPENSES" })),
}));

jest.mock("../shared/datepicker/ReactDatePicker", () => ({ onChangeDate, newStartDate }) => (
    <input
        data-testid="mock-datepicker"
        type="text"
        value={newStartDate ? "2026-12-20" : ""}
        onChange={(e) => onChangeDate(e.target.value ? new Date(e.target.value) : null)}
    />
));

jest.mock("react-select", () => ({ inputId, placeholder, value, options, onChange, isClearable }) => (
    <div data-testid={`select-wrap-${inputId}`}>
        <select
            id={inputId}
            aria-label={inputId}
            value={value?.value ?? ""}
            onChange={(e) => {
                const val = e.target.value;
                if (!val) {
                    onChange(null);
                    return;
                }
                const found = (options || []).find((o) => String(o.value) === String(val));
                onChange(found || { value: val, label: val });
            }}
        >
            <option value="">{placeholder}</option>
            {(options || []).map((opt) => (
                <option key={opt.value} value={opt.value}>
                    {opt.label}
                </option>
            ))}
        </select>
        {isClearable && value?.value ? (
            <button type="button" onClick={() => onChange(null)} data-testid={`clear-${inputId}`}>
                Clear
            </button>
        ) : null}
    </div>
));

const defaultExpenseConfig = {
    date: { field_key: "date", label: "Date", is_protected: true, is_visible: true, is_required: true, help_text: "Accounting date." },
    title: { field_key: "title", label: "Expense Title", is_protected: false, is_visible: true, is_required: false, help_text: "" },
    warehouse_id: { field_key: "warehouse_id", label: "Warehouse", is_protected: false, is_visible: true, is_required: false, help_text: "Optional warehouse." },
    expense_category_id: { field_key: "expense_category_id", label: "Expense Category", is_protected: true, is_visible: true, is_required: true, help_text: "" },
    user_id: { field_key: "user_id", label: "User", is_protected: false, is_visible: true, is_required: false, help_text: "" },
    amount: { field_key: "amount", label: "Amount", is_protected: true, is_visible: true, is_required: true, help_text: "" },
    details: { field_key: "details", label: "Details", is_protected: false, is_visible: true, is_required: false, help_text: "" },
};

const sampleWarehouses = [
    { id: 10, attributes: { name: "Main Warehouse" } },
    { id: 11, attributes: { name: "Branch Warehouse" } },
];

const sampleCategories = [
    { id: 5, attributes: { name: "Utilities" } },
    { id: 6, attributes: { name: "Supplies" } },
];

const sampleUsers = [
    { id: 1, attributes: { first_name: "Alice", last_name: "Cashier" } },
];

const createMockStore = (overrides = {}) =>
    createStore((state = {
        frontSetting: { value: { currency_symbol: "$" } },
        users: sampleUsers,
        warehouses: sampleWarehouses,
        expenses: [],
        base: [],
        brands: [],
        productCategories: [],
        paymentMethods: [],
        resetOption: false,
        dropDownToggle: false,
        totalRecord: 0,
        isLoading: false,
        isSaving: false,
        isCallFetchDataApi: false,
        allConfigData: {
            permissions: ["create_expenses", "edit_expenses", "delete_expenses", "view_expenses"],
            date_format: "Y-m-d",
        },
        ...overrides,
    }) => state);

const renderWithProviders = (ui, storeOverrides = {}) => {
    const store = createMockStore(storeOverrides);
    return render(
        <Provider store={store}>
            <IntlProvider locale="en" messages={enMessages}>
                <MemoryRouter>{ui}</MemoryRouter>
            </IntlProvider>
        </Provider>
    );
};

import { editExpense, fetchExpenses } from "../store/action/expenseAction";

describe("Expense Management & Dynamic Expense Form Suite", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        editExpense.mockImplementation(() => ({ type: "NOOP_EDIT_EXPENSE" }));
        fetchExpenses.mockImplementation(() => ({ type: "NOOP_FETCH_EXPENSES" }));
    });

    test("1. Create expense without warehouse and without title succeeds", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: { success: true, data: { fields: defaultExpenseConfig } },
        });
        const addExpenseData = jest.fn();

        renderWithProviders(
            <ExpenseForm
                addExpenseData={addExpenseData}
                warehouses={sampleWarehouses}
                expenseCategories={sampleCategories}
            />
        );

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith("form-field-settings/config?form_key=expense");
        });

        // Warehouse and Expense Title should NOT have required indicators
        const titleLabel = screen.getByText(/Expense Title:/i).closest("div");
        expect(titleLabel.querySelector(".required")).toBeNull();
        const warehouseLabel = screen.getByText(/Warehouse:/i).closest("div");
        expect(warehouseLabel.querySelector(".required")).toBeNull();

        // Select only Category and Amount (no warehouse, no title)
        fireEvent.change(screen.getByLabelText("expense-category"), { target: { value: "5" } });
        fireEvent.change(screen.getByLabelText(/Amount:/i), { target: { value: "150.50" } });

        const saveBtn = screen.getByRole("button", { name: /save/i });
        expect(saveBtn).not.toBeDisabled();
        fireEvent.click(saveBtn);

        await waitFor(() => {
            expect(addExpenseData).toHaveBeenCalledWith(
                expect.objectContaining({
                    warehouse_id: null,
                    expense_category_id: 5,
                    amount: "150.50",
                    title: "",
                })
            );
        });
    });

    test("2. Create expense with warehouse preserves warehouse_id", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: { success: true, data: { fields: defaultExpenseConfig } },
        });
        const addExpenseData = jest.fn();

        renderWithProviders(
            <ExpenseForm
                addExpenseData={addExpenseData}
                warehouses={sampleWarehouses}
                expenseCategories={sampleCategories}
            />
        );

        await waitFor(() => expect(apiConfig.get).toHaveBeenCalled());

        fireEvent.change(screen.getByLabelText("expense-warehouse"), { target: { value: "10" } });
        fireEvent.change(screen.getByLabelText("expense-category"), { target: { value: "6" } });
        fireEvent.change(screen.getByLabelText(/Amount:/i), { target: { value: "75" } });

        fireEvent.click(screen.getByRole("button", { name: /save/i }));

        await waitFor(() => {
            expect(addExpenseData).toHaveBeenCalledWith(
                expect.objectContaining({
                    warehouse_id: 10,
                    expense_category_id: 6,
                    amount: "75",
                })
            );
        });
    });

    test("3. Custom labels, help text, and hidden fields are honored in ExpenseForm", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    fields: {
                        ...defaultExpenseConfig,
                        title: {
                            field_key: "title",
                            label: "Expense Title",
                            custom_label: "Expense Name",
                            help_text: "Enter short ledger name",
                            is_protected: false,
                            is_visible: true,
                            is_required: true,
                        },
                        warehouse_id: {
                            field_key: "warehouse_id",
                            label: "Warehouse",
                            is_protected: false,
                            is_visible: false,
                            is_required: false,
                        },
                        details: {
                            field_key: "details",
                            label: "Details",
                            is_protected: false,
                            is_visible: false,
                            is_required: false,
                        },
                    },
                },
            },
        });
        const addExpenseData = jest.fn();

        renderWithProviders(
            <ExpenseForm
                addExpenseData={addExpenseData}
                warehouses={sampleWarehouses}
                expenseCategories={sampleCategories}
            />
        );

        expect(await screen.findByText("Expense Name:")).toBeInTheDocument();
        expect(screen.getByText("Enter short ledger name")).toBeInTheDocument();
        expect(screen.queryByLabelText("expense-warehouse")).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/Details:/i)).not.toBeInTheDocument();

        // Fill category and amount, leave required custom Expense Name empty -> validation blocks submit
        fireEvent.change(screen.getByLabelText("expense-category"), { target: { value: "5" } });
        fireEvent.change(screen.getByLabelText(/Amount:/i), { target: { value: "40" } });
        fireEvent.click(screen.getByRole("button", { name: /save/i }));

        expect(await screen.findByText(/Please enter expense title/i)).toBeInTheDocument();
        expect(addExpenseData).not.toHaveBeenCalled();

        // Fill Expense Name and submit -> hidden fields omitted safely
        fireEvent.change(screen.getByLabelText(/Expense Name:/i), { target: { value: "Internet Bill" } });
        fireEvent.click(screen.getByRole("button", { name: /save/i }));

        await waitFor(() => {
            expect(addExpenseData).toHaveBeenCalledTimes(1);
            const payload = addExpenseData.mock.calls[0][0];
            expect(payload.title).toBe("Internet Bill");
            expect(payload).not.toHaveProperty("warehouse_id");
            expect(payload).not.toHaveProperty("details");
        });
    });

    test("4. Edit store-level expense without warehouse does not crash and allows switching to warehouse or back", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: { success: true, data: { fields: defaultExpenseConfig } },
        });
        const { editExpense } = require("../store/action/expenseAction");

        const singleExpense = [
            {
                id: 99,
                date: "2026-12-20",
                title: "",
                warehouse_id: null,
                expense_category_id: { value: 5, label: "Utilities" },
                user_id: null,
                amount: 120,
                details: "",
            },
        ];

        renderWithProviders(
            <ExpenseForm
                singleExpense={singleExpense}
                id="99"
                warehouses={sampleWarehouses}
                expenseCategories={sampleCategories}
            />
        );

        await waitFor(() => expect(apiConfig.get).toHaveBeenCalled());

        // Assign a warehouse and save
        fireEvent.change(screen.getByLabelText("expense-warehouse"), { target: { value: "10" } });
        fireEvent.click(screen.getByRole("button", { name: /save/i }));

        await waitFor(() => {
            expect(editExpense).toHaveBeenCalledWith(
                "99",
                expect.objectContaining({ warehouse_id: 10, amount: 120 }),
                expect.any(Function)
            );
        });
    });

    test("5. Expenses list and Warehouse ExpensesTab display Store-level badge for null warehouse", () => {
        const mockExpenses = [
            {
                id: "1",
                attributes: {
                    date: "2026-12-20",
                    created_at: "2026-12-20T10:00:00Z",
                    reference_code: "EX_111",
                    title: null,
                    warehouse_id: null,
                    warehouse_name: null,
                    user_name: "",
                    expense_category_name: "Utilities",
                    amount: 85.0,
                    details: "",
                    lifecycle_state: "posted",
                },
            },
        ];

        const { unmount } = renderWithProviders(<Expenses />, {
            expenses: mockExpenses,
            totalRecord: 1,
        });

        expect(screen.getByText("EX_111")).toBeInTheDocument();
        expect(screen.getByText("Store-level")).toBeInTheDocument();
        unmount();

        renderWithProviders(<ExpensesTab warehouseValue={{ label: "All", value: "all" }} />, {
            expenses: mockExpenses,
            totalRecord: 1,
        });

        expect(screen.getByText("EX_111")).toBeInTheDocument();
        expect(screen.getByText("Store-level")).toBeInTheDocument();
    });

    test("6. Validation rejects zero/missing amount, missing date, and missing category", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: { success: true, data: { fields: defaultExpenseConfig } },
        });
        const addExpenseData = jest.fn();

        renderWithProviders(
            <ExpenseForm
                addExpenseData={addExpenseData}
                warehouses={sampleWarehouses}
                expenseCategories={sampleCategories}
            />
        );

        await waitFor(() => expect(apiConfig.get).toHaveBeenCalled());

        // Initially missing category and amount -> Save is disabled
        const saveBtn = screen.getByRole("button", { name: /save/i });
        expect(saveBtn).toBeDisabled();

        // Select category and enter amount 0 -> Save enabled, validation rejects <= 0 amount
        fireEvent.change(screen.getByLabelText("expense-category"), { target: { value: "5" } });
        fireEvent.change(screen.getByLabelText(/Amount:/i), { target: { value: "0" } });
        expect(saveBtn).not.toBeDisabled();
        fireEvent.click(saveBtn);

        expect(await screen.findByText(/Please enter amount/i)).toBeInTheDocument();
        expect(addExpenseData).not.toHaveBeenCalled();

        // Clear date -> Save disabled
        fireEvent.change(screen.getByLabelText(/Amount:/i), { target: { value: "50" } });
        fireEvent.change(screen.getByTestId("mock-datepicker"), { target: { value: "" } });
        expect(saveBtn).toBeDisabled();
    });

    test("7. Clearing warehouse on existing warehouse-bound expense converts it to store-level", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: { success: true, data: { fields: defaultExpenseConfig } },
        });
        const { editExpense } = require("../store/action/expenseAction");

        const singleExpense = [
            {
                id: 105,
                date: "2026-12-20",
                title: "Warehouse Utility",
                warehouse_id: { value: 10, label: "Main Warehouse" },
                expense_category_id: { value: 5, label: "Utilities" },
                user_id: null,
                amount: 200,
                details: "",
            },
        ];

        renderWithProviders(
            <ExpenseForm
                singleExpense={singleExpense}
                id="105"
                warehouses={sampleWarehouses}
                expenseCategories={sampleCategories}
            />
        );

        await waitFor(() => expect(apiConfig.get).toHaveBeenCalled());

        // Clear warehouse via clear button
        fireEvent.click(screen.getByTestId("clear-expense-warehouse"));
        fireEvent.click(screen.getByRole("button", { name: /save/i }));

        await waitFor(() => {
            expect(editExpense).toHaveBeenCalledWith(
                "105",
                expect.objectContaining({ warehouse_id: null, amount: 200 }),
                expect.any(Function)
            );
        });
    });
});
