import apiConfig from "../../config/apiConfig";

export const FREQUENCY_OPTIONS = [
    { value: "daily", label: "Daily" },
    { value: "weekly", label: "Weekly" },
    { value: "monthly", label: "Monthly" },
    { value: "yearly", label: "Yearly" },
];

export const WEEKDAY_OPTIONS = [
    { value: 0, label: "Sunday" },
    { value: 1, label: "Monday" },
    { value: 2, label: "Tuesday" },
    { value: 3, label: "Wednesday" },
    { value: 4, label: "Thursday" },
    { value: 5, label: "Friday" },
    { value: 6, label: "Saturday" },
];

export const MONTH_OPTIONS = [
    { value: 1, label: "January" },
    { value: 2, label: "February" },
    { value: 3, label: "March" },
    { value: 4, label: "April" },
    { value: 5, label: "May" },
    { value: 6, label: "June" },
    { value: 7, label: "July" },
    { value: 8, label: "August" },
    { value: 9, label: "September" },
    { value: 10, label: "October" },
    { value: 11, label: "November" },
    { value: 12, label: "December" },
];

export const COMMON_TIMEZONES = [
    "UTC",
    "America/New_York",
    "America/Chicago",
    "America/Denver",
    "America/Los_Angeles",
    "America/Toronto",
    "Europe/London",
    "Europe/Paris",
    "Europe/Berlin",
    "Asia/Dubai",
    "Asia/Riyadh",
    "Asia/Kolkata",
    "Asia/Dhaka",
    "Asia/Singapore",
    "Asia/Tokyo",
    "Australia/Sydney",
];

export const resolveDefaultTimezone = () => {
    try {
        const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
        if (tz && typeof tz === "string") {
            return tz;
        }
    } catch {
        // Fallback to UTC cleanly
    }
    return "UTC";
};

export const formatFrequencySummary = (schedule) => {
    if (!schedule) return "-";
    const freq = String(schedule.frequency || "").toLowerCase();
    if (freq === "daily") {
        return "Daily";
    }
    if (freq === "weekly") {
        const day = WEEKDAY_OPTIONS.find((d) => Number(d.value) === Number(schedule.day_of_week));
        return day ? `Weekly (${day.label})` : "Weekly";
    }
    if (freq === "monthly") {
        const dom = schedule.day_of_month ? `Day ${schedule.day_of_month}` : "Monthly";
        return `Monthly (${dom})`;
    }
    if (freq === "yearly") {
        const mon = MONTH_OPTIONS.find((m) => Number(m.value) === Number(schedule.month_of_year));
        const day = schedule.day_of_month || "";
        return mon && day ? `Yearly (${mon.label.slice(0, 3)} ${day})` : "Yearly";
    }
    return freq || "-";
};

export const fetchRecurringExpenses = (params = {}, config = {}) =>
    apiConfig.get("/recurring-expenses", { params, ...config });

export const fetchRecurringExpenseOptions = (config = {}) =>
    apiConfig.get("/recurring-expenses/options", config);

export const fetchRecurringExpenseDetail = (id, config = {}) =>
    apiConfig.get(`/recurring-expenses/${id}`, config);

export const createRecurringExpense = (payload) =>
    apiConfig.post("/recurring-expenses", payload);

export const updateRecurringExpense = (id, payload) =>
    apiConfig.put(`/recurring-expenses/${id}`, payload);

export const pauseRecurringExpense = (id) =>
    apiConfig.post(`/recurring-expenses/${id}/pause`);

export const resumeRecurringExpense = (id) =>
    apiConfig.post(`/recurring-expenses/${id}/resume`);

export const cancelRecurringExpense = (id) =>
    apiConfig.post(`/recurring-expenses/${id}/cancel`);

export const fetchRecurringHistory = (params = {}, config = {}) =>
    apiConfig.get("/recurring-expenses/history", { params, ...config });

export const fetchRecurringFailures = (params = {}, config = {}) =>
    apiConfig.get("/recurring-expenses/failures", { params, ...config });

export const retryRecurringOccurrence = (occurrenceId) =>
    apiConfig.post(`/recurring-expenses/occurrences/${occurrenceId}/retry`);
