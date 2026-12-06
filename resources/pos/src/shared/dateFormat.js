/**
 * Safely format a date string or Date object for display.
 * Returns fallback ("—") for null, undefined, empty, or invalid dates.
 */
export const formatPortalDate = (value, fallback = "—") => {
    if (value === null || value === undefined || value === "") {
        return fallback;
    }

    const parsed = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(parsed.getTime())) {
        return fallback;
    }

    try {
        return parsed.toLocaleDateString("en-US", {
            year: "numeric",
            month: "short",
            day: "numeric",
        });
    } catch {
        return fallback;
    }
};
