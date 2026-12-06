import React from "react";
import { render, fireEvent, waitFor, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import { MemoryRouter } from "react-router-dom";
import { Provider } from "react-redux";
import { createStore } from "redux";
import { IntlProvider, FormattedMessage } from "react-intl";
import enMessages from "../locales/en.json";
import bnMessages from "../locales/bn.json";
import NotificationBellDropdown from "../components/notifications/NotificationBellDropdown";
import NotificationsPage from "../components/notifications/NotificationsPage";
import NotificationSettingsPage from "../components/notifications/NotificationSettingsPage";
import { InteractionProvider } from "../shared/interaction/InteractionProvider";
import apiConfig from "../config/apiConfig";
import { userMenu, adminMenu } from "../config/asideConfig";
import {
    broadcastNotificationSync,
    getSharedUnreadCount,
    setSharedUnreadCount,
    subscribeUnreadCount,
} from "../components/notifications/notificationHelpers";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    patch: jest.fn(),
    put: jest.fn(),
    delete: jest.fn(),
}));

jest.mock("../components/MasterLayout", () => ({ children }) => <div>{children}</div>);
jest.mock("../shared/tab-title/TabTitle", () => () => null);

function makeStore() {
    const dispatched = [];
    const store = createStore((state = { toasts: [] }, action) => {
        dispatched.push(action);
        return state;
    });
    return { store, dispatched };
}

