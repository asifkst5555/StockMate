import React from "react";
import { render, screen, fireEvent, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore } from "redux";
import { MemoryRouter } from "react-router-dom";
import { IntlProvider } from "react-intl";

import WarehouseForm from "../components/warehouse/WarehouseForm";
import apiConfig from "../config/apiConfig";
import enMessages from "../locales/en.json";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    put: jest.fn(),
}));

jest.mock("../store/action/warehouseAction", () => ({
    editWarehouse: jest.fn(() => ({ type: "NOOP_EDIT_WAREHOUSE" })),
}));

jest.mock("../store/action/storeAction", () => ({
    fetchStore: jest.fn(() => ({ type: "NOOP_FETCH_STORE" })),
}));

jest.mock("../shared/select/ThemedSelect", () => ({ inputId, options, value, onChange, placeholder }) => (
    <select
        id={inputId}
        aria-label={inputId}
        value={value ?? ""}
        onChange={(e) => onChange(e.target.value)}
    >
        <option value="">{placeholder || "Select"}</option>
        {(options || []).map((opt) => (
            <option key={opt.value} value={opt.value}>
                {opt.label}
            </option>
        ))}
    </select>
));

const defaultWarehouseFields = {
    name: { field_key: "name", label: "Warehouse Name", is_protected: true, is_visible: true, is_required: true, help_text: "Unique warehouse name." },
    code: { field_key: "code", label: "Warehouse Code", is_protected: false, is_visible: true, is_required: false, help_text: "" },
    warehouse_type: { field_key: "warehouse_type", label: "Warehouse Type", is_protected: false, is_visible: true, is_required: false, help_text: "" },
    phone: { field_key: "phone", label: "Phone Number", is_protected: false, is_visible: true, is_required: false, help_text: "" },
    email: { field_key: "email", label: "Email Address", is_protected: false, is_visible: true, is_required: false, help_text: "" },
    address: { field_key: "address", label: "Address", is_protected: false, is_visible: true, is_required: false, help_text: "" },
    city: { field_key: "city", label: "City", is_protected: false, is_visible: true, is_required: false, help_text: "" },
    zip_code: { field_key: "zip_code", label: "Zip Code", is_protected: false, is_visible: true, is_required: false, help_text: "" },
    country: { field_key: "country", label: "Country", is_protected: false, is_visible: true, is_required: false, help_text: "" },
};

const createMockStore = () =>
    createStore(() => ({
        stores: [
            { id: 1062, attributes: { name: "Main Store", display_name: "Main Store", active: true } },
            { id: 1063, attributes: { name: "Branch Store", display_name: "Branch Store", active: false } },
        ],
        isSaving: false,
    }));

const renderForm = (props = {}) => {
    const store = createMockStore();
    return render(
        <Provider store={store}>
            <IntlProvider locale="en" messages={enMessages}>
                <MemoryRouter>
                    <WarehouseForm {...props} />
                </MemoryRouter>
            </IntlProvider>
        </Provider>
    );
};

import { editWarehouse } from "../store/action/warehouseAction";
import { fetchStore } from "../store/action/storeAction";

