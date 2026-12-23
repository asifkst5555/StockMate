import { dashboardPreferencesActionType } from "../../constants";

export const DEFAULT_VISIBLE_WIDGETS = {
    kpi_cards: true,
    category_shortcuts: true,
    profitability_chart: true,
    sales_chart: true,
    top_selling_products: true,
    recent_sales: true,
    stock_alerts: true,
};

export const DEFAULT_DASHBOARD_PREFERENCES = {
    default_date_range: "today",
    remember_last_date_range: false,
    last_date_preset: null,
    last_start_date: null,
    last_end_date: null,
    default_warehouse_mode: "all",
    default_warehouse_id: "all",
    last_warehouse_id: null,
    remember_last_warehouse: false,
    auto_refresh_interval: 0,
    compare_previous_period: false,
    layout_density: "comfortable",
    visible_widgets: DEFAULT_VISIBLE_WIDGETS,
    effective_date_range: null,
    effective_warehouse_id: "all",
};

const initialState = {
    preferences: DEFAULT_DASHBOARD_PREFERENCES,
    authorizedWarehouses: [],
    activeStore: null,
    capabilities: {
        can_view_profit: false,
        can_view_sales: false,
        can_view_purchases: false,
        can_manage_store_customization: false,
    },
    timezone: "UTC",
    serverToday: null,
    isLoaded: false,
    isLoading: false,
    isSaving: false,
    error: null,
};

export default function dashboardPreferencesReducer(state = initialState, action) {
    switch (action.type) {
        case dashboardPreferencesActionType.DASHBOARD_PREFERENCES_LOADING:
            return {
                ...state,
                isLoading: Boolean(action.payload),
                error: null,
            };
        case dashboardPreferencesActionType.DASHBOARD_PREFERENCES_SAVING:
            return {
                ...state,
                isSaving: Boolean(action.payload),
                error: null,
            };
        case dashboardPreferencesActionType.FETCH_DASHBOARD_PREFERENCES:
        case dashboardPreferencesActionType.UPDATE_DASHBOARD_PREFERENCES:
        case dashboardPreferencesActionType.RESET_DASHBOARD_PREFERENCES: {
            const payload = action.payload || {};
            const prefs = payload.preferences || {};
            return {
                ...state,
                preferences: {
                    ...DEFAULT_DASHBOARD_PREFERENCES,
                    ...prefs,
                    visible_widgets: {
                        ...DEFAULT_VISIBLE_WIDGETS,
                        ...(prefs.visible_widgets || {}),
                    },
                },
                authorizedWarehouses: Array.isArray(payload.authorized_warehouses)
                    ? payload.authorized_warehouses
                    : state.authorizedWarehouses,
                activeStore: payload.active_store !== undefined ? payload.active_store : state.activeStore,
                capabilities: payload.capabilities || state.capabilities,
                timezone: payload.timezone || state.timezone,
                serverToday: payload.server_today || state.serverToday,
                isLoaded: true,
                isLoading: false,
                isSaving: false,
                error: null,
            };
        }
        case dashboardPreferencesActionType.DASHBOARD_PREFERENCES_ERROR:
            return {
                ...state,
                isLoading: false,
                isSaving: false,
                error: action.payload || "Unable to load dashboard preferences.",
            };
        case dashboardPreferencesActionType.CLEAR_DASHBOARD_PREFERENCES:
            return initialState;
        default:
            return state;
    }
}
