import React from "react";
import { render, screen } from "@testing-library/react";
import { IntlProvider } from "react-intl";
import { ROLES } from "../constants";
import { SubscriptionAccountAccessView } from "../components/subscription-portal/SubscriptionAccountGuard";

const protectedContent = <div>Protected subscription data</div>;
const renderAccess = (loginUser, allConfigData = {}) =>
    render(
        <IntlProvider locale="en" messages={{ "subscription.portal.permissionDenied": "Owners only" }}>
            <SubscriptionAccountAccessView loginUser={loginUser} allConfigData={allConfigData}>
                {protectedContent}
            </SubscriptionAccountAccessView>
        </IntlProvider>
    );

describe("subscription account access guard", () => {
    test("allows an account owner to render the portal", () => {
        renderAccess({ roles: ROLES.ADMIN }, { is_sub_user: false });
        expect(screen.getByText("Protected subscription data")).not.toBeNull();
    });

    test("preserves Super Admin access", () => {
        renderAccess({ roles: ROLES.SUPER_ADMIN });
        expect(screen.getByText("Protected subscription data")).not.toBeNull();
    });

    test("denies a subuser before protected content renders", () => {
        renderAccess({ roles: "cashier" }, { is_sub_user: true });
        expect(screen.getByRole("alert").textContent).toContain("Owners only");
        expect(screen.queryByText("Protected subscription data")).toBeNull();
    });

    test("denies an admin-marked tenant subuser before protected content renders", () => {
        renderAccess({ roles: ROLES.ADMIN }, { is_sub_user: true });
        expect(screen.getByRole("alert")).not.toBeNull();
        expect(screen.queryByText("Protected subscription data")).toBeNull();
    });

    test("does not render protected data while owner status is unresolved", () => {
        renderAccess({ roles: ROLES.ADMIN });
        expect(screen.getByRole("alert")).not.toBeNull();
        expect(screen.queryByText("Protected subscription data")).toBeNull();
    });
});
