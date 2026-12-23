import requestParam from "../../shared/requestParam";

export function buildDashboardFilterUrl(baseUrl, filter = {}) {
    const cleaned = {};
    if (filter?.start_date) cleaned.start_date = filter.start_date;
    if (filter?.end_date) cleaned.end_date = filter.end_date;
    if (filter?.warehouse_id && filter.warehouse_id !== "all") {
        cleaned.warehouse_id = filter.warehouse_id;
    }
    if (filter?.search) cleaned.search = filter.search;
    if (filter?.compare) cleaned.compare = "1";

    if (Object.keys(cleaned).length === 0) {
        return baseUrl;
    }

    return baseUrl + requestParam(cleaned, null, null, null, baseUrl);
}
