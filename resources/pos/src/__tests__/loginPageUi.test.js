import React from "react";
import { render, screen, fireEvent } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore, applyMiddleware } from "redux";
import thunk from "redux-thunk";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";
import fs from "fs";
import path from "path";
import Login from "../components/auth/Login";
import {
    demoStoreAdminQuickLoginAction,
    loginAction,
    quickLoginAction,
} from "../store/action/authAction";
import { fetchFrontCms } from "../store/action/frontCmsAction";
import { fetchLanguages } from "../store/action/languageAction";

jest.mock("../store/action/authAction", () => ({
    loginAction: jest.fn(() => () => Promise.resolve()),
    demoStoreAdminQuickLoginAction: jest.fn(() => () => Promise.resolve()),
    quickLoginAction: jest.fn(() => () => Promise.resolve()),
}));

jest.mock("../store/action/frontCmsAction", () => ({
    fetchFrontCms: jest.fn(() => () => Promise.resolve()),
}));

jest.mock("../store/action/languageAction", () => ({
    fetchLanguages: jest.fn(() => () => Promise.resolve()),
}));

const messages = {
    "login-form.login-btn.label": "Login",
    "globally.input.email.placeholder.label": "Enter Email",
    "user.input.password.placeholder.label": "Enter Password",
    "login-form.forgot-password.label": "Forgot Password ?",
    "not.registered.label": "Not registered yet?",
    "register.here.label": "Register Here",
    "globally.loading.label": "Loading...",
    "globally.input.email.validate.label": "Please enter email",
    "globally.input.email.valid.validate.label": "Please enter valid email",
    "user.input.password.validate.label": "Please enter password",
};

const renderLogin = () => {
    const store = createStore(
        () => ({
            loginUser: {},
            frontCms: { value: { app_logo: "/images/logo/logo-black.webp" } },
            allConfigData: {},
            config: [],
            languages: [
                {
                    id: "1",
                    attributes: { name: "English", iso_code: "en", status: true },
                },
            ],
        }),
        applyMiddleware(thunk)
    );

    return render(
        <Provider store={store}>
            <IntlProvider locale="en" messages={messages} onError={() => {}}>
                <MemoryRouter initialEntries={["/login"]}>
                    <Login />
                </MemoryRouter>
            </IntlProvider>
        </Provider>
    );
};

describe("StockMate Login Page UI/UX Refinement & Functional Safety", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        loginAction.mockImplementation(() => () => Promise.resolve());
        demoStoreAdminQuickLoginAction.mockImplementation(() => () => Promise.resolve());
        quickLoginAction.mockImplementation(() => () => Promise.resolve());
        fetchFrontCms.mockImplementation(() => () => Promise.resolve());
        fetchLanguages.mockImplementation(() => () => Promise.resolve());
        localStorage.setItem("updated_language", "en");
    });

    afterEach(() => {
        localStorage.clear();
    });

    test("login preview KPI cards are CSS-isolated from global dashboard .sm-kpi-grid / .sm-kpi-card rules", () => {
        const loginCss = fs.readFileSync(
            path.resolve(__dirname, "../components/auth/Login.css"),
            "utf8"
        );
        const loginJs = fs.readFileSync(
            path.resolve(__dirname, "../components/auth/Login.js"),
            "utf8"
        );

        expect(loginJs).toContain("sm-login-kpi-grid");
        expect(loginJs).toContain("sm-login-kpi-card");
        expect(loginJs).not.toMatch(/className="sm-kpi-grid"/);
        expect(loginJs).not.toMatch(/className="sm-kpi-card"/);

        expect(loginCss).toMatch(/\.sm-login-kpi-grid\s*\{[^}]*repeat\(3,\s*minmax\(0,\s*1fr\)\)/s);
        expect(loginCss).toMatch(/\.sm-login-kpi-card\s*\{[^}]*flex-direction:\s*column;[^}]*min-width:\s*0;/s);
        expect(loginCss).toMatch(/\.sm-login-kpi-value\s*\{[^}]*font-variant-numeric:\s*tabular-nums;/s);
    });

    test("renders left hero KPI cards, feature cards, language selector, and login form links", () => {
        renderLogin();

        expect(screen.getByText("Daily Sales")).toBeInTheDocument();
        expect(screen.getByText("$14,820")).toBeInTheDocument();
        expect(screen.getByText("Total Products")).toBeInTheDocument();
        expect(screen.getByText("1,248")).toBeInTheDocument();
        expect(screen.getByText("Active Stores")).toBeInTheDocument();
        expect(screen.getByText("4")).toBeInTheDocument();

        expect(screen.getByText("Smart Inventory Management")).toBeInTheDocument();
        expect(screen.getByText("Powerful Point of Sale")).toBeInTheDocument();
        expect(screen.getByText("Multi-Store Business Control")).toBeInTheDocument();

        expect(screen.getByRole("link", { name: /Forgot Password/i })).toHaveAttribute(
            "href",
            "/forgot-password"
        );
        expect(screen.getByRole("link", { name: /Register Here/i })).toHaveAttribute(
            "href",
            "/register"
        );
        expect(screen.getByRole("button", { name: /English/i })).toBeInTheDocument();
    });

    test("preserves password visibility toggle, inline validation, and form controls", () => {
        renderLogin();

        const emailInput = screen.getByLabelText("Email Address");
        const passwordInput = screen.getByLabelText("Password");
        const toggleBtn = screen.getByRole("button", { name: "Show password" });
        const submitBtn = screen.getByRole("button", { name: "Sign In" });

        expect(emailInput).toHaveAttribute("type", "email");
        expect(emailInput).toBeRequired();
        expect(passwordInput).toHaveAttribute("type", "password");
        expect(passwordInput).toBeRequired();

        fireEvent.click(toggleBtn);
        expect(passwordInput).toHaveAttribute("type", "text");
        expect(screen.getByRole("button", { name: "Hide password" })).toBeInTheDocument();

        fireEvent.click(submitBtn);
        expect(screen.getByText("Please enter email")).toBeInTheDocument();
        expect(loginAction).not.toHaveBeenCalled();
    });
});
