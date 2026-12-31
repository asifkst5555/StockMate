import React from "react";
import { TextEncoder, TextDecoder } from "util";
import { render, screen, fireEvent, waitFor, act } from "@testing-library/react";
import "@testing-library/jest-dom";

if (typeof global.TextEncoder === "undefined") {
    global.TextEncoder = TextEncoder;
}
if (typeof global.TextDecoder === "undefined") {
    global.TextDecoder = TextDecoder;
}

let mockReduxState = {};
let mockPathname = "/user/sales";

jest.mock("react-redux", () => ({
    useSelector: (selector) => selector(mockReduxState),
}));

jest.mock("react-router-dom", () => ({
    useLocation: () => ({ pathname: mockPathname }),
}));

const mockLoadAnimation = jest.fn(() => ({
    play: jest.fn(),
    pause: jest.fn(),
    destroy: jest.fn(),
    setSpeed: jest.fn(),
}));

jest.mock("lottie-web", () => ({
    __esModule: true,
    default: {
        loadAnimation: (...args) => mockLoadAnimation(...args),
    },
}));

const mockApiGet = jest.fn();
const mockApiPost = jest.fn();
const mockApiPut = jest.fn();
const mockApiDelete = jest.fn();

jest.mock("../config/apiConfig", () => ({
    __esModule: true,
    default: {
        get: (...args) => mockApiGet(...args),
        post: (...args) => mockApiPost(...args),
        put: (...args) => mockApiPut(...args),
        delete: (...args) => mockApiDelete(...args),
    },
}));

import CopilotWidget from "../components/AI/CopilotWidget";
import LiveVoiceClient from "../components/AI/LiveVoiceClient";
import { ROLES } from "../constants";

