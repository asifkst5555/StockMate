import Cookies from "js-cookie";
import { Tokens } from "../constants";

const DEFAULT_MAX_CONCURRENT_GET = 4;

const MUTATING_METHODS = new Set(["post", "put", "patch", "delete"]);

let globalAuthEpoch = 0;

/**
 * Increment on login, logout, or 401 session invalidation so in-flight GETs
 * from a previous session/user are never reused by another session.
 */
export function bumpBurstGuardAuthEpoch() {
    globalAuthEpoch += 1;
    return globalAuthEpoch;
}

function stableSerialize(value) {
    if (value === null || value === undefined) {
        return "";
    }
    if (Array.isArray(value)) {
        return `[${value.map(stableSerialize).join(",")}]`;
    }
    if (value instanceof Date) {
        return value.toISOString();
    }
    if (typeof value === "object") {
        const keys = Object.keys(value).sort();
        return `{${keys
            .map((k) => `${JSON.stringify(k)}:${stableSerialize(value[k])}`)
            .join(",")}}`;
    }
    return JSON.stringify(value);
}

function resolveDefaultAuthFingerprint() {
    let cookieToken = "";
    let storageToken = "";
    try {
        cookieToken = Cookies.get("authToken") || "";
    } catch {
        // Ignore cookie access errors in restricted environments
    }
    try {
        if (typeof localStorage !== "undefined") {
            storageToken = localStorage.getItem(Tokens.ADMIN) || "";
        }
    } catch {
        // Ignore storage errors in restricted environments
    }
    return `${cookieToken}|${storageToken}`;
}

function resolveAuthHeader(config, getAuthFingerprint) {
    const headers = config?.headers || {};
    let headerToken = "";
    if (typeof headers.Authorization === "string") {
        headerToken = headers.Authorization;
    } else if (typeof headers.authorization === "string") {
        headerToken = headers.authorization;
    } else {
        const common = headers.common || {};
        headerToken = common.Authorization || common.authorization || "";
    }

    const runtimeFingerprint =
        typeof getAuthFingerprint === "function"
            ? String(getAuthFingerprint() || "")
            : resolveDefaultAuthFingerprint();

    return `${globalAuthEpoch}|${headerToken}|${runtimeFingerprint}`;
}

function buildGetDedupeKey(config, getAuthFingerprint) {
    const method = String(config?.method || "get").toLowerCase();
    const baseURL = String(config?.baseURL || "");
    const url = String(config?.url || "");
    const params = stableSerialize(config?.params);
    const auth = resolveAuthHeader(config, getAuthFingerprint);
    return `${method}|${baseURL}|${url}|${params}|${auth}`;
}

function canDedupeRequest(config) {
    const method = String(config?.method || "get").toLowerCase();
    if (method !== "get") {
        return false;
    }
    if (config?._skipDedupe === true) {
        return false;
    }
    // Never share in-flight requests that carry per-caller cancellation controls
    if (config?.signal || config?.cancelToken) {
        return false;
    }
    const responseType = String(config?.responseType || "json").toLowerCase();
    if (responseType === "blob" || responseType === "arraybuffer" || responseType === "stream") {
        return false;
    }
    const headers = config?.headers || {};
    if (headers["X-No-Dedupe"] || headers["x-no-dedupe"]) {
        return false;
    }
    return true;
}

function isRequestAborted(config) {
    return Boolean(config?.signal?.aborted || config?.cancelToken?.reason);
}

function cloneAxiosResponse(response, requestConfig) {
    if (!response || typeof response !== "object") {
        return response;
    }
    return {
        ...response,
        config: requestConfig || response.config,
        headers: response.headers ? { ...response.headers } : response.headers,
    };
}

/**
 * Wrap an Axios adapter to coalesce duplicate in-flight GET calls and cap
 * concurrent GET requests per browser tab so page mounts/store switches do not
 * overwhelm shared-hosting connection rate ceilings. Mutations bypass the queue.
 */
export function createBurstGuardedAdapter(baseAdapter, options = {}) {
    if (typeof baseAdapter !== "function") {
        throw new TypeError("createBurstGuardedAdapter requires a valid base adapter function.");
    }

    const maxConcurrentGet = Math.max(
        1,
        Number(options.maxConcurrentGet) || DEFAULT_MAX_CONCURRENT_GET
    );
    const getAuthFingerprint = options.getAuthFingerprint;

    let activeGetCount = 0;
    let mutationEpoch = 0;
    const waitQueue = [];
    const inflightGetMap = new Map();

    const drainQueue = () => {
        while (activeGetCount < maxConcurrentGet && waitQueue.length > 0) {
            const nextTask = waitQueue.shift();
            if (nextTask) {
                nextTask();
            }
        }
    };

    const runWithGetSlot = (config) => {
        return new Promise((resolve, reject) => {
            const execute = () => {
                if (isRequestAborted(config)) {
                    const abortErr = new Error("canceled");
                    abortErr.name = "CanceledError";
                    abortErr.code = "ERR_CANCELED";
                    drainQueue();
                    reject(abortErr);
                    return;
                }

                activeGetCount += 1;
                Promise.resolve()
                    .then(() => baseAdapter(config))
                    .then(resolve, reject)
                    .finally(() => {
                        activeGetCount = Math.max(0, activeGetCount - 1);
                        drainQueue();
                    });
            };

            if (activeGetCount < maxConcurrentGet) {
                execute();
            } else {
                waitQueue.push(execute);
            }
        });
    };

    return function burstGuardedAdapter(config) {
        const method = String(config?.method || "get").toLowerCase();

        if (MUTATING_METHODS.has(method)) {
            mutationEpoch += 1;
            inflightGetMap.clear();
            return baseAdapter(config);
        }

        if (method !== "get") {
            return baseAdapter(config);
        }

        if (!canDedupeRequest(config)) {
            return runWithGetSlot(config);
        }

        const key = `${mutationEpoch}|${buildGetDedupeKey(config, getAuthFingerprint)}`;
        const existing = inflightGetMap.get(key);
        if (existing) {
            return existing.then((res) => cloneAxiosResponse(res, config));
        }

        const promise = runWithGetSlot(config).finally(() => {
            if (inflightGetMap.get(key) === promise) {
                inflightGetMap.delete(key);
            }
        });
        inflightGetMap.set(key, promise);

        return promise.then((res) => cloneAxiosResponse(res, config));
    };
}
