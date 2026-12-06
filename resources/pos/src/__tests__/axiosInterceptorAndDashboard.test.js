import React from "react";
import { render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore } from "redux";
import { MemoryRouter } from "react-router-dom";

import axiosInterceptor from "../config/axiosInterceptor";
import DynamicDashboardCategories from "../components/dashboard/DynamicDashboardCategories";
import apiConfig from "../config/apiConfig";
import { Tokens } from "../constants";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    put: jest.fn(),
    delete: jest.fn(),
}));

describe("Axios Interceptor & Dashboard Auto-Reload Prevention Suite", () => {
    let capturedErrorHandler;
    let originalLocation;

    beforeEach(() => {
        jest.clearAllMocks();
        localStorage.clear();

        // Capture interceptor error handler
        const fakeAxios = {
            interceptors: {
                request: { use: jest.fn() },
                response: {
                    use: jest.fn((success, error) => {
                        capturedErrorHandler = error;
                    }),
                },
            },
        };
        axiosInterceptor.setupInterceptors(fakeAxios);

        // Mock window.location
        delete window.location;
        window.location = {
            href: "http://localhost/app/user/dashboard",
            includes: jest.fn((str) => "http://localhost/app/user/dashboard".includes(str)),
        };
    });

    afterEach(() => {
        localStorage.clear();
    });

    test("1. API 404 does NOT reload dashboard or redirect window.location.href", async () => {
        expect(capturedErrorHandler).toBeDefined();

        const error404 = {
            response: {
                status: 404,
                data: { message: "The route api/dashboard-store-config could not be found." },
            },
        };

        const initialHref = window.location.href;
        await expect(capturedErrorHandler(error404)).rejects.toEqual(error404);

        // Verification: location href was NOT modified
        expect(window.location.href).toBe(initialHref);
    });

    test("2. API 403 does NOT reload dashboard or redirect window.location.href", async () => {
        expect(capturedErrorHandler).toBeDefined();

        const error403 = {
            response: {
                status: 403,
                data: { message: "This action is unauthorized." },
            },
        };

        const initialHref = window.location.href;
        await expect(capturedErrorHandler(error403)).rejects.toEqual(error403);

        // Verification: location href was NOT modified
        expect(window.location.href).toBe(initialHref);
    });

    test("3. 401 authentication error clears tokens and redirects to /app/login", async () => {
        expect(capturedErrorHandler).toBeDefined();

        localStorage.setItem(Tokens.ADMIN, "token-admin");
        localStorage.setItem(Tokens.USER, "token-user");
        localStorage.setItem(Tokens.GET_PERMISSIONS, '["manage_dashboard"]');

        const error401 = {
            response: {
                status: 401,
                data: { message: "Unauthenticated." },
            },
        };

        await expect(capturedErrorHandler(error401)).rejects.toEqual(error401);

        // Verification: tokens are cleared and redirected to login
        expect(localStorage.getItem(Tokens.ADMIN)).toBeNull();
        expect(localStorage.getItem(Tokens.USER)).toBeNull();
        expect(localStorage.getItem(Tokens.GET_PERMISSIONS)).toBeNull();
        expect(window.location.href).toContain("/login");
    });

    test("4. Network errors (missing response object) are rejected safely without reload loops or TypeError", async () => {
        expect(capturedErrorHandler).toBeDefined();

        const networkError = new Error("Network Error");
        // networkError has no response property

        const initialHref = window.location.href;
        await expect(capturedErrorHandler(networkError)).rejects.toEqual(networkError);

        // Verification: location href was NOT modified and no TypeError was thrown
        expect(window.location.href).toBe(initialHref);
    });

    test("5. Missing dashboard configuration shows graceful fallback banner without crashing", async () => {
        apiConfig.get.mockRejectedValueOnce({
            response: {
                status: 404,
                data: { message: "Route not found" },
            },
        });

        const store = createStore((state = {
            stores: [{ id: 1, attributes: { name: "Central Supermarket", active: true } }],
            loginUser: { roles: "admin" },
            allConfigData: { permissions: ["manage_dashboard"] },
        }) => state);

        render(
            <Provider store={store}>
                <MemoryRouter>
                    <DynamicDashboardCategories />
                </MemoryRouter>
            </Provider>
        );

        // Wait for fetch to complete and verify fallback banner is displayed
        await waitFor(() => {
            expect(screen.getByText("Browse Catalog")).toBeInTheDocument();
            expect(screen.getByText("Open POS")).toBeInTheDocument();
        });

        expect(screen.getByText("No Dashboard Categories Configured")).toBeInTheDocument();
    });

    test("6. Existing categories and custom banner render correctly when API returns configuration", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                data: {
                    banner: {
                        banner_title: "Fresh Deals This Week",
                        banner_description: "Save big on store specials",
                        banner_eyebrow: "Special Promo",
                        show_browse_catalog_btn: true,
                        browse_catalog_btn_text: "Shop Now",
                        browse_catalog_btn_url: "/user/products",
                        show_open_pos_btn: true,
                        open_pos_btn_text: "Terminal",
                        open_pos_btn_url: "/user/pos",
                    },
                    categories: [
                        {
                            id: 10,
                            product_category_id: 2,
                            display_title: "Fresh Produce",
                            description: "Organic fruits and vegetables",
                            icon: "leaf",
                            image_url: "/uploads/cat-produce.webp",
                        },
                    ],
                },
            },
        });

        const store = createStore((state = {
            stores: [{ id: 1, attributes: { name: "Central Supermarket", active: true } }],
            loginUser: { roles: "admin" },
            allConfigData: { permissions: ["manage_dashboard"] },
        }) => state);

        render(
            <Provider store={store}>
                <MemoryRouter>
                    <DynamicDashboardCategories />
                </MemoryRouter>
            </Provider>
        );

        await waitFor(() => {
            expect(screen.getByText("Fresh Deals This Week")).toBeInTheDocument();
            expect(screen.getByText("Shop Now")).toBeInTheDocument();
            expect(screen.getByText("Fresh Produce")).toBeInTheDocument();
            expect(screen.getByText("Organic fruits and vegetables")).toBeInTheDocument();
        });
    });
});
