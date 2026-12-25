import React from "react";
import { render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import { IntlProvider, FormattedMessage } from "react-intl";
import enMessages from "../locales/en.json";
import bnMessages from "../locales/bn.json";
import { userMenu } from "../config/asideConfig";

describe("Sidebar Menu Label Wrapping & Title Case Localization", () => {
    test("userMenu Settings submenu includes dashboard-customization.title and form-field-settings.title", () => {
        const settingsMenu = userMenu.find((item) => item.name === "settings");
        expect(settingsMenu).toBeDefined();

        const subTitles = (settingsMenu.subMenu || []).map((s) => s.title);
        expect(subTitles).toContain("dashboard-customization.title");
        expect(subTitles).toContain("form-field-settings.title");
    });

    test("dashboard-customization.title and form-field-settings.title resolve to Title Case in English and Bangla", () => {
        expect(enMessages["dashboard-customization.title"]).toBe("Dashboard Customization");
        expect(enMessages["form-field-settings.title"]).toBe("Form Field Settings");
        expect(bnMessages["dashboard-customization.title"]).toBe("ড্যাশবোর্ড কাস্টমাইজেশন");
        expect(bnMessages["form-field-settings.title"]).toBe("ফর্ম ফিল্ড সেটিংস");

        const { rerender } = render(
            <IntlProvider locale="en" messages={enMessages}>
                <span data-testid="dc-label">
                    <FormattedMessage id="dashboard-customization.title" />
                </span>
                <span data-testid="ffs-label">
                    <FormattedMessage id="form-field-settings.title" />
                </span>
            </IntlProvider>
        );
        expect(screen.getByTestId("dc-label")).toHaveTextContent("Dashboard Customization");
        expect(screen.getByTestId("ffs-label")).toHaveTextContent("Form Field Settings");

        rerender(
            <IntlProvider locale="bn" messages={bnMessages}>
                <span data-testid="dc-label">
                    <FormattedMessage id="dashboard-customization.title" />
                </span>
                <span data-testid="ffs-label">
                    <FormattedMessage id="form-field-settings.title" />
                </span>
            </IntlProvider>
        );
        expect(screen.getByTestId("dc-label")).toHaveTextContent("ড্যাশবোর্ড কাস্টমাইজেশন");
        expect(screen.getByTestId("ffs-label")).toHaveTextContent("ফর্ম ফিল্ড সেটিংস");
    });

    test("Sidebar omits duplicate store switcher while ActiveStoreIndicator preserves topbar store switcher styling", () => {
        const fs = require("fs");
        const path = require("path");
        const indicatorCss = fs.readFileSync(
            path.resolve(__dirname, "../components/header/ActiveStoreIndicator.css"),
            "utf8"
        );
        const asideMenuJs = fs.readFileSync(
            path.resolve(__dirname, "../components/sidebar/asideMenu.js"),
            "utf8"
        );
        const customCss = fs.readFileSync(
            path.resolve(__dirname, "../assets/css/custom.css"),
            "utf8"
        );

        expect(asideMenuJs).not.toContain("sm-sidebar-store-toggle");
        expect(asideMenuJs).not.toContain("sm-sidebar-store-menu");
        expect(asideMenuJs).toContain("fetchStore");

        expect(indicatorCss).toContain(".sm-active-store-btn");
        expect(indicatorCss).toContain(".sm-active-store-menu");

        expect(customCss).not.toMatch(/\.store-dropdown\s+\.btn\s*\{/);
        expect(customCss).not.toMatch(/\.store-name\s*\{/);
    });
});