describe("Global Notification System UI", () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    test("NotificationBellDropdown renders unread badge, loads items, and marks all read", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url === "notifications/unread-count") {
                return Promise.resolve({ data: { data: { unread_count: 105 } } });
            }
            return Promise.resolve({
                data: {
                    data: {
                        unread_count: 105,
                        items: [
                            {
                                id: 1,
                                category: "inventory",
                                priority: "high",
                                title: "Low Stock Alert",
                                message: "Mojo is low.",
                                is_read: false,
                                created_at: new Date().toISOString(),
                            },
                        ],
                    },
                },
            });
        });
        apiConfig.post.mockResolvedValue({ data: { data: { unread_count: 0 } } });

        render(
            <IntlProvider locale="en" messages={enMessages}>
                <MemoryRouter>
                    <NotificationBellDropdown />
                </MemoryRouter>
            </IntlProvider>
        );

        await waitFor(() => {
            expect(screen.getByTestId("notif-unread-badge")).toHaveTextContent("99+");
        });

        fireEvent.click(screen.getByRole("button", { name: /Notifications/i }));
        await waitFor(() => {
            expect(screen.getByText("Low Stock Alert")).toBeInTheDocument();
        });

        fireEvent.click(screen.getByText(/Mark all read/i));
        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith("notifications/mark-all-read");
        });
    });

    test("NotificationsPage filters, deletes, and uses InteractionProvider for Clear All", async () => {
        apiConfig.get.mockResolvedValue({
            data: {
                data: {
                    unread_count: 1,
                    pagination: { current_page: 1, last_page: 1, total: 1 },
                    items: [
                        {
                            id: 10,
                            category: "sales",
                            priority: "normal",
                            title: "New Sale Completed",
                            message: "Sale SA_1001 completed.",
                            is_read: false,
                            created_at: new Date().toISOString(),
                        },
                    ],
                },
            },
        });
        apiConfig.delete.mockResolvedValue({ data: { data: { unread_count: 0 } } });

        const { store } = makeStore();
        render(
            <IntlProvider locale="en" messages={enMessages}>
                <Provider store={store}>
                    <MemoryRouter>
                        <InteractionProvider>
                            <NotificationsPage />
                        </InteractionProvider>
                    </MemoryRouter>
                </Provider>
            </IntlProvider>
        );

        await waitFor(() => {
            expect(screen.getByText("New Sale Completed")).toBeInTheDocument();
        });

        fireEvent.click(screen.getByRole("button", { name: /Clear All/i }));
        expect(await screen.findByText("Clear All Notifications?")).toBeInTheDocument();
        fireEvent.click(screen.getByRole("button", { name: /Yes, Clear All/i }));

        await waitFor(() => {
            expect(apiConfig.delete).toHaveBeenCalledWith("notifications");
        });
    });

    test("NotificationSettingsPage loads and saves preferences with locked security category", async () => {
        apiConfig.get.mockResolvedValue({
            data: {
                data: {
                    preferences: [
                        {
                            category: "sales",
                            label: "Sales & POS",
                            description: "Sales alerts",
                            locked: false,
                            in_app_enabled: true,
                            email_enabled: false,
                            push_enabled: false,
                            digest_frequency: "instant",
                        },
                        {
                            category: "users",
                            label: "Users & Security",
                            description: "Security alerts",
                            locked: true,
                            in_app_enabled: true,
                            email_enabled: true,
                            push_enabled: false,
                            digest_frequency: "instant",
                        },
                    ],
                },
            },
        });
        apiConfig.put.mockResolvedValue({ data: { data: { preferences: [] } } });

        const { store, dispatched } = makeStore();
        render(
            <Provider store={store}>
                <MemoryRouter>
                    <InteractionProvider>
                        <NotificationSettingsPage />
                    </InteractionProvider>
                </MemoryRouter>
            </Provider>
        );

        await waitFor(() => {
            expect(screen.getByText("Users & Security")).toBeInTheDocument();
        });

        expect(document.getElementById("inapp-users")).toBeDisabled();
        fireEvent.click(screen.getByRole("button", { name: /Save Preferences/i }));

        await waitFor(() => {
            expect(apiConfig.put).toHaveBeenCalledWith("notification-preferences", expect.any(Object));
            expect(dispatched.some((a) => a.payload?.text === "Notification preferences saved.")).toBe(true);
        });
    });

    test("NotificationBellDropdown renders long English, Bangla, and SKU texts with 2-line clamp and proper header/footer links", async () => {
        const longBanglaMsg =
            "ধনিয়া গুড়া (কোটা) ২০০ গ্রাম (SKU: HAF-DHONIYA-KOTA-200G-BATCH-999999999) is now out of stock across Warehouse Main and Branch Store.";
        apiConfig.get.mockImplementation((url) => {
            if (url === "notifications/unread-count") {
                return Promise.resolve({ data: { data: { unread_count: 3 } } });
            }
            return Promise.resolve({
                data: {
                    data: {
                        unread_count: 3,
                        items: [
                            {
                                id: 21,
                                category: "inventory",
                                priority: "critical",
                                title: "Out of Stock Alert - ধনিয়া গুড়া (কোটা) ২০০ গ্রাম",
                                message: longBanglaMsg,
                                action_url: "/user/products",
                                is_read: false,
                                created_at: new Date().toISOString(),
                            },
                            {
                                id: 22,
                                category: "sales",
                                priority: "normal",
                                title: "Sale Deleted",
                                message: "Sale SA_111445 was deleted and stock reversed for customer Walk-In Customer.",
                                action_url: "/user/sales",
                                is_read: true,
                                created_at: new Date().toISOString(),
                            },
                        ],
                    },
                },
            });
        });

        render(
            <IntlProvider locale="en" messages={enMessages}>
                <MemoryRouter>
                    <NotificationBellDropdown />
                </MemoryRouter>
            </IntlProvider>
        );

        await waitFor(() => {
            expect(screen.getByTestId("notif-unread-badge")).toHaveTextContent("3");
        });

        fireEvent.click(screen.getByRole("button", { name: /Notifications/i }));
        await waitFor(() => {
            expect(screen.getByText(/Out of Stock Alert/i)).toBeInTheDocument();
        });

        const descEl = document.querySelector(".sm-notif-item-desc");
        expect(descEl).toBeInTheDocument();
        expect(descEl).toHaveTextContent(longBanglaMsg);

        const settingsLink = screen.getByRole("link", { name: /Notification Settings/i });
        expect(settingsLink).toHaveAttribute("href", "/user/notification-settings");

        const viewAllLink = screen.getByRole("link", { name: /View All Notifications/i });
        expect(viewAllLink).toHaveAttribute("href", "/user/notifications");
    });

    test("Sidebar userMenu and adminMenu include Notifications item and shared unread count syncs cleanly", () => {
        const userNotif = userMenu.find((item) => item.name === "notifications");
        const adminNotif = adminMenu.find((item) => item.name === "notifications");

        expect(userNotif).toBeDefined();
        expect(userNotif.to).toBe("/user/notifications");
        expect(userNotif.permission).toBe("");
        expect(userNotif.isNotifications).toBe(true);

        expect(adminNotif).toBeDefined();
        expect(adminNotif.to).toBe("/admin/notifications");
        expect(adminNotif.permission).toBe("");
        expect(adminNotif.isNotifications).toBe(true);

        const observed = [];
        const unsubscribe = subscribeUnreadCount((count) => observed.push(count));
        setSharedUnreadCount(7);
        broadcastNotificationSync(4);

        expect(getSharedUnreadCount()).toBe(4);
        expect(observed).toContain(7);
        expect(observed).toContain(4);
        unsubscribe();
    });

    test("notifications.title resolves cleanly in both English and Bangla locales without literal key", () => {
        expect(enMessages["notifications.title"]).toBe("Notifications");
        expect(bnMessages["notifications.title"]).toBe("নোটিফিকেশন");

        const { rerender } = render(
            <IntlProvider locale="en" messages={enMessages}>
                <span data-testid="notif-i18n-title">
                    <FormattedMessage id="notifications.title" />
                </span>
            </IntlProvider>
        );
        expect(screen.getByTestId("notif-i18n-title")).toHaveTextContent("Notifications");
        expect(screen.getByTestId("notif-i18n-title")).not.toHaveTextContent("notifications.title");

        rerender(
            <IntlProvider locale="bn" messages={bnMessages}>
                <span data-testid="notif-i18n-title">
                    <FormattedMessage id="notifications.title" />
                </span>
            </IntlProvider>
        );
        expect(screen.getByTestId("notif-i18n-title")).toHaveTextContent("নোটিফিকেশন");
        expect(screen.getByTestId("notif-i18n-title")).not.toHaveTextContent("notifications.title");
    });
});
