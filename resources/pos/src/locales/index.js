import enMessages from "./en.json";

const localeCache = new Map([["en", enMessages]]);

const LOCALE_LOADERS = {
    ar: () => import(/* webpackChunkName: "locale-ar" */ "./ar.json"),
    bn: () => import(/* webpackChunkName: "locale-bn" */ "./bn.json"),
    cn: () => import(/* webpackChunkName: "locale-cn" */ "./cn.json"),
    fr: () => import(/* webpackChunkName: "locale-fr" */ "./fr.json"),
    gr: () => import(/* webpackChunkName: "locale-gr" */ "./gr.json"),
    sp: () => import(/* webpackChunkName: "locale-sp" */ "./sp.json"),
    tr: () => import(/* webpackChunkName: "locale-tr" */ "./tr.json"),
    vi: () => import(/* webpackChunkName: "locale-vi" */ "./vi.json"),
};

export const getDefaultLocaleMessages = () => enMessages;

export const loadLocaleMessages = async (code) => {
    const safeCode = typeof code === "string" ? code.trim() : "en";
    if (!safeCode || safeCode === "en") {
        return enMessages;
    }

    if (localeCache.has(safeCode)) {
        return localeCache.get(safeCode);
    }

    const loader = LOCALE_LOADERS[safeCode];
    if (!loader) {
        return enMessages;
    }

    try {
        const mod = await loader();
        const dict = mod?.default || mod || {};
        const merged = { ...enMessages, ...dict };
        localeCache.set(safeCode, merged);
        return merged;
    } catch (error) {
        // Fall back to English if locale chunk download fails
        // eslint-disable-next-line no-console
        console.warn(`Failed to load locale "${safeCode}", falling back to "en":`, error);
        return enMessages;
    }
};

export const getFiles = () => {
    const modules = {};
    localeCache.forEach((value, key) => {
        modules[key] = value;
    });
    return modules;
};
