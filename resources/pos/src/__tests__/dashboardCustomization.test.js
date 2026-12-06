import React from "react";
import { render, screen, fireEvent, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore } from "redux";
import { MemoryRouter } from "react-router-dom";

import DashboardCustomization from "../components/dashboardCustomization/DashboardCustomization";
import apiConfig from "../config/apiConfig";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    delete: jest.fn(),
}));

jest.mock("../components/MasterLayout", () => ({ children }) => <div data-testid="master-layout">{children}</div>);

const mockCustomizationData = {
    store: {
        id: 1062,
        name: "Launge By Hishna ( Restaurant )",
        tenant_id: "7b5237f6-b0b5-4f2b-a554-59a772aeefca",
    },
    banner: {
        id: 1,
        store_id: 1062,
        banner_title: "Hishna Fine Dining",
        banner_description: "Exquisite culinary experiences",
        banner_eyebrow: "Launge By Hishna",
        banner_image_url: "/uploads/hishna/banner.webp",
        show_browse_catalog_btn: true,
        browse_catalog_btn_text: "Browse Menu",
        browse_catalog_btn_url: "/user/products",
        show_open_pos_btn: true,
        open_pos_btn_text: "Order POS",
        open_pos_btn_url: "/user/pos",
    },
    categories: [
        {
            id: 10,
            store_id: 1062,
            product_category_id: 101,
            category_name: "Appetizers",
            display_title: "Starters & Soups",
            description: "Fresh hot starters",
            icon: "leaf",
            image_url: "/uploads/hishna/starters.webp",
            sort_order: 1,
            is_active: true,
        },
        {
            id: 11,
            store_id: 1062,
            product_category_id: 102,
            category_name: "Main Course",
            display_title: "Chef Specials",
            description: "Signature dishes",
            icon: "fire",
            image_url: "/uploads/hishna/mains.webp",
            sort_order: 2,
            is_active: true,
        },
    ],
    available_product_categories: [
        { id: 101, name: "Appetizers" },
        { id: 102, name: "Main Course" },
        { id: 103, name: "Desserts" },
        { id: 104, name: "Beverages" },
    ],
    max_allowed: 8,
    current_count: 2,
};

const renderWithProviders = (storeState = {}) => {
    const defaultState = {
        stores: [
            { id: 1062, attributes: { name: "Launge By Hishna ( Restaurant )", active: true } },
            { id: 1, attributes: { name: "NorthStar Market – Manhattan", active: false } },
        ],
        loginUser: { id: 1159, email: "admin@hishna.com", roles: "admin" },
        ...storeState,
    };

    const mockReduxStore = createStore((state = defaultState, action) => {
        if (action.type === "ADD_TOAST") {
            return { ...state, toast: action.payload };
        }
        return state;
    });

    return render(
        <Provider store={mockReduxStore}>
            <MemoryRouter>
                <DashboardCustomization />
            </MemoryRouter>
        </Provider>
    );
};

describe("DashboardCustomization Component Suite", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        apiConfig.get.mockResolvedValue({
            data: {
                success: true,
                data: mockCustomizationData,
            },
        });
    });

    test("DASH-01: Fetches customization data for Store 1062 on mount", async () => {
        renderWithProviders();

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith("dashboard-customization?store_id=1062");
        });

        // Verifies store heading and category list
        await waitFor(() => {
            expect(screen.getByText("Dashboard Customization")).toBeInTheDocument();
            expect(screen.getByText("Starters & Soups")).toBeInTheDocument();
            expect(screen.getByText("Chef Specials")).toBeInTheDocument();
        });
    });

    test("DASH-02: Displays 8-category capacity counter correctly", async () => {
        renderWithProviders();

        await waitFor(() => {
            // Checks for category capacity indicator (2/8 or 2 of 8)
            const textMatch = screen.getAllByText((content, element) => {
                return content.includes("2 / 8") || (content.includes("2") && content.includes("8"));
            });
            expect(textMatch.length).toBeGreaterThan(0);
        });
    });

    test("DASH-03: Switches between Categories and Hero Banner tabs", async () => {
        renderWithProviders();

        await waitFor(() => {
            expect(screen.getByText("Dashboard Customization")).toBeInTheDocument();
        });

        // Find Hero Banner tab button
        const bannerTabBtn = screen.getByRole("button", { name: /Store Hero Banner/i });
        fireEvent.click(bannerTabBtn);

        // Expect banner fields to appear
        await waitFor(() => {
            expect(screen.getByDisplayValue("Hishna Fine Dining")).toBeInTheDocument();
            expect(screen.getByDisplayValue("Exquisite culinary experiences")).toBeInTheDocument();
        });

        // Switch back to Categories tab
        const categoriesTabBtn = screen.getByRole("button", { name: /Dashboard Categories/i });
        fireEvent.click(categoriesTabBtn);

        await waitFor(() => {
            expect(screen.getByText("Starters & Soups")).toBeInTheDocument();
        });
    });

    test("DASH-04: Opens Add Category modal with available tenant categories", async () => {
        renderWithProviders();

        await waitFor(() => {
            expect(screen.getByText("Starters & Soups")).toBeInTheDocument();
        });

        const addBtn = screen.getByRole("button", { name: /Add Dashboard Category/i });
        fireEvent.click(addBtn);

        // Modal should open
        await waitFor(() => {
            expect(screen.getByText("Add Dashboard Category")).toBeInTheDocument();
        });
    });

    test("DASH-05: Submits banner update with multipart form data", async () => {
        apiConfig.post.mockResolvedValueOnce({
            data: {
                success: true,
                message: "Store banner updated successfully",
            },
        });

        renderWithProviders();

        await waitFor(() => {
            expect(screen.getByText("Dashboard Customization")).toBeInTheDocument();
        });

        const bannerTabBtn = screen.getByRole("button", { name: /Store Hero Banner/i });
        fireEvent.click(bannerTabBtn);

        await waitFor(() => {
            expect(screen.getByDisplayValue("Hishna Fine Dining")).toBeInTheDocument();
        });

        const saveBannerBtn = screen.getByRole("button", { name: /Save Banner Configuration/i });
        fireEvent.click(saveBannerBtn);

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "dashboard-customization/banner",
                expect.any(FormData),
                expect.objectContaining({ headers: { "Content-Type": "multipart/form-data" } })
            );
        });
    });

    test("DASH-06: Gracefully handles 404 route missing error without throwing uncaught exceptions", async () => {
        apiConfig.get.mockRejectedValueOnce({
            response: {
                status: 404,
                data: { message: "The route api/dashboard-customization could not be found." },
            },
        });

        renderWithProviders();

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith("dashboard-customization?store_id=1062");
        });

        // The component handles error via toast and stops loading
        await waitFor(() => {
            expect(screen.queryByText("Loading customization data...")).not.toBeInTheDocument();
        });
    });
});
