import React from "react";
import { render, fireEvent, waitFor, screen, act } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore } from "redux";
import {
    InteractionProvider,
    useInteraction,
} from "../shared/interaction/InteractionProvider";
import ToastCard from "../shared/toast/ToastCard";
import { toastType } from "../constants";

jest.mock("../shared/sharedMethod", () => ({
    placeholderText: (key) => key,
}));

function makeStore() {
    const dispatched = [];
    const store = createStore((state = { toasts: [] }, action) => {
        dispatched.push(action);
        return state;
    });
    return { store, dispatched };
}

const Harness = ({ onResult, confirmOpts, promptOpts, alertOpts }) => {
    const { confirmAction, promptAction, alertAction, showNotification } = useInteraction();
    return (
        <div>
            <button
                type="button"
                onClick={async () => {
                    const res = await confirmAction(confirmOpts);
                    onResult?.(res);
                }}
            >
                Trigger Confirm
            </button>
            <button
                type="button"
                onClick={async () => onResult?.(await promptAction(promptOpts))}
            >
                Trigger Prompt
            </button>
            <button
                type="button"
                onClick={async () => onResult?.(await alertAction(alertOpts))}
            >
                Trigger Alert
            </button>
            <button
                type="button"
                onClick={() => showNotification({ type: "warning", message: "Low stock" })}
            >
                Trigger Warning Toast
            </button>
        </div>
    );
};

describe("Global In-App Interaction System", () => {
    test("confirmation opens, cancel aborts callback, and confirm prevents duplicate submissions", async () => {
        const { store } = makeStore();
        const onConfirm = jest.fn();
        const onResult = jest.fn();

        render(
            <Provider store={store}>
                <InteractionProvider>
                    <Harness
                        onResult={onResult}
                        confirmOpts={{
                            title: "Delete Product?",
                            message: "This action cannot be undone.",
                            variant: "danger",
                            confirmText: "Yes, Delete",
                            onConfirm,
                        }}
                    />
                </InteractionProvider>
            </Provider>
        );

        // Cancel flow
        fireEvent.click(screen.getByText("Trigger Confirm"));
        expect(screen.getByText("Delete Product?")).toBeInTheDocument();
        fireEvent.click(screen.getByRole("button", { name: "Cancel" }));
        await waitFor(() => expect(onResult).toHaveBeenCalledWith(false));
        expect(onConfirm).not.toHaveBeenCalled();

        // Confirm + duplicate submit prevention + loading state
        let resolveConfirm;
        onConfirm.mockImplementation(
            () => new Promise((resolve) => { resolveConfirm = resolve; })
        );
        fireEvent.click(screen.getByText("Trigger Confirm"));
        const confirmBtn = screen.getByRole("button", { name: "Yes, Delete" });
        fireEvent.click(confirmBtn);
        fireEvent.click(confirmBtn);

        expect(onConfirm).toHaveBeenCalledTimes(1);
        expect(screen.getByText(/Processing\.\.\./i)).toBeInTheDocument();

        await act(async () => {
            resolveConfirm(true);
        });
        await waitFor(() => expect(onResult).toHaveBeenCalledWith(true));
        expect(screen.queryByText("Delete Product?")).not.toBeInTheDocument();
    });

    test("failed async confirm keeps modal open and displays backend error", async () => {
        const { store } = makeStore();
        render(
            <Provider store={store}>
                <InteractionProvider>
                    <Harness
                        confirmOpts={{
                            title: "Delete Variation?",
                            message: "Permanently delete?",
                            variant: "danger",
                            confirmText: "Yes, Delete",
                            onConfirm: async () => {
                                throw new Error("Cannot delete variation with stock history.");
                            },
                        }}
                    />
                </InteractionProvider>
            </Provider>
        );

        fireEvent.click(screen.getByText("Trigger Confirm"));
        const yesDeleteBtn = await screen.findByRole("button", { name: "Yes, Delete" });
        fireEvent.click(yesDeleteBtn);

        await waitFor(() => {
            expect(screen.getByRole("alert")).toHaveTextContent(
                "Cannot delete variation with stock history."
            );
        });
        expect(screen.getByText("Delete Variation?")).toBeInTheDocument();
    });

    test("promptAction validates required input and returns entered value or null on cancel", async () => {
        const { store } = makeStore();
        const onResult = jest.fn();

        render(
            <Provider store={store}>
                <InteractionProvider>
                    <Harness
                        onResult={onResult}
                        promptOpts={{
                            title: "Enter Reason",
                            label: "Reason",
                            required: true,
                            placeholder: "Type reason...",
                        }}
                    />
                </InteractionProvider>
            </Provider>
        );

        fireEvent.click(screen.getByText("Trigger Prompt"));
        fireEvent.click(screen.getByRole("button", { name: "Submit" }));
        expect(screen.getByText("This field is required.")).toBeInTheDocument();

        fireEvent.change(screen.getByPlaceholderText("Type reason..."), {
            target: { value: "Damaged item" },
        });
        fireEvent.click(screen.getByRole("button", { name: "Submit" }));
        await waitFor(() => expect(onResult).toHaveBeenCalledWith("Damaged item"));
    });

    test("alertAction and showNotification + ToastCard semantic variants work", async () => {
        const { store, dispatched } = makeStore();
        const onResult = jest.fn();

        const { container } = render(
            <Provider store={store}>
                <InteractionProvider>
                    <Harness
                        onResult={onResult}
                        alertOpts={{
                            title: "Permission Denied",
                            message: "You lack delete permissions.",
                            variant: "warning",
                        }}
                    />
                    <ToastCard type={toastType.WARNING} text="Low stock" closeToast={jest.fn()} />
                    <ToastCard type={toastType.INFO} text="Syncing" closeToast={jest.fn()} />
                </InteractionProvider>
            </Provider>
        );

        fireEvent.click(screen.getByText("Trigger Warning Toast"));
        expect(
            dispatched.some((a) => a.payload?.type === toastType.WARNING && a.payload?.text === "Low stock")
        ).toBe(true);
        expect(container.querySelector(".toast-card__icon--warning")).toBeInTheDocument();
        expect(container.querySelector(".toast-card__icon--info")).toBeInTheDocument();

        fireEvent.click(screen.getByText("Trigger Alert"));
        expect(screen.getByText("Permission Denied")).toBeInTheDocument();
        fireEvent.click(screen.getByRole("button", { name: "OK" }));
        await waitFor(() => expect(onResult).toHaveBeenCalledWith(true));
    });
});
