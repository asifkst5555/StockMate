import React from "react";
import { render, act, waitFor, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";
import { createBurstGuardedAdapter, bumpBurstGuardAuthEpoch } from "../config/requestBurstGuard";

const mockApiGet = jest.fn();
const mockApiPost = jest.fn();
const mockApiPatch = jest.fn();
const mockApiDelete = jest.fn();

jest.mock("../config/apiConfig", () => ({
    __esModule: true,
    default: {
        get: (...args) => mockApiGet(...args),
        post: (...args) => mockApiPost(...args),
        patch: (...args) => mockApiPatch(...args),
        delete: (...args) => mockApiDelete(...args),
    },
}));

import NotificationBellDropdown from "../components/notifications/NotificationBellDropdown";
import enMessages from "../locales/en.json";

describe("MySQL Connection Burst Guard & Notification Coalescing", () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    test("1. Caps concurrent GET requests to maxConcurrentGet without delaying <=4 calls", async () => {
        let active = 0;
        let peakActive = 0;
        const resolvers = [];

        const baseAdapter = jest.fn((config) => {
            active += 1;
            peakActive = Math.max(peakActive, active);
            return new Promise((resolve) => {
                resolvers.push(() => {
                    active -= 1;
                    resolve({ data: { url: config.url }, status: 200, headers: {}, config });
                });
            });
        });

        const guarded = createBurstGuardedAdapter(baseAdapter, { maxConcurrentGet: 4 });

        const requests = Array.from({ length: 12 }, (_, idx) =>
            guarded({ method: "get", url: `endpoint-${idx}` })
        );

        await Promise.resolve();
        expect(baseAdapter).toHaveBeenCalledTimes(4);
        expect(peakActive).toBe(4);

        while (resolvers.length > 0) {
            const next = resolvers.shift();
            next();
            // Wait microtasks so queued tasks flush cleanly
            await Promise.resolve();
            await Promise.resolve();
        }

        const results = await Promise.all(requests);
        expect(results).toHaveLength(12);
        expect(baseAdapter).toHaveBeenCalledTimes(12);
        expect(peakActive).toBe(4);
    });

    test("2. Coalesces identical concurrent GET calls while isolating distinct tokens and params", async () => {
        const frontResolvers = [];
        const baseAdapter = jest.fn((config) => {
            if (config.url === "front-setting") {
                return new Promise((resolve) => {
                    frontResolvers.push(() =>
                        resolve({
                            data: { ok: true, auth: config.headers?.Authorization },
                            status: 200,
                            headers: {},
                            config,
                        })
                    );
                });
            }
            return Promise.resolve({
                data: { params: config.params, auth: config.headers?.Authorization },
                status: 200,
                headers: {},
                config,
            });
        });

        const guarded = createBurstGuardedAdapter(baseAdapter, { maxConcurrentGet: 4 });

        const p1 = guarded({
            method: "get",
            url: "front-setting",
            headers: { Authorization: "Bearer token-a" },
        });
        const p2 = guarded({
            method: "get",
            url: "front-setting",
            headers: { Authorization: "Bearer token-a" },
        });
        const p3 = guarded({
            method: "get",
            url: "front-setting",
            headers: { Authorization: "Bearer token-b" },
        });
        const p4 = guarded({
            method: "get",
            url: "products",
            params: { page: 1 },
            headers: { Authorization: "Bearer token-a" },
        });
        const p5 = guarded({
            method: "get",
            url: "products",
            params: { page: 2 },
            headers: { Authorization: "Bearer token-a" },
        });

        await Promise.resolve();
        await Promise.resolve();
        expect(baseAdapter).toHaveBeenCalledTimes(4);
        while (frontResolvers.length > 0) {
            frontResolvers.shift()();
        }

        const [r1, r2, r3, r4, r5] = await Promise.all([p1, p2, p3, p4, p5]);
        expect(r1).not.toBe(r2);
        expect(r1.data).toEqual({ ok: true, auth: "Bearer token-a" });
        expect(r2.data).toEqual({ ok: true, auth: "Bearer token-a" });
        expect(r3.data).toEqual({ ok: true, auth: "Bearer token-b" });
        expect(r4.data.params).toEqual({ page: 1 });
        expect(r5.data.params).toEqual({ page: 2 });
    });

    test("3. Mutations bypass GET queue immediately, reset coalescing epoch, and failures never auto-retry", async () => {
        const slowResolvers = [];
        const baseAdapter = jest.fn((config) => {
            if (config.url === "slow-widget") {
                return new Promise((resolve) => {
                    slowResolvers.push(() => resolve({ data: { slow: true }, status: 200, headers: {}, config }));
                });
            }
            if (config.url === "fail-once") {
                return Promise.reject(new Error("SQLSTATE 2002"));
            }
            return Promise.resolve({ data: { url: config.url, method: config.method }, status: 200, headers: {}, config });
        });

        const guarded = createBurstGuardedAdapter(baseAdapter, { maxConcurrentGet: 1 });

        const g1 = guarded({ method: "get", url: "slow-widget" });
        const gQueued = guarded({ method: "get", url: "queued-widget" });
        const postRes = await guarded({ method: "post", url: "change-store/2" });

        expect(postRes.data).toEqual({ url: "change-store/2", method: "post" });
        expect(baseAdapter).toHaveBeenCalledTimes(2);

        const gAfterMutation = guarded({ method: "get", url: "slow-widget" });
        const gFailOnce = guarded({ method: "get", url: "fail-once" });
        expect(baseAdapter).toHaveBeenCalledTimes(2);

        // Flush queue step-by-step across microtasks so queued slow-widget and fail-once drain cleanly
        for (let i = 0; i < 8; i += 1) {
            while (slowResolvers.length > 0) {
                slowResolvers.shift()();
            }
            await Promise.resolve();
            await Promise.resolve();
        }

        await Promise.all([g1, gQueued, gAfterMutation]);
        await expect(gFailOnce).rejects.toThrow("SQLSTATE 2002");
        expect(baseAdapter.mock.calls.filter((c) => c[0].url === "fail-once")).toHaveLength(1);
    });

    test("4. BroadcastChannel unread sync updates bell directly and throttles visibility spikes", async () => {
        const listeners = [];
        const originalBC = global.BroadcastChannel;
        global.BroadcastChannel = class FakeBroadcastChannel {
            constructor() {
                this._handler = null;
                listeners.push(this);
            }
            set onmessage(fn) {
                this._handler = fn;
            }
            get onmessage() {
                return this._handler;
            }
            close() {}
        };

        try {
            mockApiGet.mockResolvedValue({ data: { data: { unread_count: 3 } } });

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
            expect(mockApiGet).toHaveBeenCalledTimes(1);

            // Rapid visibility bursts within 15s cooldown must NOT trigger extra HTTP GETs
            act(() => {
                Object.defineProperty(document, "visibilityState", { value: "visible", configurable: true });
                document.dispatchEvent(new Event("visibilitychange"));
                window.dispatchEvent(new StorageEvent("storage", { key: "stockmate_notif_sync" }));
            });
            expect(mockApiGet).toHaveBeenCalledTimes(1);

            // BroadcastChannel payload carrying unreadCount updates badge without hitting API
            act(() => {
                listeners.forEach((ch) => {
                    if (typeof ch.onmessage === "function") {
                        ch.onmessage({ data: { type: "sync", unreadCount: 7 } });
                    }
                });
            });
            await waitFor(() => {
                expect(screen.getByTestId("notif-unread-badge")).toHaveTextContent("7");
            });
            expect(mockApiGet).toHaveBeenCalledTimes(1);
        } finally {
            global.BroadcastChannel = originalBC;
        }
    });

    test("5. Auth epoch bump & cookie fingerprint isolate coalescing across auth switches", async () => {
        const resolvers = [];
        let runtimeToken = "cookie-user-a";
        const baseAdapter = jest.fn((config) => {
            const snap = runtimeToken;
            return new Promise((resolve) => {
                resolvers.push(() =>
                    resolve({ data: { session: snap }, status: 200, headers: {}, config })
                );
            });
        });

        const guarded = createBurstGuardedAdapter(baseAdapter, {
            maxConcurrentGet: 4,
            getAuthFingerprint: () => runtimeToken,
        });

        const reqA = guarded({ method: "get", url: "front-setting" });
        const reqA2 = guarded({ method: "get", url: "front-setting" });
        await Promise.resolve();
        expect(baseAdapter).toHaveBeenCalledTimes(1);

        runtimeToken = "cookie-user-b";
        const reqB = guarded({ method: "get", url: "front-setting" });

        await Promise.resolve();
        expect(baseAdapter).toHaveBeenCalledTimes(2);

        bumpBurstGuardAuthEpoch();
        const reqB2 = guarded({ method: "get", url: "front-setting" });
        await Promise.resolve();
        expect(baseAdapter).toHaveBeenCalledTimes(3);

        while (resolvers.length > 0) {
            resolvers.shift()();
        }

        const [resA, resA2, resB, resB2] = await Promise.all([reqA, reqA2, reqB, reqB2]);
        expect(resA.data.session).toBe("cookie-user-a");
        expect(resA2.data.session).toBe("cookie-user-a");
        expect(resB.data.session).toBe("cookie-user-b");
        expect(resB2.data.session).toBe("cookie-user-b");
    });

    test("6. Per-caller AbortSignal bypasses coalescing and cancelled queued GETs do not leak slots", async () => {
        const resolvers = [];
        const baseAdapter = jest.fn((config) => {
            return new Promise((resolve) => {
                resolvers.push(() => resolve({ data: { url: config.url }, status: 200, headers: {}, config }));
            });
        });

        const guarded = createBurstGuardedAdapter(baseAdapter, { maxConcurrentGet: 1 });

        const controller1 = new AbortController();
        const controllerQueued = new AbortController();

        const pSignal = guarded({ method: "get", url: "config", signal: controller1.signal });
        const pQueuedAborted = guarded({ method: "get", url: "queued", signal: controllerQueued.signal });
        const pFollowUp = guarded({ method: "get", url: "config" });

        // Abort queued request before it starts, and verify follow-up still gets its own call without coalescing on pSignal
        controllerQueued.abort();
        await Promise.resolve();
        await Promise.resolve();
        expect(baseAdapter).toHaveBeenCalledTimes(1);

        for (let i = 0; i < 6; i += 1) {
            while (resolvers.length > 0) {
                resolvers.shift()();
            }
            await Promise.resolve();
            await Promise.resolve();
        }

        await expect(pQueuedAborted).rejects.toMatchObject({ code: "ERR_CANCELED" });
        const [rSignal, rFollow] = await Promise.all([pSignal, pFollowUp]);
        expect(rSignal.data.url).toBe("config");
        expect(rFollow.data.url).toBe("config");
        expect(baseAdapter).toHaveBeenCalledTimes(2);
    });

    test("7. Storage JSON unreadCount sync updates bell directly without firing HTTP GET", async () => {
        mockApiGet.mockResolvedValue({ data: { data: { unread_count: 2 } } });

        render(
            <IntlProvider locale="en" messages={enMessages}>
                <MemoryRouter>
                    <NotificationBellDropdown />
                </MemoryRouter>
            </IntlProvider>
        );

        await waitFor(() => {
            expect(screen.getByTestId("notif-unread-badge")).toHaveTextContent("2");
        });
        expect(mockApiGet).toHaveBeenCalledTimes(1);

        act(() => {
            window.dispatchEvent(
                new StorageEvent("storage", {
                    key: "stockmate_notif_sync",
                    newValue: JSON.stringify({ unreadCount: 9, ts: Date.now() }),
                })
            );
        });

        await waitFor(() => {
            expect(screen.getByTestId("notif-unread-badge")).toHaveTextContent("9");
        });
        expect(mockApiGet).toHaveBeenCalledTimes(1);
    });
});
