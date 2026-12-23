import React from "react";
import fs from "fs";
import path from "path";
import { fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";
import { applyMiddleware, combineReducers, createStore } from "redux";
import thunk from "redux-thunk";

import ReactSelect from "../shared/select/reactSelect";
import ReactMultiSelect from "../shared/select/ReactMultiSelect";
import Prefixes from "../components/settings/Prefixes";
import ReceiptSettings from "../components/settings/ReceiptSettings";
import DualScreenSetting from "../components/dualScreenSetting/DualScreenSetting";
import SmsApi from "../components/sms-api/SmsApi";
import UpdateProfile from "../components/user-profile/UpdateProfile";

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));
jest.mock("../shared/components/loaders/TopProgressBar", () => () => null);
jest.mock("../shared/tab-title/TabTitle", () => () => null);
jest.mock("../shared/image-upload/ImageCropUpload", () => () => (
    <div data-testid="mock-image-crop-upload" />
));
jest.mock("../config/apiConfig", () => ({
    get: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    post: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    put: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    patch: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    delete: jest.fn(() => Promise.resolve({ data: { data: {} } })),
}));

const createBasicStore = (extra = {}) =>
    createStore(
        combineReducers({
            isOptionDisabled: (s = false) => s,
            isLoading: (s = false) => s,
            settings: (s = extra.settings || { attributes: { show_note: 0 } }) => s,
            currencies: (s = []) => s,
            warehouses: (s = []) => s,
            dualScreenSetting: (s = { attributes: {} }) => s,
            smsApiData: (
                s = {
                    attributes: [
                        { key: "url", value: "https://sms.example.com" },
                        { key: "mobile_key", value: "to" },
                        { key: "message_key", value: "message" },
                        { key: "payload", value: "{}" },
                    ],
                }
            ) => s,
            userProfile: (
                s = {
                    attributes: {
                        first_name: "Admin",
                        last_name: "User",
                        email: "admin@example.com",
                        phone: "8801712345678",
                        image: "",
                    },
                }
            ) => s,
            loginUser: (s = { roles: "admin" }) => s,
            frontSetting: (s = { value: { default_country_code: "bd" } }) => s,
            toasts: (s = []) => s,
        }),
        applyMiddleware(thunk)
    );

describe("Settings UI/UX & Dropdown Design System", () => {
    test("ReactSelect supports standardized orange theme, compact size, and clearable selection", () => {
        const store = createBasicStore();
        const handleChange = jest.fn();
        const { container } = render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{ "no-option.label": "No options" }} onError={() => {}}>
                    <ReactSelect
                        title="Warehouse"
                        placeholder="Select warehouse"
                        data={[
                            { id: 1, attributes: { name: "Main Warehouse" } },
                            { id: 2, attributes: { name: "Outlet B" } },
                        ]}
                        onChange={handleChange}
                        isClearable
                        size="sm"
                        inputId="std-warehouse-select"
                    />
                </IntlProvider>
            </Provider>
        );

        expect(container.querySelector(".sm-themed-select")).toBeInTheDocument();
        const combobox = screen.getByRole("combobox");
        fireEvent.keyDown(combobox, { key: "ArrowDown" });
        fireEvent.click(screen.getByText("Outlet B"));
        expect(handleChange).toHaveBeenCalledWith(
            expect.objectContaining({ value: 2, label: "Outlet B" }),
            expect.anything()
        );
    });

    test("ReactMultiSelect renders without fixed 35px clipping and permits multi-selection", () => {
        const handleChange = jest.fn();
        const { container } = render(
            <IntlProvider locale="en" messages={{ "no-option.label": "No options" }} onError={() => {}}>
                <ReactMultiSelect
                    title="Warehouses"
                    placeholder="Choose warehouses"
                    option={[
                        { value: 1, label: "Main" },
                        { value: 2, label: "Branch" },
                    ]}
                    onChange={handleChange}
                    menuPortal={false}
                />
            </IntlProvider>
        );

        expect(container.querySelector(".sm-multi-select")).toBeInTheDocument();
        const combobox = screen.getByRole("combobox");
        fireEvent.keyDown(combobox, { key: "ArrowDown" });
        fireEvent.click(screen.getByText("Branch"));
        expect(handleChange).toHaveBeenCalled();
    });

    test("Legacy Settings pages adopt unified sm-settings-page, header, card, and footer structure", () => {
        const store = createBasicStore();
        const wrap = (node) =>
            render(
                <Provider store={store}>
                    <IntlProvider locale="en" messages={{}} onError={() => {}}>
                        <MemoryRouter>{node}</MemoryRouter>
                    </IntlProvider>
                </Provider>
            );

        const p = wrap(<Prefixes />);
        expect(p.container.querySelector(".sm-settings-page")).toBeInTheDocument();
        expect(p.container.querySelector(".sm-settings-header")).toBeInTheDocument();
        expect(p.container.querySelector(".sm-settings-card__footer")).toBeInTheDocument();

        const r = wrap(<ReceiptSettings />);
        expect(r.container.querySelectorAll(".sm-settings-toggle-card").length).toBeGreaterThanOrEqual(10);

        const d = wrap(<DualScreenSetting />);
        expect(d.container.querySelector(".sm-settings-header")).toBeInTheDocument();
        expect(d.container.querySelector(".sm-settings-card__footer")).toBeInTheDocument();

        const s = wrap(<SmsApi />);
        expect(s.container.querySelector(".sm-settings-banner-info")).toBeInTheDocument();
        expect(s.container.querySelector(".sms-api-main")).not.toBeInTheDocument();

        const u = wrap(<UpdateProfile />);
        expect(u.container.querySelector(".sm-settings-page")).toBeInTheDocument();
    });

    test("stockmate-orange-ui.css defines unified settings and dropdown design system rules", () => {
        const css = fs.readFileSync(
            path.resolve(__dirname, "../assets/css/stockmate-orange-ui.css"),
            "utf8"
        );
        expect(css).toContain(".sm-settings-page");
        expect(css).toContain(".sm-settings-header");
        expect(css).toContain(".sm-settings-card");
        expect(css).toContain(".phone-input-container .country-list");
        expect(css).toContain(".setting-tab .nav-item .nav-link.active");
    });
});
