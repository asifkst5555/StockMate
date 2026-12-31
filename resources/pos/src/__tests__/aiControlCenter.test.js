import React from "react";
import { render, screen, fireEvent, waitFor, act } from "@testing-library/react";
import "@testing-library/jest-dom";

let mockPathname = "/admin/ai/dashboard";
const mockNavigate = jest.fn();
const mockDispatch = jest.fn();

jest.mock("react-redux", () => ({
    useDispatch: () => mockDispatch,
    useSelector: (selector) =>
        selector({
            loginUser: { roles: "superadmin" },
            allConfigData: { entitlements: { ai_copilot: true, ai_voice: true } },
            permissions: [],
            settings: {},
            frontSetting: {},
            config: [],
            subscriptionPortal: {},
        }),
}));

jest.mock("react-router-dom", () => ({
    useLocation: () => ({ pathname: mockPathname }),
    useNavigate: () => mockNavigate,
}));

jest.mock("../components/MasterLayout", () => ({
    __esModule: true,
    default: ({ children }) => <div data-testid="master-layout">{children}</div>,
}));

jest.mock("../shared/tab-title/TabTitle", () => ({
    __esModule: true,
    default: () => null,
}));

jest.mock("../shared/components/loaders/TopProgressBar", () => ({
    __esModule: true,
    default: () => null,
}));

const mockApiGet = jest.fn();
const mockApiPost = jest.fn();
const mockApiPut = jest.fn();
const mockApiPatch = jest.fn();
const mockApiDelete = jest.fn();

jest.mock("../config/apiConfig", () => ({
    __esModule: true,
    default: {
        get: (...args) => mockApiGet(...args),
        post: (...args) => mockApiPost(...args),
        put: (...args) => mockApiPut(...args),
        patch: (...args) => mockApiPatch(...args),
        delete: (...args) => mockApiDelete(...args),
    },
}));

import AiControlCenter from "../components/admin/ai/AiControlCenter";

