import React from "react";
import { render, screen, fireEvent, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { applyMiddleware, createStore } from "redux";
import thunk from "redux-thunk";
import { IntlProvider } from "react-intl";
import EditSaleModal from "../components/sales/EditSaleModal";
import DeleteSale from "../components/sales/DeleteSale";
import apiConfig from "../config/apiConfig";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    put: jest.fn(),
    delete: jest.fn(),
}));

const createTestStore = (initialState = {}) => {
    return createStore((state = initialState) => state, applyMiddleware(thunk));
};

describe("Sales Table Sticky Action Column & Confirmation Dialogs", () => {
    describe("EditSaleModal Component", () => {
        test("renders warning title, message, reference badge and correct buttons", () => {
            const onConfirm = jest.fn();
            const onCancel = jest.fn();
            const item = { id: 101, reference_code: "SA_TEST_999" };

            render(
                <EditSaleModal
                    editModel={true}
                    item={item}
                    onConfirm={onConfirm}
                    onCancel={onCancel}
                />
            );

            expect(screen.getByText("Warning: Edit Sale")).toBeInTheDocument();
            expect(
                screen.getByText(/Are you sure you want to edit this completed sale\?/)
            ).toBeInTheDocument();
            expect(screen.getByText("Reference: SA_TEST_999")).toBeInTheDocument();
            expect(screen.getByText("Yes, Continue")).toBeInTheDocument();
            expect(screen.getByText("No, Cancel")).toBeInTheDocument();
        });

        test("calls onCancel when 'No, Cancel' is clicked", () => {
            const onConfirm = jest.fn();
            const onCancel = jest.fn();
            const item = { id: 101, reference_code: "SA_TEST_999" };

            render(
                <EditSaleModal
                    editModel={true}
                    item={item}
                    onConfirm={onConfirm}
                    onCancel={onCancel}
                />
            );

            fireEvent.click(screen.getByText("No, Cancel"));
            expect(onCancel).toHaveBeenCalledTimes(1);
            expect(onConfirm).not.toHaveBeenCalled();
        });

        test("calls onConfirm when 'Yes, Continue' is clicked", () => {
            const onConfirm = jest.fn();
            const onCancel = jest.fn();
            const item = { id: 101, reference_code: "SA_TEST_999" };

            render(
                <EditSaleModal
                    editModel={true}
                    item={item}
                    onConfirm={onConfirm}
                    onCancel={onCancel}
                />
            );

            fireEvent.click(screen.getByText("Yes, Continue"));
            expect(onConfirm).toHaveBeenCalledTimes(1);
            expect(onCancel).not.toHaveBeenCalled();
        });

        test("does not render when editModel is false", () => {
            const onConfirm = jest.fn();
            const onCancel = jest.fn();

            const { container } = render(
                <EditSaleModal
                    editModel={false}
                    item={null}
                    onConfirm={onConfirm}
                    onCancel={onCancel}
                />
            );

            expect(container.firstChild).toBeNull();
        });
    });

    describe("DeleteSale Component", () => {
        beforeEach(() => {
            jest.clearAllMocks();
        });

        test("renders destructive confirmation title, message, reference badge and buttons", () => {
            const store = createTestStore();
            const onClickDeleteModel = jest.fn();
            const item = { id: 202, reference_code: "SA_DEL_123" };

            render(
                <Provider store={store}>
                    <DeleteSale
                        deleteModel={true}
                        onDelete={item}
                        onClickDeleteModel={onClickDeleteModel}
                    />
                </Provider>
            );

            expect(screen.getByText("Confirm Sale Deletion")).toBeInTheDocument();
            expect(
                screen.getByText(/Are you sure you want to delete this sale\?/)
            ).toBeInTheDocument();
            expect(screen.getByText("Reference: SA_DEL_123")).toBeInTheDocument();
            expect(screen.getByText("Yes, Delete Sale")).toBeInTheDocument();
            expect(screen.getByText("No, Keep Sale")).toBeInTheDocument();
        });

        test("calls onClickDeleteModel(false) without API call when 'No, Keep Sale' is clicked", () => {
            const store = createTestStore();
            const onClickDeleteModel = jest.fn();
            const item = { id: 202, reference_code: "SA_DEL_123" };

            render(
                <Provider store={store}>
                    <DeleteSale
                        deleteModel={true}
                        onDelete={item}
                        onClickDeleteModel={onClickDeleteModel}
                    />
                </Provider>
            );

            fireEvent.click(screen.getByText("No, Keep Sale"));
            expect(onClickDeleteModel).toHaveBeenCalledWith(false);
            expect(apiConfig.delete).not.toHaveBeenCalled();
        });

        test("executes delete API and closes modal on success", async () => {
            apiConfig.delete.mockResolvedValueOnce({ data: { message: "Sale deleted successfully" } });
            const store = createTestStore();
            const onClickDeleteModel = jest.fn();
            const item = { id: 202, reference_code: "SA_DEL_123" };

            render(
                <Provider store={store}>
                    <DeleteSale
                        deleteModel={true}
                        onDelete={item}
                        onClickDeleteModel={onClickDeleteModel}
                    />
                </Provider>
            );

            fireEvent.click(screen.getByText("Yes, Delete Sale"));

            await waitFor(() => {
                expect(apiConfig.delete).toHaveBeenCalledWith("/sales/202");
                expect(onClickDeleteModel).toHaveBeenCalledWith(false);
            });
        });

        test("does not close modal when deletion fails (e.g. sale returns exist)", async () => {
            apiConfig.delete.mockRejectedValueOnce({
                response: {
                    data: {
                        message: "Cannot delete sale: one or more sale returns exist for this sale.",
                    },
                },
            });
            const store = createTestStore();
            const onClickDeleteModel = jest.fn();
            const item = { id: 202, reference_code: "SA_DEL_BLOCKED" };

            render(
                <Provider store={store}>
                    <DeleteSale
                        deleteModel={true}
                        onDelete={item}
                        onClickDeleteModel={onClickDeleteModel}
                    />
                </Provider>
            );

            fireEvent.click(screen.getByText("Yes, Delete Sale"));

            await waitFor(() => {
                expect(apiConfig.delete).toHaveBeenCalledWith("/sales/202");
            });

            expect(onClickDeleteModel).not.toHaveBeenCalled();
        });

        test("blocks double submission while deletion is in flight", async () => {
            let resolveApi;
            const pendingPromise = new Promise((resolve) => {
                resolveApi = resolve;
            });
            apiConfig.delete.mockReturnValue(pendingPromise);

            const store = createTestStore();
            const onClickDeleteModel = jest.fn();
            const item = { id: 202, reference_code: "SA_DEL_123" };

            render(
                <Provider store={store}>
                    <DeleteSale
                        deleteModel={true}
                        onDelete={item}
                        onClickDeleteModel={onClickDeleteModel}
                    />
                </Provider>
            );

            const deleteButton = screen.getByText("Yes, Delete Sale");
            // First click
            fireEvent.click(deleteButton);
            // Second click while in-flight
            fireEvent.click(deleteButton);

            expect(apiConfig.delete).toHaveBeenCalledTimes(1);

            // Now resolve
            resolveApi({ data: { message: "Sale deleted" } });
            await waitFor(() => {
                expect(onClickDeleteModel).toHaveBeenCalledWith(false);
            });
        });
    });
});

    describe("Action Column & Dropdown Integration", () => {
        const ActionDropDownButton = require("../shared/action-buttons/ActionDropDownButton").default;

        const messages = {
            "globally.view.tooltip.label": "View",
            "globally.pdf.download.label": "Download PDF",
            "globally.receipt.download.label": "Download Receipt",
            "globally.show.payment.label": "Show Payment",
            "globally.delete.tooltip.label": "Delete",
            "sale-return.create.title": "Create Sale Return",
        };

        test("ActionDropDownButton renders all required menu options correctly", () => {
            const onPdfClick = jest.fn();
            const onReceiptClick = jest.fn();
            const onShowPaymentClick = jest.fn();
            const goToDetailScreen = jest.fn();
            const onClickDeleteModel = jest.fn();
            const onCreateSaleReturnClick = jest.fn();

            const item = {
                id: 101,
                payment_status: 1, // Paid
                is_return: 0,
            };

            const store = createTestStore({
                config: ["manage_sale_return"],
            });

            render(
                <Provider store={store}>
                    <IntlProvider locale="en" messages={messages}>
                        <ActionDropDownButton
                            item={item}
                            title="Sale"
                            isViewIcon={true}
                            goToDetailScreen={goToDetailScreen}
                            isPdfIcon={true}
                            onPdfClick={onPdfClick}
                            isReceiptIcon={true}
                            onReceiptClick={onReceiptClick}
                            isPaymentShow={true}
                            onShowPaymentClick={onShowPaymentClick}
                            isCreateSaleReturn={true}
                            onCreateSaleReturnClick={onCreateSaleReturnClick}
                            isDeleteMode={true}
                            onClickDeleteModel={onClickDeleteModel}
                        />
                    </IntlProvider>
                </Provider>
            );

            // Open dropdown
            const toggle = screen.getByRole("button");
            fireEvent.click(toggle);

            // Verify all options
            expect(screen.getByText(/View Sale/i)).toBeInTheDocument();
            expect(screen.getByText(/Download PDF/i)).toBeInTheDocument();
            expect(screen.getByText(/Download Receipt/i)).toBeInTheDocument();
            expect(screen.getByText(/Show Payment/i)).toBeInTheDocument();
            expect(screen.getByText(/Delete Sale/i)).toBeInTheDocument();
        });

        test("Delete Sale in dropdown triggers onClickDeleteModel with item", () => {
            const onClickDeleteModel = jest.fn();
            const item = { id: 303, reference_code: "SA_TEST_303" };

            const store = createTestStore({ config: [] });

            render(
                <Provider store={store}>
                    <IntlProvider locale="en" messages={messages}>
                        <ActionDropDownButton
                            item={item}
                            title="Sale"
                            isDeleteMode={true}
                            onClickDeleteModel={onClickDeleteModel}
                        />
                    </IntlProvider>
                </Provider>
            );

            // Open dropdown
            fireEvent.click(screen.getByRole("button"));

            // Click Delete Sale
            fireEvent.click(screen.getByText(/Delete Sale/i));
            expect(onClickDeleteModel).toHaveBeenCalledWith(item);
        });
    });
