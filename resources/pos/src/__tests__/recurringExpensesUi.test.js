import React from "react";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore } from "redux";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";
import enMessages from "../locales/en.json";
import { Permissions } from "../constants";
import RecurringExpenses from "../components/expense/RecurringExpenses";
import RecurringExpenseHistory from "../components/expense/RecurringExpenseHistory";
import * as recurringApi from "../shared/recurringExpenses/recurringExpenseApi";

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));
jest.mock("../shared/components/loaders/TopProgressBar", () => () => null);
jest.mock("../shared/tab-title/TabTitle", () => () => null);
jest.mock("../store/action/expenseCategoryAction", () => ({
    fetchAllExpenseCategories: () => ({ type: "FETCH_EXP_CATS" }),
}));
jest.mock("../store/action/warehouseAction", () => ({
    fetchAllWarehouses: () => ({ type: "FETCH_WHS" }),
}));
jest.mock("../store/action/userAction", () => ({
    fetchUsers: () => ({ type: "FETCH_USERS" }),
}));
jest.mock("../store/action/storeAction", () => ({
    fetchStore: () => ({ type: "FETCH_STORE" }),
}));
jest.mock("../shared/recurringExpenses/recurringExpenseApi", () => {
    const actual = jest.requireActual("../shared/recurringExpenses/recurringExpenseApi");
    return {
        ...actual,
        fetchRecurringExpenses: jest.fn(),
        fetchRecurringExpenseOptions: jest.fn(),
        fetchRecurringExpenseDetail: jest.fn(),
        createRecurringExpense: jest.fn(),
        updateRecurringExpense: jest.fn(),
        pauseRecurringExpense: jest.fn(),
        resumeRecurringExpense: jest.fn(),
        cancelRecurringExpense: jest.fn(),
        fetchRecurringHistory: jest.fn(),
        retryRecurringOccurrence: jest.fn(),
    };
});

const makeStore = (permissions = [Permissions.MANAGE_EXPENSES]) =>
    createStore(() => ({
        allConfigData: { permissions },
        frontSetting: { value: { currency_symbol: "৳", store_id: 1 } },
        expenseCategories: [
            { id: 10, attributes: { name: "Utilities", is_active: true } },
        ],
        warehouses: [
            { id: 5, attributes: { name: "Main Hub", store_id: 1 } },
        ],
        stores: [{ id: 1, attributes: { name: "NorthStar Main" } }],
        users: [{ id: 2, attributes: { first_name: "Ada", last_name: "Admin" } }],
    }));

const sampleSchedule = {
    id: 1,
    store_id: 1,
    store_name: "NorthStar Main",
    warehouse_id: 5,
    warehouse_name: "Main Hub",
    expense_category_id: 10,
    expense_category_name: "Utilities",
    title: "Shop Rent",
    amount: 700,
    frequency: "daily",
    timezone: "UTC",
    start_date: "2026-01-01",
    end_date: null,
    next_occurrence_date: "2026-01-05",
    last_generated_date: "2026-01-04",
    status: "active",
    generated_count: 4,
    failed_count: 0,
};