describe("Super Admin AI Control Center UI/UX", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        mockPathname = "/admin/ai/dashboard";

        mockApiGet.mockImplementation((url) => {
            if (url === "sadmin/ai/dashboard") {
                return Promise.resolve({
                    data: {
                        data: {
                            ai_copilot_enabled: true,
                            kpis: {
                                providers_total: 4,
                                providers_active: 1,
                                providers_healthy: 1,
                                models_active: 8,
                                requests_24h: 19,
                                requests_30d: 42,
                                tokens_in_30d: 313,
                                tokens_out_30d: 880,
                                estimated_cost_30d_usd: 0.0125,
                                error_rate_30d_pct: 0,
                                fallback_rate_30d_pct: 12.5,
                                p95_latency_ms: 140,
                                recent_errors_24h: 0,
                            },
                            daily_trend: [],
                        },
                    },
                });
            }
            if (url === "sadmin/ai/providers") {
                return Promise.resolve({
                    data: {
                        data: [
                            {
                                id: 1,
                                slug: "openai",
                                name: "OpenAI",
                                driver: "openai",
                                base_url: "https://api.openai.com/v1",
                                api_key_configured: true,
                                api_key_masked: "sk-••••1234",
                                timeout_seconds: 30,
                                max_retries: 1,
                                is_active: true,
                                is_default: true,
                                health_status: "healthy",
                                models: [{ id: 1, model_key: "gpt-4o-mini" }],
                            },
                        ],
                    },
                });
            }
            if (url === "sadmin/ai/models") {
                return Promise.resolve({
                    data: {
                        data: [
                            {
                                id: 1,
                                ai_provider_id: 1,
                                model_key: "gpt-4o-mini",
                                display_name: "GPT-4o Mini",
                                capabilities: ["chat", "streaming", "tools"],
                                context_window: 128000,
                                max_output_tokens: 4096,
                                input_cost_per_1m: 0.15,
                                output_cost_per_1m: 0.6,
                                is_active: true,
                                is_default: true,
                                provider: { id: 1, name: "OpenAI" },
                            },
                        ],
                    },
                });
            }
            if (url === "sadmin/ai/routing") {
                return Promise.resolve({
                    data: {
                        data: {
                            routes: [
                                {
                                    id: 1,
                                    feature_key: "copilot_chat",
                                    primary_model_id: 1,
                                    fallback_model_ids: [],
                                    temperature: 0.3,
                                    max_tokens: 1200,
                                    streaming_enabled: true,
                                    is_active: true,
                                },
                            ],
                            settings: {
                                ai_copilot_enabled: "1",
                                ai_streaming_enabled: "1",
                                ai_voice_enabled: "1",
                                ai_voice_default_language: "en",
                                ai_security_retention_days: "90",
                                ai_security_chat_rate_limit: "20",
                            },
                        },
                    },
                });
            }
            if (url === "sadmin/ai/prompts-agents") {
                return Promise.resolve({
                    data: {
                        data: {
                            prompts: [
                                {
                                    id: 5,
                                    key: "copilot_system_base",
                                    agent_key: null,
                                    version: 1,
                                    system_prompt: "Base deterministic StockMate system prompt.",
                                    is_active: true,
                                },
                            ],
                            agents: [
                                {
                                    id: 1,
                                    agent_key: "general_assistant",
                                    name: "General Business Assistant",
                                    description: "Store copilot assistant",
                                    allowed_tools: ["get_sales_summary"],
                                    is_active: true,
                                },
                            ],
                            available_tools: [
                                {
                                    name: "get_sales_summary",
                                    description: "Deterministic sales totals",
                                    required_permissions: ["view_sales_reports"],
                                    is_mutating: false,
                                },
                                {
                                    name: "propose_product_draft",
                                    description: "Confirmation-gated product draft",
                                    required_permissions: ["create_products"],
                                    is_mutating: true,
                                },
                            ],
                            default_agents: {
                                general_assistant: {
                                    agent_key: "general_assistant",
                                    system_prompt: "Default general assistant prompt.",
                                    allowed_tools: ["get_sales_summary"],
                                },
                            },
                        },
                    },
                });
            }
            if (url === "sadmin/ai/budgets") {
                return Promise.resolve({ data: { data: [] } });
            }
            if (url === "sadmin/ai/usage") {
                return Promise.resolve({
                    data: {
                        data: {
                            data: [
                                {
                                    id: 19,
                                    feature_key: "copilot_chat",
                                    provider: "openai",
                                    model: "gpt-4o-mini",
                                    tokens_in: 21,
                                    tokens_out: 62,
                                    duration_ms: 140,
                                    estimated_cost_usd: 0.0001,
                                    status: "success",
                                },
                            ],
                        },
                    },
                });
            }
            if (url === "sadmin/ai/logs") {
                return Promise.resolve({
                    data: {
                        data: {
                            error_logs: {
                                data: [
                                    {
                                        id: 7,
                                        provider: "openai",
                                        error_code: "timeout",
                                        message: "Upstream error with Bearer secret_token_abc123",
                                        created_at: "2026-12-30T19:00:00Z",
                                    },
                                ],
                            },
                            audit_logs: [],
                        },
                    },
                });
            }
            if (url === "sadmin/ai/permissions") {
                return Promise.resolve({
                    data: {
                        data: {
                            roles: [
                                {
                                    id: 1,
                                    name: "system_preset_manager",
                                    display_name: "Manager",
                                    store_name: "Global",
                                    is_system: true,
                                    is_system_preset: true,
                                    is_editable: false,
                                    users_count: 2,
                                    permission_count: 3,
                                    permissions: ["view_products", "view_sale"],
                                    granted_capabilities: ["reports_sales", "reports_inventory"],
                                },
                                {
                                    id: 2,
                                    name: "custom_sales_lead",
                                    display_name: "Sales Lead",
                                    store_name: "Alpha Mart",
                                    is_system: false,
                                    is_system_preset: false,
                                    is_editable: true,
                                    users_count: 1,
                                    permission_count: 1,
                                    permissions: ["view_sale"],
                                    granted_capabilities: ["reports_sales"],
                                },
                            ],
                            capabilities: {
                                reports_sales: {
                                    section: "B. Reports",
                                    label: "Sales Reports",
                                    description: "View sales revenue and trends.",
                                    risk_level: "READ_ONLY",
                                    plan_feature: "ai_copilot",
                                    required_permissions: ["view_sale", "view_sales_reports"],
                                },
                            },
                            tools: [
                                {
                                    name: "get_sales_summary",
                                    description: "Sales summary",
                                    risk_level: "READ_ONLY",
                                    capability: "reports_sales",
                                },
                            ],
                            permissions: [
                                {
                                    id: 10,
                                    name: "view_sale",
                                    display_name: "View Sale",
                                    category: "Sales",
                                    description: "View store sales records.",
                                    capability_keys: ["reports_sales"],
                                    exists_in_db: true,
                                },
                                {
                                    id: 11,
                                    name: "view_sales_reports",
                                    display_name: "View Sales Reports",
                                    category: "Reports",
                                    description: "View AI sales report summaries.",
                                    capability_keys: ["reports_sales"],
                                    exists_in_db: true,
                                },
                            ],
                            report_keys: ["sales", "profit_loss"],
                            users: [
                                {
                                    id: 99,
                                    name: "Store Staff",
                                    email: "staff@alpha.test",
                                    role_name: "custom_sales_lead",
                                    store_name: "Alpha Mart",
                                    is_super_admin: false,
                                    plan_entitlements: {
                                        ai_copilot: true,
                                        ai_actions: true,
                                        ai_voice: true,
                                        ai_custom_instructions: false,
                                    },
                                    policy: {
                                        copilot_enabled: null,
                                        voice_enabled: null,
                                        custom_instructions_enabled: null,
                                        allowed_capabilities: null,
                                        allowed_tools: null,
                                        report_access: null,
                                    },
                                    effective: {
                                        copilot_enabled: true,
                                        voice_enabled: true,
                                        allowed_capabilities: ["reports_sales"],
                                        allowed_tools: ["get_sales_summary"],
                                        report_access: ["sales"],
                                    },
                                },
                            ],
                            audit_logs: [
                                {
                                    id: 501,
                                    event_type: "role_updated",
                                    actor: "superadmin@stockmate.com",
                                    target_role_id: 2,
                                    payload: { permission_count: 2 },
                                    created_at: "2026-12-30T10:00:00Z",
                                },
                            ],
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: [] } });
        });
    });

    test("renders unified Control Center header, KPI cards, and dashboard operational sections", async () => {
        render(<AiControlCenter />);

        expect(await screen.findByRole("heading", { name: "StockMate AI Control Center" })).toBeInTheDocument();
        expect(screen.getByText("Provider Health Overview")).toBeInTheDocument();
        expect(screen.getByText("Recent Request Activity")).toBeInTheDocument();
        expect(screen.getByText("OpenAI")).toBeInTheDocument();
        expect(screen.getByText(/sk-••••1234/)).toBeInTheDocument();
    });

    test("switches tabs cleanly and opens secure Rotate Key modal without window.prompt", async () => {
        render(<AiControlCenter />);
        await screen.findByRole("heading", { name: "StockMate AI Control Center" });

        fireEvent.click(screen.getByRole("tab", { name: "Providers & Keys" }));
        expect(screen.getByText("Providers & Encrypted API Keys")).toBeInTheDocument();

        fireEvent.click(screen.getByRole("button", { name: /key/i }));
        expect(screen.getByText(/Rotate API Key — OpenAI/i)).toBeInTheDocument();
    });

    test("renders custom AiSelect dropdown in Routing & Settings and masks secret-like text in Logs", async () => {
        render(<AiControlCenter />);
        await screen.findByRole("heading", { name: "StockMate AI Control Center" });

        fireEvent.click(screen.getByRole("tab", { name: "Routing & Settings" }));
        const routeDropdown = screen.getByRole("button", { name: "Primary model for copilot_chat" });
        expect(routeDropdown).toBeInTheDocument();

        await act(async () => {
            fireEvent.click(routeDropdown);
        });
        expect(screen.getByRole("listbox", { name: "Primary model for copilot_chat" })).toBeInTheDocument();

        fireEvent.click(screen.getByRole("tab", { name: "Error & Audit Logs" }));
        expect(screen.getByText(/\[REDACTED\]/)).toBeInTheDocument();
        expect(screen.queryByText(/secret_token_abc123/)).not.toBeInTheDocument();
    });

    test("allows configuring agent allowed_tools and cloning prompt versions safely", async () => {
        mockApiPut.mockResolvedValue({ data: { data: {} } });

        render(<AiControlCenter />);
        await screen.findByRole("heading", { name: "StockMate AI Control Center" });

        fireEvent.click(screen.getByRole("tab", { name: "Prompts & Agents" }));
        expect(screen.getByText("Domain Agents (1)")).toBeInTheDocument();

        // Clone saved prompt into editor
        fireEvent.click(screen.getByRole("button", { name: "Clone" }));
        expect(screen.getByLabelText(/System Prompt Content/i)).toHaveValue(
            "Base deterministic StockMate system prompt."
        );

        // Open Edit Agent modal and toggle second allowed tool
        fireEvent.click(screen.getByRole("button", { name: /Edit/i }));
        expect(screen.getByText("Configure Agent — general_assistant")).toBeInTheDocument();

        const draftCheckbox = screen.getByLabelText("Allow tool propose_product_draft");
        expect(draftCheckbox).not.toBeChecked();
        fireEvent.click(draftCheckbox);
        expect(draftCheckbox).toBeChecked();

        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Save Agent" }));
        });

        expect(mockApiPut).toHaveBeenCalledWith("sadmin/ai/agents/1", {
            name: "General Business Assistant",
            description: "Store copilot assistant",
            allowed_tools: ["get_sales_summary", "propose_product_draft"],
            is_active: true,
        });
    });

    test("renders Permissions & Access tab with role matrix, custom role editor, user access, and audit logs", async () => {
        mockApiPut.mockResolvedValue({ data: { data: {}, message: "Updated cleanly." } });

        render(<AiControlCenter />);
        await screen.findByRole("heading", { name: "StockMate AI Control Center" });

        fireEvent.click(screen.getByRole("tab", { name: "Permissions & Access" }));
        expect(screen.getByText("Role-Wise AI Permission Overview")).toBeInTheDocument();
        expect(screen.getByText("Manager")).toBeInTheDocument();
        expect(screen.getByText("Sales Lead")).toBeInTheDocument();
        expect(screen.getByText("role_updated")).toBeInTheDocument();

        // Edit custom role permissions
        fireEvent.click(screen.getByRole("button", { name: /Edit Permissions/i }));
        expect(screen.getByText("Edit Permissions: Sales Lead")).toBeInTheDocument();
        const extraPerm = screen.getByLabelText(/view_sales_reports/i);
        fireEvent.click(extraPerm);
        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Save Role Permissions" }));
        });
        expect(mockApiPut).toHaveBeenCalledWith("sadmin/ai/permissions/roles/2", {
            permissions: ["view_sale", "view_sales_reports"],
        });

        // Save user-wise AI access control
        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Save User AI Access" }));
        });
        expect(mockApiPut).toHaveBeenCalledWith(
            "sadmin/ai/permissions/users/99",
            expect.objectContaining({
                copilot_enabled: null,
                voice_enabled: null,
            })
        );
    });
});
