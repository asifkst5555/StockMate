import PhoneNumber from "libphonenumber-js";

export const DEFAULT_FALLBACK_PHONE_COUNTRY = "bd";

/**
 * Resolve the default PhoneInput ISO-2 country code for new users.
 * Defaults to Bangladesh ("bd", +880) when global setting is empty/unset or legacy "in".
 */
export const resolveDefaultPhoneCountry = (frontSetting) => {
    const raw = String(frontSetting?.value?.default_country_code || "")
        .trim()
        .toLowerCase();
    if (!raw || raw === "in") {
        return DEFAULT_FALLBACK_PHONE_COUNTRY;
    }
    return raw;
};

/**
 * Normalize Bangladesh mobile input digits to canonical E.164 digits without '+' (e.g. 8801712345678).
 * Handles:
 * - "01712345678" -> "8801712345678"
 * - "1712345678" -> "8801712345678"
 * - "+8801712345678" -> "8801712345678"
 * - "88001712345678" (leading 0 typed after +880 prefix) -> "8801712345678"
 * - "8808801712345678" (duplicated dial code on paste) -> "8801712345678"
 */
export const normalizeBangladeshDigits = (rawValue) => {
    const str = String(rawValue || "").trim();
    if (!str) return "";

    let digits = str.replace(/\D/g, "");
    if (!digits) return "";

    if (digits.startsWith("880880") && digits.length >= 15) {
        digits = "880" + digits.slice(6);
    }

    if (digits.startsWith("88001")) {
        return "880" + digits.slice(4);
    }

    if (/^01[3-9]\d{0,8}$/.test(digits)) {
        return "880" + digits.slice(1);
    }

    if (/^1[3-9]\d{8}$/.test(digits)) {
        return "880" + digits;
    }

    return digits;
};

/**
 * Detect whether a stored/entered phone number and country selection represents Bangladesh (+880).
 */
export const isBangladeshCountryContext = (rawValue, countryData = null) => {
    const countryCode = String(countryData?.countryCode || "").trim().toLowerCase();
    if (countryCode) {
        return countryCode === "bd";
    }
    const dialCode = String(countryData?.dialCode || "").trim();
    if (dialCode) {
        return dialCode === "880";
    }
    const digits = String(rawValue || "").replace(/\D/g, "");
    return digits.startsWith("880") || /^0?1[3-9]\d{8}$/.test(digits);
};

/**
 * Normalize raw phone input according to country context without mangling international numbers.
 */
export const normalizePhoneInput = (rawValue, countryData = null) => {
    const str = String(rawValue || "").trim();
    if (!str) return "";

    if (isBangladeshCountryContext(str, countryData)) {
        return normalizeBangladeshDigits(str);
    }

    return str.replace(/^\+/, "").replace(/[\s\-()]/g, "");
};

/**
 * Validate either Bangladesh (+880) or international phone input cleanly.
 */
export const validatePhoneInput = (rawValue, countryData = null) => {
    const str = String(rawValue || "").trim();
    if (!str) return false;

    const countryCode = String(countryData?.countryCode || "").trim().toLowerCase();
    if (isBangladeshCountryContext(str, countryData)) {
        const bdDigits = normalizeBangladeshDigits(str);
        if (!/^8801[3-9]\d{8}$/.test(bdDigits)) {
            return false;
        }
        try {
            const parsed = PhoneNumber("+" + bdDigits, "BD");
            return Boolean(parsed && parsed.isValid());
        } catch (e) {
            return true;
        }
    }

    const digits = str.replace(/\D/g, "");
    if (!digits || digits.length < 6) {
        return false;
    }

    try {
        const parsed = PhoneNumber("+" + digits, countryCode ? countryCode.toUpperCase() : undefined);
        return Boolean(parsed && parsed.isValid());
    } catch (e) {
        return false;
    }
};

/**
 * Return user-friendly E.164 preview string (e.g. "+8801712345678") when non-empty.
 */
export const formatE164Display = (rawValue, countryData = null) => {
    const normalized = normalizePhoneInput(rawValue, countryData);
    if (!normalized) return "";
    return normalized.startsWith("+") ? normalized : `+${normalized}`;
};