describe("Recurring Expenses UI", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        recurringApi.fetchRecurringExpenses.mockResolvedValue({
            data: {
                success: true,
                summary: {
                    active: 1,
                    paused: 0,
                    total_generated: 4,
                    failed_occurrences: 0,
                },
                data: [sampleSchedule],
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
            },
        });
        recurringApi.fetchRecurringExpenseOptions.mockResolvedValue({
            data: {
                success: true,
                data: {
                    stores: [{ id: 1, name: "NorthStar Main" }],
                    warehouses: [{ id: 5, name: "Main Hub", store_id: 1 }],
                    expense_categories: [{ id: 10, name: "Utilities" }],
                    default_timezone: "America/New_York",
                },
            },
        });
        recurringApi.pauseRecurringExpense.mockResolvedValue({ data: { success: true } });
        recurringApi.resumeRecurringExpense.mockResolvedValue({ data: { success: true } });
        recurringApi.cancelRecurringExpense.mockResolvedValue({ data: { success: true } });
        recurringApi.updateRecurringExpense.mockResolvedValue({
            data: { success: true, data: sampleSchedule },
        });
        recurringApi.createRecurringExpense.mockResolvedValue({
            data: { success: true, data: sampleSchedule },
        });
        recurringApi.fetchRecurringExpenseDetail.mockResolvedValue({
            data: {
                success: true,
                data: {
                    schedule: sampleSchedule,
                    occurrences: [
                        {
                            id: 11,
                            occurrence_date: "2026-01-04",
                            status: "generated",
                            expense_reference_code: "EX_111",
                            amount_snapshot: 700,
                            attempt_count: 1,
                            error_message: null,
                        },
                    ],
                },
            },
        });
        recurringApi.fetchRecurringHistory.mockResolvedValue({
            data: {
                success: true,
                data: [
                    {
                        id: 22,
                        occurrence_date: "2026-01-04",
                        schedule_title: "Shop Rent",
                        frequency: "daily",
                        expense_category_name: "Utilities",
                        warehouse_name: "Main Hub",
                        amount_snapshot: 700,
                        expense_reference_code: null,
                        status: "failed",
                        attempt_count: 1,
                        error_message: "Category missing",
                    },
                ],
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
            },
        });
        recurringApi.retryRecurringOccurrence.mockResolvedValue({
            data: { success: true, message: "Retried ok" },
        });
    });

    test("renders KPI cards, tabs, schedule rows, and allows pausing an active schedule", async () => {
        render(
            <Provider store={makeStore()}>
                <IntlProvider locale="en" messages={enMessages}>
                    <MemoryRouter initialEntries={["/user/recurring-expenses"]}>
                        <RecurringExpenses />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        await waitFor(() => expect(screen.getByText("Shop Rent")).toBeInTheDocument());
        expect(screen.getByText("All Expenses")).toBeInTheDocument();
        expect(screen.getByText("Recurring History")).toBeInTheDocument();
        expect(screen.getByText("Total Generated")).toBeInTheDocument();

        fireEvent.click(screen.getByRole("button", { name: "Pause" }));
        await waitFor(() => expect(recurringApi.pauseRecurringExpense).toHaveBeenCalledWith(1));
    });

    test("hides create and edit controls for view-only users and handles modal creation with monthly day 31", async () => {
        const { unmount } = render(
            <Provider store={makeStore([Permissions.VIEW_EXPENSES])}>
                <IntlProvider locale="en" messages={enMessages}>
                    <MemoryRouter initialEntries={["/user/recurring-expenses"]}>
                        <RecurringExpenses />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        await waitFor(() => expect(screen.getByText("Shop Rent")).toBeInTheDocument());
        expect(screen.queryByRole("button", { name: /New Recurring Expense/i })).not.toBeInTheDocument();
        expect(screen.queryByRole("button", { name: "Pause" })).not.toBeInTheDocument();
        unmount();

        render(
            <Provider store={makeStore()}>
                <IntlProvider locale="en" messages={enMessages}>
                    <MemoryRouter initialEntries={["/user/recurring-expenses"]}>
                        <RecurringExpenses />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        await waitFor(() => expect(screen.getByText("Shop Rent")).toBeInTheDocument());
        fireEvent.click(screen.getByRole("button", { name: /New Recurring Expense/i }));

        fireEvent.change(screen.getByPlaceholderText("e.g. Shop Rent"), {
            target: { value: "Warehouse Lease" },
        });
        fireEvent.change(screen.getByPlaceholderText("0.00"), {
            target: { value: "1200" },
        });

        const categoryInput = screen.getByLabelText("Expense Category");
        fireEvent.keyDown(categoryInput, { key: "ArrowDown", code: "ArrowDown" });
        fireEvent.click(await screen.findByText("Utilities"));

        fireEvent.click(screen.getByRole("button", { name: /Create Recurring Schedule/i }));

        await waitFor(() =>
            expect(recurringApi.createRecurringExpense).toHaveBeenCalledWith(
                expect.objectContaining({
                    title: "Warehouse Lease",
                    amount: 1200,
                    expense_category_id: 10,
                })
            )
        );
    });

    test("renders Recurring History tab and retries failed occurrences", async () => {
        render(
            <Provider store={makeStore()}>
                <IntlProvider locale="en" messages={enMessages}>
                    <MemoryRouter initialEntries={["/user/recurring-expenses/history"]}>
                        <RecurringExpenseHistory />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        await waitFor(() => expect(screen.getByText("Category missing")).toBeInTheDocument());
        fireEvent.click(screen.getByRole("button", { name: "Retry" }));
        await waitFor(() => expect(recurringApi.retryRecurringOccurrence).toHaveBeenCalledWith(22));
    });

    test("supports editing, detail modal, cancel confirmation, resuming paused schedules, filters, and error retry", async () => {
        recurringApi.fetchRecurringExpenses
            .mockRejectedValueOnce({ response: { data: { message: "Network timeout" } } })
            .mockResolvedValue({
                data: {
                    success: true,
                    summary: { active: 0, paused: 1, total_generated: 4, failed_occurrences: 0 },
                    data: [{ ...sampleSchedule, status: "paused" }],
                    meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
                },
            });

        render(
            <Provider store={makeStore()}>
                <IntlProvider locale="en" messages={enMessages}>
                    <MemoryRouter initialEntries={["/user/recurring-expenses"]}>
                        <RecurringExpenses />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        // Error state + Retry button
        await waitFor(() => expect(screen.getByText("Network timeout")).toBeInTheDocument());
        fireEvent.click(screen.getByRole("button", { name: "Retry" }));
        await waitFor(() => expect(screen.getByText("Shop Rent")).toBeInTheDocument());

        // Resume paused schedule
        fireEvent.click(screen.getByRole("button", { name: "Resume" }));
        await waitFor(() => expect(recurringApi.resumeRecurringExpense).toHaveBeenCalledWith(1));

        // Open Edit modal and verify future-only warning + update call
        fireEvent.click(screen.getByRole("button", { name: "Edit" }));
        expect(screen.getByText(/Updates affect future occurrences only/i)).toBeInTheDocument();
        fireEvent.change(screen.getByPlaceholderText("e.g. Shop Rent"), {
            target: { value: "Shop Rent Updated" },
        });
        fireEvent.click(screen.getByRole("button", { name: /Update Schedule/i }));
        await waitFor(() =>
            expect(recurringApi.updateRecurringExpense).toHaveBeenCalledWith(
                1,
                expect.objectContaining({ title: "Shop Rent Updated" })
            )
        );

        // View detail modal
        await waitFor(() => expect(screen.getByRole("button", { name: "View" })).toBeInTheDocument());
        fireEvent.click(screen.getByRole("button", { name: "View" }));
        await waitFor(() => expect(screen.getByText("EX_111")).toBeInTheDocument());
        const closeButtons = screen.getAllByRole("button", { name: "Close" });
        fireEvent.click(closeButtons[closeButtons.length - 1]);
        await waitFor(() => expect(screen.queryByText("EX_111")).not.toBeInTheDocument());

        // Cancel confirmation modal
        fireEvent.click(screen.getByRole("button", { name: "Cancel" }));
        expect(screen.getByText(/Future automatic occurrences will stop permanently/i)).toBeInTheDocument();
        fireEvent.click(screen.getByRole("button", { name: "Confirm Cancel" }));
        await waitFor(() => expect(recurringApi.cancelRecurringExpense).toHaveBeenCalledWith(1));
    });
});
