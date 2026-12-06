import React from "react";
import { render, fireEvent, waitFor, screen, act } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore, applyMiddleware } from "redux";
import thunk from "redux-thunk";
import DeleteSale from "../components/sales/DeleteSale";
import { InteractionProvider } from "../shared/interaction/InteractionProvider";
import saleReducer from "../store/reducers/saleReducer";
import HoldListReducer from "../store/reducers/pos/HoldListReducer";
import apiConfig from "../config/apiConfig";
import { saleActionType, toastType } from "../constants";

jest.mock("../config/apiConfig", () => ({
    delete: jest.fn(),
    get: jest.fn(),
    post: jest.fn(),
}));

jest.mock("../shared/sharedMethod", () => ({
    getFormattedMessage: (id) => id,
}));

jest.mock("../store/action/toastAction", () => ({
    addToast: (payload) => ({ type: "ADD_TOAST", payload }),
}));

jest.mock("../store/action/updateBrand", () => ({
    callFetchDataApi: (flag) => ({ type: "CALL_FETCH_DATA_API", payload: flag }),
}));

jest.mock("../store/action/totalRecordAction", () => ({
    removeFromTotalRecord: (n) => ({ type: "REMOVE_FROM_TOTAL_RECORD", payload: n }),
}));

function makeTestStore(
    initialSales = [
        { id: 101, reference_code: "SA_1111" },
        { id: 102, reference_code: "SA_1112" },
    ]
) {
    const dispatched = [];
    const reducer = (state = { sales: initialSales }, action) => {
        dispatched.push(action);
        return { sales: saleReducer(state.sales, action) };
    };
    const store = createStore(reducer, applyMiddleware(thunk));
    return { store, dispatched };
}

describe("Sales Delete Confirmation Flow (via InteractionProvider)", () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    test("successful deletion shows loading, prevents double submit, closes modal, and refreshes list", async () => {
        let resolveDelete;
        apiConfig.delete.mockImplementation(
            () => new Promise((resolve) => { resolveDelete = resolve; })
        );

        const { store, dispatched } = makeTestStore();
        const onClickDeleteModel = jest.fn();

        render(
            <Provider store={store}>
                <InteractionProvider>
                    <DeleteSale
                        deleteModel={true}
                        onDelete={{ id: 101, reference_code: "SA_1111" }}
                        onClickDeleteModel={onClickDeleteModel}
                    />
                </InteractionProvider>
            </Provider>
        );

        const confirmBtn = await screen.findByRole("button", { name: /Yes, Delete Sale/i });

        // Rapid double click
        fireEvent.click(confirmBtn);
        fireEvent.click(confirmBtn);

        expect(apiConfig.delete).toHaveBeenCalledTimes(1);
        expect(apiConfig.delete).toHaveBeenCalledWith("/sales/101");
        expect(screen.getByText(/Processing\.\.\./i)).toBeInTheDocument();

        await act(async () => {
            resolveDelete({ data: { success: true } });
        });

        await waitFor(() => {
            expect(onClickDeleteModel).toHaveBeenCalledWith(false);
        });

        expect(store.getState().sales.map((s) => s.id)).toEqual([102]);
        expect(dispatched.some((a) => a.type === "CALL_FETCH_DATA_API" && a.payload === true)).toBe(true);
        expect(dispatched.some((a) => a.type === "REMOVE_FROM_TOTAL_RECORD" && a.payload === 1)).toBe(true);
        expect(dispatched.some((a) => a.type === saleActionType.DELETE_SALE && a.payload === 101)).toBe(true);
        expect(dispatched.some((a) => a.type === "ADD_TOAST" && a.payload?.text === "sale.success.delete.message")).toBe(true);
    });

    test("failed deletion keeps modal open, shows actual error message, and does not remove sale", async () => {
        apiConfig.delete.mockRejectedValueOnce({
            response: {
                data: {
                    message: "Cannot delete sale: one or more sale returns exist for this sale.",
                },
            },
        });

        const { store, dispatched } = makeTestStore();
        const onClickDeleteModel = jest.fn();

        render(
            <Provider store={store}>
                <InteractionProvider>
                    <DeleteSale
                        deleteModel={true}
                        onDelete={{ id: 101, reference_code: "SA_1111" }}
                        onClickDeleteModel={onClickDeleteModel}
                    />
                </InteractionProvider>
            </Provider>
        );

        fireEvent.click(await screen.findByRole("button", { name: /Yes, Delete Sale/i }));

        await waitFor(() => {
            expect(screen.getByRole("alert")).toHaveTextContent(
                "Cannot delete sale: one or more sale returns exist for this sale."
            );
        });

        expect(onClickDeleteModel).not.toHaveBeenCalled();
        expect(store.getState().sales.map((s) => s.id)).toEqual([101, 102]);
        expect(dispatched.some((a) => a.type === saleActionType.DELETE_SALE)).toBe(false);
        expect(
            dispatched.some(
                (a) =>
                    a.type === "ADD_TOAST" &&
                    a.payload?.type === toastType.ERROR &&
                    a.payload?.text === "Cannot delete sale: one or more sale returns exist for this sale."
            )
        ).toBe(true);
    });

    test("saleReducer and HoldListReducer handle DELETE_SALE safely even when state is initial object", () => {
        expect(saleReducer({}, { type: saleActionType.DELETE_SALE, payload: 101 })).toEqual({});
        expect(HoldListReducer({}, { type: saleActionType.DELETE_SALE, payload: 101 })).toEqual({});
    });
});
