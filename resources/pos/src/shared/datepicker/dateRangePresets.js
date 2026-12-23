import moment from "moment";
import { dateFormat, dateLabelSelector } from "../../constants";

export const DASHBOARD_DATE_RANGE_OPTIONS = [
    {
        key: dateLabelSelector.TODAY,
        labelKey: "date-picker.filter.today.label",
        defaultLabel: "Today",
    },
    {
        key: dateLabelSelector.YESTERDAY,
        labelKey: "date-picker.filter.yesterday.label",
        defaultLabel: "Yesterday",
    },
    {
        key: dateLabelSelector.THIS_WEEK,
        labelKey: "date-picker.filter.this-week.label",
        defaultLabel: "This Week",
    },
    {
        key: dateLabelSelector.LAST_WEEK,
        labelKey: "date-picker.filter.last-week.label",
        defaultLabel: "Last Week",
    },
    {
        key: dateLabelSelector.THIS_MONTH,
        labelKey: "date-picker.filter.this-month.label",
        defaultLabel: "This Month",
    },
    {
        key: dateLabelSelector.LAST_MONTH,
        labelKey: "date-picker.filter.last-month.label",
        defaultLabel: "Last Month",
    },
    {
        key: dateLabelSelector.THIS_YEAR,
        labelKey: "date-picker.filter.this-year.label",
        defaultLabel: "This Year",
    },
];

export const ALLOWED_DASHBOARD_DATE_PRESETS = DASHBOARD_DATE_RANGE_OPTIONS.map(
    (opt) => opt.key
);

export function getReferenceMoment(serverToday = null) {
    if (typeof serverToday === "string" && /^\d{4}-\d{2}-\d{2}$/.test(serverToday.trim())) {
        const parsed = moment(serverToday.trim(), dateFormat.NATIVE, true).locale("en");
        if (parsed.isValid()) {
            return parsed;
        }
    }
    return moment().locale("en");
}

export function resolvePresetDateRange(preset = dateLabelSelector.TODAY, serverToday = null) {
    const ref = getReferenceMoment(serverToday);
    const today = ref.format(dateFormat.NATIVE);

    switch (preset) {
        case dateLabelSelector.YESTERDAY: {
            const y = ref.clone().subtract(1, "days").format(dateFormat.NATIVE);
            return { start_date: y, end_date: y };
        }
        case dateLabelSelector.THIS_WEEK: {
            const start = ref.clone().startOf("week").format(dateFormat.NATIVE);
            return { start_date: start, end_date: today };
        }
        case dateLabelSelector.LAST_WEEK: {
            const start = ref.clone().subtract(1, "week").startOf("week").format(dateFormat.NATIVE);
            const end = ref.clone().subtract(1, "week").endOf("week").format(dateFormat.NATIVE);
            return { start_date: start, end_date: end };
        }
        case dateLabelSelector.THIS_MONTH: {
            const start = ref.clone().startOf("month").format(dateFormat.NATIVE);
            return { start_date: start, end_date: today };
        }
        case dateLabelSelector.LAST_MONTH: {
            const start = ref.clone().subtract(1, "months").startOf("month").format(dateFormat.NATIVE);
            const end = ref.clone().subtract(1, "months").endOf("month").format(dateFormat.NATIVE);
            return { start_date: start, end_date: end };
        }
        case dateLabelSelector.THIS_YEAR: {
            const start = ref.clone().startOf("year").format(dateFormat.NATIVE);
            return { start_date: start, end_date: today };
        }
        case dateLabelSelector.TODAY:
        default:
            return { start_date: today, end_date: today };
    }
}

export function detectMatchingPreset(dateRange, serverToday = null) {
    if (!dateRange || !dateRange.start_date || !dateRange.end_date) {
        return null;
    }

    for (const preset of ALLOWED_DASHBOARD_DATE_PRESETS) {
        const resolved = resolvePresetDateRange(preset, serverToday);
        if (
            resolved.start_date === dateRange.start_date &&
            resolved.end_date === dateRange.end_date
        ) {
            return preset;
        }
    }

    return dateLabelSelector.CUSTOM;
}

export function formatDateRangeDisplay(dateRange) {
    if (!dateRange || !dateRange.start_date || !dateRange.end_date) {
        return "";
    }
    const start = moment(dateRange.start_date, dateFormat.NATIVE, true);
    const end = moment(dateRange.end_date, dateFormat.NATIVE, true);
    if (!start.isValid() || !end.isValid()) {
        return "";
    }
    return `${start.format(dateFormat.CHART_DATE)}-${end.format(dateFormat.CHART_DATE)}`;
}
