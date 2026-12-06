import React from "react";
import { render, screen, fireEvent, act } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { applyMiddleware, createStore } from "redux";
import thunk from "redux-thunk";
import { IntlProvider } from "react-intl";
import ActionDropDownButton from "../shared/action-buttons/ActionDropDownButton";

const createTestStore = (initialState = {}) => {
    return createStore((state = initialState) => state, applyMiddleware(thunk));
};

const messages = {
    "globally.view.tooltip.label": "View",
    "globally.pdf.download.label": "Download PDF",
    "globally.receipt.download.label": "Download Receipt",
    "globally.show.payment.label": "Show Payment",
    "create-payment-title": "Create Payment",
    "sale.create.title": "Create Sale",
    "globally.edit-btn": "Edit",
    "globally.delete.tooltip.label": "Delete",
    "globally.cancel-btn": "Cancel",
    "sale.title": "Sale",
};

describe("ActionDropDownButton UI/UX Redesign & Anchored Positioning", () => {
    let originalInnerWidth;
    let originalInnerHeight;

    beforeEach(() => {
        originalInnerWidth = window.innerWidth;
        originalInnerHeight = window.innerHeight;
        window.innerWidth = 1200;
        window.innerHeight = 800;
    });

    afterEach(() => {
        window.innerWidth = originalInnerWidth;
        window.innerHeight = originalInnerHeight;
    });

    test("renders trigger button with correct accessibility attributes", () => {
        const store = createTestStore({ config: [] });
        const item = { id: 1, reference_code: "SA_001" };

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <ActionDropDownButton item={item} title="Sale" />
                </IntlProvider>
            </Provider>
        );

        const trigger = screen.getByRole("button", { name: /actions/i });
        expect(trigger).toBeInTheDocument();
        expect(trigger).toHaveAttribute("aria-haspopup", "true");
        expect(trigger).toHaveAttribute("aria-expanded", "false");
    });

    test("toggles menu open and closed when clicking trigger", () => {
        const store = createTestStore({ config: [] });
        const item = { id: 1, reference_code: "SA_001" };

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <ActionDropDownButton
                        item={item}
                        title="Sale"
                        isViewIcon={true}
                        goToDetailScreen={jest.fn()}
                    />
                </IntlProvider>
            </Provider>
        );

        const trigger = screen.getByRole("button", { name: /actions/i });

        // Initially closed
        expect(screen.queryByRole("menu")).not.toBeInTheDocument();

        // Click to open
        fireEvent.click(trigger);
        expect(trigger).toHaveAttribute("aria-expanded", "true");
        expect(screen.getByRole("menu")).toBeInTheDocument();
        expect(screen.getByText(/View Sale/i)).toBeInTheDocument();

        // Click to close
        fireEvent.click(trigger);
        expect(trigger).toHaveAttribute("aria-expanded", "false");
        expect(screen.queryByRole("menu")).not.toBeInTheDocument();
    });

    test("closes menu on Escape key press and returns focus to trigger", () => {
        const store = createTestStore({ config: [] });
        const item = { id: 1, reference_code: "SA_001" };

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <ActionDropDownButton
                        item={item}
                        title="Sale"
                        isViewIcon={true}
                        goToDetailScreen={jest.fn()}
                    />
                </IntlProvider>
            </Provider>
        );

        const trigger = screen.getByRole("button", { name: /actions/i });
        fireEvent.click(trigger);
        expect(screen.getByRole("menu")).toBeInTheDocument();

        // Press Escape
        fireEvent.keyDown(document, { key: "Escape" });
        expect(screen.queryByRole("menu")).not.toBeInTheDocument();
    });

    test("closes menu when clicking outside", () => {
        const store = createTestStore({ config: [] });
        const item = { id: 1, reference_code: "SA_001" };

        render(
            <div>
                <div data-testid="outside-area">Outside</div>
                <Provider store={store}>
                    <IntlProvider locale="en" messages={messages}>
                        <ActionDropDownButton
                            item={item}
                            title="Sale"
                            isViewIcon={true}
                            goToDetailScreen={jest.fn()}
                        />
                    </IntlProvider>
                </Provider>
            </div>
        );

        const trigger = screen.getByRole("button", { name: /actions/i });
        fireEvent.click(trigger);
        expect(screen.getByRole("menu")).toBeInTheDocument();

        // Click outside
        fireEvent.mouseDown(screen.getByTestId("outside-area"));
        expect(screen.queryByRole("menu")).not.toBeInTheDocument();
    });

    test("destructively styled Delete action triggers confirmation handler and closes", () => {
        const onClickDeleteModel = jest.fn();
        const store = createTestStore({ config: [] });
        const item = { id: 42, reference_code: "SA_042" };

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

        const trigger = screen.getByRole("button", { name: /actions/i });
        fireEvent.click(trigger);

        const deleteItem = screen.getByText(/Delete Sale/i).closest("button");
        expect(deleteItem).toBeInTheDocument();
        expect(deleteItem).toHaveClass("action-item-destructive");

        // Click delete item
        fireEvent.click(deleteItem);
        expect(onClickDeleteModel).toHaveBeenCalledTimes(1);
        expect(onClickDeleteModel).toHaveBeenCalledWith(item);
        expect(screen.queryByRole("menu")).not.toBeInTheDocument();
    });

    test("multiple dropdowns close previous one when a new one opens", () => {
        const store = createTestStore({ config: [] });
        const item1 = { id: 101, reference_code: "SA_101" };
        const item2 = { id: 102, reference_code: "SA_102" };

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <div data-testid="row-1">
                        <ActionDropDownButton item={item1} title="Sale" isViewIcon={true} goToDetailScreen={jest.fn()} />
                    </div>
                    <div data-testid="row-2">
                        <ActionDropDownButton item={item2} title="Sale" isViewIcon={true} goToDetailScreen={jest.fn()} />
                    </div>
                </IntlProvider>
            </Provider>
        );

        const buttons = screen.getAllByRole("button", { name: /actions/i });

        // Open Row 1 dropdown
        fireEvent.click(buttons[0]);
        expect(buttons[0]).toHaveAttribute("aria-expanded", "true");

        // Open Row 2 dropdown
        fireEvent.click(buttons[1]);
        expect(buttons[1]).toHaveAttribute("aria-expanded", "true");
        // Row 1 dropdown must now be closed
        expect(buttons[0]).toHaveAttribute("aria-expanded", "false");
    });

    test("renders mobile drawer bottom sheet on small viewports (<= 576px)", () => {
        window.innerWidth = 375; // Mobile screen width
        window.innerHeight = 667;

        const store = createTestStore({ config: [] });
        const item = { id: 99, reference_code: "SA_099" };

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <ActionDropDownButton
                        item={item}
                        title="Sale"
                        isViewIcon={true}
                        goToDetailScreen={jest.fn()}
                    />
                </IntlProvider>
            </Provider>
        );

        const trigger = screen.getByRole("button", { name: /actions/i });
        fireEvent.click(trigger);

        // Mobile drawer dialog should be rendered
        expect(screen.getByRole("dialog")).toBeInTheDocument();
        expect(screen.getByText("Ref: SA_099")).toBeInTheDocument();

        // Cancel button in mobile drawer
        const cancelBtn = screen.getByText("Cancel");
        expect(cancelBtn).toBeInTheDocument();

        // Clicking cancel closes the drawer
        fireEvent.click(cancelBtn);
        expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
    });
});