describe("StockMate AI Copilot Widget — Surma Agro Robot Mascot", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        mockPathname = "/user/sales";
        mockReduxState = {
            allConfigData: { entitlements: { ai_copilot: true, ai_voice: false } },
            loginUser: { roles: ROLES.ADMIN },
        };
        mockApiGet.mockResolvedValue({ data: { data: [] } });
        mockApiPost.mockResolvedValue({ data: { data: { uuid: "conv-uuid-1" } } });

        global.fetch = jest.fn((url) => {
            if (String(url).includes("/images/ai/surma-robot-mascot.json")) {
                return Promise.resolve({
                    ok: true,
                    json: () => Promise.resolve({ v: "5.7.0", fr: 30, ip: 0, op: 180, layers: [] }),
                });
            }
            return Promise.resolve({ ok: false });
        });

        window.matchMedia = jest.fn().mockImplementation((query) => ({
            matches: false,
            media: query,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
            addListener: jest.fn(),
            removeListener: jest.fn(),
        }));
    });

    test("hides launcher when ai_copilot entitlement is false and user is not Super Admin", () => {
        mockReduxState = {
            allConfigData: { entitlements: { ai_copilot: false, ai_voice: false } },
            loginUser: { roles: ROLES.ADMIN },
        };

        const { container } = render(<CopilotWidget />);
        expect(container.firstChild).toBeNull();
    });

    test("shows launcher for Super Admin regardless of tenant entitlements", async () => {
        mockReduxState = {
            allConfigData: { entitlements: { ai_copilot: false, ai_voice: false } },
            loginUser: { roles: ROLES.SUPER_ADMIN },
        };

        render(<CopilotWidget />);
        expect(
            screen.getByRole("button", { name: "Open StockMate AI Assistant" })
        ).toBeInTheDocument();

        await waitFor(() => {
            expect(mockLoadAnimation).toHaveBeenCalled();
        });
    });

    test("opens and closes drawer via mascot launcher and Escape key without status dot badge", async () => {
        const { container } = render(<CopilotWidget />);

        const launcher = screen.getByRole("button", { name: "Open StockMate AI Assistant" });
        expect(launcher).toHaveAttribute("aria-expanded", "false");
        expect(container.querySelector(".sm-copilot-status-dot")).toBeNull();

        await act(async () => {
            fireEvent.click(launcher);
        });

        expect(screen.getByRole("dialog", { name: /stockmate ai copilot/i })).toBeInTheDocument();
        expect(screen.getByRole("heading", { name: "StockMate AI" })).toBeInTheDocument();
        expect(screen.getByText("Online")).toBeInTheDocument();
        expect(screen.queryByText(/business-aware/i)).not.toBeInTheDocument();
        expect(screen.getByRole("button", { name: "Close StockMate AI Assistant" })).toHaveAttribute(
            "aria-expanded",
            "true"
        );
        expect(screen.getByText("আজকের মোট বিক্রি ও লাভ কত?")).toBeInTheDocument();

        fireEvent.keyDown(document, { key: "Escape" });
        await waitFor(() => {
            expect(screen.queryByRole("dialog", { name: /stockmate ai copilot/i })).not.toBeInTheDocument();
        });
        expect(screen.getByRole("button", { name: "Open StockMate AI Assistant" })).toHaveAttribute(
            "aria-expanded",
            "false"
        );
    });

    test("respects prefers-reduced-motion using static mascot PNG without starting Lottie", () => {
        window.matchMedia = jest.fn().mockImplementation((query) => ({
            matches: query === "(prefers-reduced-motion: reduce)",
            media: query,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
            addListener: jest.fn(),
            removeListener: jest.fn(),
        }));

        const { container } = render(<CopilotWidget />);
        expect(screen.getByRole("button", { name: "Open StockMate AI Assistant" })).toBeInTheDocument();
        expect(mockLoadAnimation).not.toHaveBeenCalled();

        const staticImg = container.querySelector("img.sm-copilot-robot-img");
        expect(staticImg).toBeInTheDocument();
        expect(staticImg).toHaveAttribute("src", "/images/ai/stockmate-robot-static.png");
    });

    test("displays non-interactive language status indicator in header synced to store preference (no duplicate dropdown)", async () => {
        render(<CopilotWidget />);
        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Open StockMate AI Assistant" }));
        });

        const langBadge = screen.getByRole("status", { name: /Active store language:/i });
        expect(langBadge).toHaveTextContent("Auto");
        expect(langBadge.tagName).toBe("SPAN");
        expect(screen.queryByRole("button", { name: "Language preference" })).not.toBeInTheDocument();
        expect(screen.queryByRole("listbox", { name: "Language options" })).not.toBeInTheDocument();
    });

    test("transitions launcher through thinking and speaking states during SSE streaming and returns to idle", async () => {
        const encoder = new TextEncoder();
        let enqueueChunk;
        let closeStream;

        global.fetch = jest.fn((url) => {
            if (String(url).includes("/images/ai/surma-robot-mascot.json")) {
                return Promise.resolve({
                    ok: true,
                    json: () => Promise.resolve({ v: "5.7.0", fr: 30, ip: 0, op: 180, layers: [] }),
                });
            }
            if (String(url).includes("/api/ai/conversations/conv-uuid-1/stream")) {
                const body = {
                    getReader: () => {
                        const queue = [];
                        let resolver = null;
                        let closed = false;
                        enqueueChunk = (text) => {
                            const chunk = encoder.encode(text);
                            if (resolver) {
                                const r = resolver;
                                resolver = null;
                                r({ value: chunk, done: false });
                            } else {
                                queue.push(chunk);
                            }
                        };
                        closeStream = () => {
                            closed = true;
                            if (resolver) {
                                const r = resolver;
                                resolver = null;
                                r({ value: undefined, done: true });
                            }
                        };
                        return {
                            read: () => {
                                if (queue.length > 0) {
                                    return Promise.resolve({ value: queue.shift(), done: false });
                                }
                                if (closed) {
                                    return Promise.resolve({ value: undefined, done: true });
                                }
                                return new Promise((res) => {
                                    resolver = res;
                                });
                            },
                        };
                    },
                };
                return Promise.resolve({ ok: true, body });
            }
            return Promise.resolve({ ok: false });
        });

        const { container } = render(<CopilotWidget />);

        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Open StockMate AI Assistant" }));
        });

        const textarea = screen.getByPlaceholderText("Ask about sales, stock, profit...");
        fireEvent.change(textarea, { target: { value: "Today sales summary" } });

        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Send message" }));
        });

        // Thinking state while waiting for tokens
        await waitFor(() => {
            expect(container.querySelector(".sm-copilot-launcher-wrap")).toHaveClass("is-thinking");
        });

        // Streaming delta -> speaking state
        await act(async () => {
            enqueueChunk('event: delta\ndata: {"text":"Today sales are 12,500 BDT."}\n\n');
        });

        await waitFor(() => {
            expect(container.querySelector(".sm-copilot-launcher-wrap")).toHaveClass("is-speaking");
            expect(container.querySelector(".sm-copilot-waveform")).toBeInTheDocument();
        });

        // Done -> returns to idle
        await act(async () => {
            enqueueChunk('event: done\ndata: {"message":{"id":101,"role":"assistant","content":"Today sales are 12,500 BDT."}}\n\n');
            closeStream();
        });

        await waitFor(() => {
            const wrap = container.querySelector(".sm-copilot-launcher-wrap");
            expect(wrap).not.toHaveClass("is-thinking");
            expect(wrap).not.toHaveClass("is-speaking");
        });
    });

    test("renders Voice Input and Live Voice controls when ai_voice entitlement is enabled", async () => {
        mockReduxState = {
            allConfigData: { entitlements: { ai_copilot: true, ai_voice: true } },
            loginUser: { roles: ROLES.ADMIN },
        };

        render(<CopilotWidget />);
        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Open StockMate AI Assistant" }));
        });

        expect(screen.getByRole("button", { name: "Voice input" })).toBeInTheDocument();
        expect(screen.getByRole("button", { name: "Start Live Voice conversation" })).toBeInTheDocument();
    });

    test("exposes Store AI Settings to authorized Store Owner and hides it from unauthorized cashier", async () => {
        mockApiGet.mockImplementation((url) => {
            if (url === "ai/store-settings") {
                return Promise.resolve({
                    data: {
                        data: {
                            preferred_language: "en",
                            tone: "professional",
                            voice_auto_play: false,
                            custom_instructions: "",
                            can_edit_store_settings: true,
                            can_use_custom_instructions: true,
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: [] } });
        });
        mockApiPut.mockResolvedValue({
            data: {
                message: "Store AI settings saved successfully.",
                data: {
                    preferred_language: "bn",
                    tone: "concise",
                    voice_auto_play: false,
                    custom_instructions: "Always quote in BDT.",
                },
            },
        });

        mockReduxState = {
            allConfigData: {
                entitlements: { ai_copilot: true, ai_voice: false, ai_custom_instructions: true },
                is_account_owner: true,
            },
            loginUser: { roles: ROLES.ADMIN },
        };

        const { unmount } = render(<CopilotWidget />);
        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Open StockMate AI Assistant" }));
        });

        const settingsBtn = screen.getByRole("button", { name: "Store AI settings" });
        await act(async () => {
            fireEvent.click(settingsBtn);
        });

        expect(screen.getByText("Store AI Preferences")).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText("Store Custom Instructions"), {
            target: { value: "Always quote in BDT." },
        });
        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Save Preferences" }));
        });

        expect(mockApiPut).toHaveBeenCalledWith("ai/store-settings", {
            preferred_language: "en",
            tone: "professional",
            voice_auto_play: false,
            custom_instructions: "Always quote in BDT.",
        });
        expect(await screen.findByText("Store AI settings saved successfully.")).toBeInTheDocument();

        unmount();

        // Cashier without manage_setting must NOT see Store AI Settings button
        mockApiGet.mockResolvedValue({ data: { data: [] } });
        mockReduxState = {
            allConfigData: {
                entitlements: { ai_copilot: true, ai_voice: false, ai_custom_instructions: true },
                permissions: ["view_pos_screen"],
                is_account_owner: false,
            },
            loginUser: { roles: "cashier" },
        };

        render(<CopilotWidget />);
        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Open StockMate AI Assistant" }));
        });
        expect(screen.queryByRole("button", { name: "Store AI settings" })).not.toBeInTheDocument();
    });

    test("Store AI Preferences offers Auto, English, and বাংলা options and synchronizes header indicator on save", async () => {
        mockApiGet.mockImplementation((url) => {
            if (url === "ai/store-settings") {
                return Promise.resolve({
                    data: {
                        data: {
                            preferred_language: "auto",
                            tone: "professional",
                            voice_auto_play: false,
                            custom_instructions: "",
                            can_edit_store_settings: true,
                            can_use_custom_instructions: true,
                            can_manage_user_access: false,
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: [] } });
        });
        mockApiPut.mockResolvedValue({
            data: {
                message: "Store AI settings saved successfully.",
                data: {
                    preferred_language: "bn",
                    tone: "professional",
                    voice_auto_play: true,
                    custom_instructions: "",
                },
            },
        });

        mockReduxState = {
            allConfigData: {
                entitlements: { ai_copilot: true, ai_voice: true, ai_custom_instructions: true },
                is_account_owner: true,
            },
            loginUser: { roles: ROLES.ADMIN },
        };

        render(<CopilotWidget />);
        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Open StockMate AI Assistant" }));
        });
        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Store AI settings" }));
        });

        // Header badge initially reflects saved Auto setting
        const headerBadge = screen.getByRole("status", { name: /Active store language:/i });
        expect(headerBadge).toHaveTextContent("Auto");

        const langSelectBtn = screen.getByRole("button", { name: "Default Language" });
        expect(langSelectBtn).toHaveTextContent("Auto");

        // Open Default Language menu and confirm Auto, English, বাংলা (Bangla)
        fireEvent.click(langSelectBtn);
        const options = screen.getAllByRole("option");
        expect(options).toHaveLength(3);
        expect(options[0]).toHaveTextContent("Auto");
        expect(options[1]).toHaveTextContent("English");
        expect(options[2]).toHaveTextContent("বাংলা (Bangla)");
        fireEvent.click(options[2]); // Select বাংলা (Bangla)

        // Toggle modern Auto-Play Voice Replies switch (role=switch)
        const autoPlaySwitch = screen.getByRole("switch", { name: "Auto-Play Voice Replies" });
        expect(autoPlaySwitch).toHaveAttribute("aria-checked", "false");
        fireEvent.click(autoPlaySwitch);
        expect(autoPlaySwitch).toHaveAttribute("aria-checked", "true");

        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Save Preferences" }));
        });

        expect(mockApiPut).toHaveBeenCalledWith("ai/store-settings", {
            preferred_language: "bn",
            tone: "professional",
            voice_auto_play: true,
            custom_instructions: "",
        });
        expect(await screen.findByText("Store AI settings saved successfully.")).toBeInTheDocument();

        // Header badge automatically synchronized to বাংলা
        expect(screen.getByRole("status", { name: /Active store language:/i })).toHaveTextContent("বাংলা");

        // Back to Chat returns cleanly with updated language placeholder
        fireEvent.click(screen.getByRole("button", { name: "Back to Chat" }));
        expect(screen.queryByText("Store AI Preferences")).not.toBeInTheDocument();
        expect(screen.getByPlaceholderText("আপনার স্টোর সম্পর্কে জিজ্ঞাসা করুন...")).toBeInTheDocument();
    });

    test("hides Copilot widget and voice controls when user-wise ai_access restricts them", async () => {
        // 1. User-wise copilot_enabled=false hides entire Copilot launcher even when plan enables ai_copilot
        mockReduxState = {
            allConfigData: {
                entitlements: { ai_copilot: true, ai_voice: true },
                ai_access: {
                    copilot_enabled: false,
                    voice_enabled: false,
                    allowed_capabilities: [],
                },
                permissions: ["view_pos_screen"],
            },
            loginUser: { roles: "cashier" },
        };

        const { unmount } = render(<CopilotWidget />);
        expect(screen.queryByRole("button", { name: "Open StockMate AI Assistant" })).not.toBeInTheDocument();
        unmount();

        // 2. Copilot enabled + voice_enabled=false hides voice buttons while allowing text chat
        mockReduxState = {
            allConfigData: {
                entitlements: { ai_copilot: true, ai_voice: true },
                ai_access: {
                    copilot_enabled: true,
                    voice_enabled: false,
                    can_edit_store_settings: false,
                    can_manage_user_access: false,
                    allowed_capabilities: ["ai_chat", "reports_sales"],
                },
                permissions: ["view_sale"],
            },
            loginUser: { roles: "salesperson" },
        };

        render(<CopilotWidget />);
        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Open StockMate AI Assistant" }));
        });

        expect(screen.queryByRole("button", { name: /Voice input/i })).not.toBeInTheDocument();
        expect(screen.queryByRole("button", { name: /Toggle voice replies/i })).not.toBeInTheDocument();
        expect(screen.queryByRole("button", { name: "Store AI settings" })).not.toBeInTheDocument();
    });

    test("LiveVoiceClient dispatches multi-tool calls concurrently and resamples PCM safely", async () => {
        const client = new LiveVoiceClient({
            getToken: () => "test-jwt",
            language: "bn",
        });
        client.sessionId = "lv-test-session";

        const sentPayloads = [];
        client.ws = {
            readyState: 1, // WebSocket.OPEN
            send: (msg) => sentPayloads.push(JSON.parse(msg)),
        };

        const inflightStarts = [];
        let resolveFirst;
        let resolveSecond;

        global.fetch = jest.fn((url, opts) => {
            const body = JSON.parse(opts.body);
            inflightStarts.push(body.tool_name);
            return new Promise((resolve) => {
                const finish = (summary) =>
                    resolve({
                        ok: true,
                        json: () => Promise.resolve({ data: { ok: true, summary, data: {} } }),
                    });
                if (body.tool_name === "get_sales_summary") {
                    resolveFirst = () => finish("Sales ready");
                } else {
                    resolveSecond = () => finish("Stock ready");
                }
            });
        });

        global.WebSocket = { OPEN: 1 };

        const runPromise = client.handleToolCalls([
            { id: "call-1", name: "get_sales_summary", args: { period: "today" } },
            { id: "call-2", name: "get_inventory_alerts", args: {} },
        ]);

        // Wait microtask tick for both fetches to start concurrently BEFORE either resolves
        await Promise.resolve();
        expect(inflightStarts).toEqual(["get_sales_summary", "get_inventory_alerts"]);
        expect(global.fetch).toHaveBeenCalledTimes(2);

        resolveFirst();
        resolveSecond();
        await runPromise;

        expect(sentPayloads).toHaveLength(1);
        expect(sentPayloads[0].toolResponse.functionResponses).toHaveLength(2);
        expect(sentPayloads[0].toolResponse.functionResponses[0].response.summary).toBe("Sales ready");
        expect(sentPayloads[0].toolResponse.functionResponses[1].response.summary).toBe("Stock ready");
    });
});