describe("Warehouse Dynamic Form Suite", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        editWarehouse.mockImplementation(() => ({ type: "NOOP_EDIT_WAREHOUSE" }));
        fetchStore.mockImplementation(() => ({ type: "NOOP_FETCH_STORE" }));
    });

    test("1. Warehouse Form loads store config and creates warehouse with only required name & store", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: { success: true, data: { fields: defaultWarehouseFields } },
        });
        const addWarehouseData = jest.fn();

        renderForm({ addWarehouseData });

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith(
                "form-field-settings/config?form_key=warehouse&store_id=1062"
            );
        });

        // Only Warehouse Name and Parent Store show required asterisks; optional contact/address fields do not
        expect(screen.getByLabelText(/Warehouse Name/i).closest("div").querySelector(".required")).not.toBeNull();
        expect(screen.getByLabelText(/Phone Number/i).closest("div").querySelector(".required")).toBeNull();
        expect(screen.getByLabelText(/City/i).closest("div").querySelector(".required")).toBeNull();
        expect(screen.getByLabelText(/Country/i).closest("div").querySelector(".required")).toBeNull();

        fireEvent.change(screen.getByLabelText(/Warehouse Name/i), { target: { value: "Downtown Depot" } });
        fireEvent.change(screen.getByLabelText(/Warehouse Code/i), { target: { value: "dt-01" } });

        fireEvent.click(screen.getByRole("button", { name: /save/i }));

        await waitFor(() => {
            expect(addWarehouseData).toHaveBeenCalledWith(
                expect.objectContaining({
                    name: "Downtown Depot",
                    code: "DT-01",
                    store_id: 1062,
                    status: true,
                    pos_enabled: true,
                })
            );
        });
    });

    test("2. Custom labels, help text, required toggles, and hidden fields are honored", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    fields: {
                        ...defaultWarehouseFields,
                        code: {
                            field_key: "code",
                            label: "Warehouse Code",
                            custom_label: "Branch Shortcode",
                            help_text: "Mandatory internal branch ID",
                            is_protected: false,
                            is_visible: true,
                            is_required: true,
                        },
                        phone: { field_key: "phone", label: "Phone Number", is_protected: false, is_visible: false, is_required: false },
                        email: { field_key: "email", label: "Email Address", is_protected: false, is_visible: false, is_required: false },
                        address: { field_key: "address", label: "Address", is_protected: false, is_visible: false, is_required: false },
                        city: { field_key: "city", label: "City", is_protected: false, is_visible: false, is_required: false },
                        zip_code: { field_key: "zip_code", label: "Zip Code", is_protected: false, is_visible: false, is_required: false },
                        country: { field_key: "country", label: "Country", is_protected: false, is_visible: false, is_required: false },
                    },
                },
            },
        });
        const addWarehouseData = jest.fn();

        renderForm({ addWarehouseData });

        expect(await screen.findByText(/Branch Shortcode/i)).toBeInTheDocument();
        expect(screen.getByText("Mandatory internal branch ID")).toBeInTheDocument();
        expect(screen.queryByLabelText(/Phone Number/i)).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/City/i)).not.toBeInTheDocument();

        // Fill only name, leave custom-required Branch Shortcode empty -> validation blocks submit
        fireEvent.change(screen.getByLabelText(/Warehouse Name/i), { target: { value: "Airport Hub" } });
        fireEvent.click(screen.getByRole("button", { name: /save/i }));

        expect(await screen.findByText(/Warehouse code is required/i)).toBeInTheDocument();
        expect(addWarehouseData).not.toHaveBeenCalled();

        // Fill Branch Shortcode and submit -> hidden fields omitted from payload
        fireEvent.change(screen.getByLabelText(/Branch Shortcode/i), { target: { value: "air-9" } });
        fireEvent.click(screen.getByRole("button", { name: /save/i }));

        await waitFor(() => {
            expect(addWarehouseData).toHaveBeenCalledTimes(1);
            const payload = addWarehouseData.mock.calls[0][0];
            expect(payload.name).toBe("Airport Hub");
            expect(payload.code).toBe("AIR-9");
            expect(payload).not.toHaveProperty("phone");
            expect(payload).not.toHaveProperty("city");
            expect(payload).not.toHaveProperty("country");
        });
    });

    test("3. Edit existing warehouse preserves untouched hidden fields and submits updated fields", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    fields: {
                        ...defaultWarehouseFields,
                        phone: { field_key: "phone", label: "Phone Number", is_protected: false, is_visible: false, is_required: false },
                        city: { field_key: "city", label: "City", is_protected: false, is_visible: false, is_required: false },
                    },
                },
            },
        });
        const { editWarehouse } = require("../store/action/warehouseAction");

        const singleWarehouse = [
            {
                id: 731,
                store_id: 1062,
                name: "Existing Hub",
                code: "EX-1",
                warehouse_type: "retail",
                phone: "01711111111",
                email: "hub@store.test",
                address: "10 Main St",
                city: "Dhaka",
                zip_code: "1205",
                country: "Bangladesh",
                status: true,
                pos_enabled: true,
            },
        ];

        renderForm({ singleWarehouse, id: "731" });

        await waitFor(() => expect(apiConfig.get).toHaveBeenCalled());

        fireEvent.change(screen.getByLabelText(/Warehouse Name/i), { target: { value: "Updated Hub" } });
        fireEvent.click(screen.getByRole("button", { name: /save/i }));

        await waitFor(() => {
            expect(editWarehouse).toHaveBeenCalledWith(
                "731",
                expect.not.objectContaining({ phone: expect.anything(), city: expect.anything() }),
                expect.any(Function)
            );
            expect(editWarehouse.mock.calls[0][1].name).toBe("Updated Hub");
        });
    });
});
