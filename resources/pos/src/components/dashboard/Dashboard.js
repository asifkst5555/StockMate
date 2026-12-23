import React, { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import MasterLayout from "../MasterLayout";
import TabTitle from "../../shared/tab-title/TabTitle";
import TodaySalePurchaseCount from "./TodaySalePurchaseCount";
import RecentSale from "./RecentSale";
import TopSellingProduct from "./TopSellingProduct";
import { getPermission, placeholderText } from "../../shared/sharedMethod";
import ThisWeekSalePurchaseChart from "./ThisWeekSalePurchaseChart";
import ProfitabilityAnalysisChart from "./ProfitabilityAnalysisChart";
import StockAlert from "./StockAlert";
import DynamicDashboardCategories from "./DynamicDashboardCategories";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import { dateLabelSelector, Permissions } from "../../constants";
import {
    detectMatchingPreset,
    resolvePresetDateRange,
} from "../../shared/datepicker/dateRangePresets";
import {
    fetchDashboardPreferences,
    rememberDashboardSessionState,
} from "../../store/action/dashboardPreferencesAction";
import { DEFAULT_VISIBLE_WIDGETS } from "../../store/reducers/dashboardPreferencesReducer";

const Dashboard = () => {
    const dispatch = useDispatch();
    const {
        frontSetting,
        allConfigData,
        stores,
        dashboardPreferences,
        isLoading,
        profitabilityChart,
    } = useSelector((state) => state);

    const activeStore = Array.isArray(stores)
        ? stores.find((store) => store?.attributes?.active)
        : null;
    const activeStoreKey = activeStore?.id ? String(activeStore.id) : "default";

    const prefsState = dashboardPreferences || {};
    const prefs = prefsState.preferences || {};
    const serverToday = prefsState.serverToday || null;
    const visibleWidgets = {
        ...DEFAULT_VISIBLE_WIDGETS,
        ...(prefs.visible_widgets || {}),
    };
    const layoutDensity =
        prefs.layout_density === "compact" ? "compact" : "comfortable";
    const autoRefreshSeconds = Number(prefs.auto_refresh_interval || 0);
    const comparePreviousPeriod = Boolean(prefs.compare_previous_period);

    const prefsReady = Boolean(prefsState.isLoaded || prefsState.error);

    const computeInitialDate = useCallback(() => {
        if (prefsReady && prefs.effective_date_range?.start_date && prefs.effective_date_range?.end_date) {
            return {
                start_date: prefs.effective_date_range.start_date,
                end_date: prefs.effective_date_range.end_date,
            };
        }
        return resolvePresetDateRange(
            prefs.default_date_range || dateLabelSelector.TODAY,
            serverToday
        );
    }, [prefsReady, prefs.effective_date_range, prefs.default_date_range, serverToday]);

    const [selectDate, setSelectDate] = useState(computeInitialDate);
    const [warehouseId, setWarehouseId] = useState(() =>
        prefsReady && prefs.effective_warehouse_id !== undefined
            ? String(prefs.effective_warehouse_id || "all")
            : "all"
    );
    const [refreshTick, setRefreshTick] = useState(0);

    const userOverrodeDateRef = useRef(false);
    const userOverrodeWarehouseRef = useRef(false);
    const lastStoreKeyRef = useRef(activeStoreKey);
    const isBusyRef = useRef(false);

    useEffect(() => {
        isBusyRef.current = Boolean(isLoading || profitabilityChart?.isLoading);
    }, [isLoading, profitabilityChart?.isLoading]);

    // Fetch personal dashboard preferences on mount if not already loaded
    useEffect(() => {
        if (!prefsState.isLoaded && !prefsState.isLoading) {
            dispatch(fetchDashboardPreferences());
        }
    }, [dispatch, prefsState.isLoaded, prefsState.isLoading]);

    // Reset transient overrides when active store switches
    useEffect(() => {
        if (lastStoreKeyRef.current !== activeStoreKey) {
            lastStoreKeyRef.current = activeStoreKey;
            userOverrodeWarehouseRef.current = false;
            setWarehouseId("all");
        }
    }, [activeStoreKey]);

    // Sync initial/saved preferences into Dashboard state when preferences load or store switches
    useEffect(() => {
        if (!prefsReady) return;

        if (!userOverrodeDateRef.current) {
            if (prefs.effective_date_range?.start_date && prefs.effective_date_range?.end_date) {
                setSelectDate({
                    start_date: prefs.effective_date_range.start_date,
                    end_date: prefs.effective_date_range.end_date,
                });
            } else {
                setSelectDate(
                    resolvePresetDateRange(
                        prefs.default_date_range || dateLabelSelector.TODAY,
                        serverToday
                    )
                );
            }
        }

        if (!userOverrodeWarehouseRef.current) {
            const nextWh =
                prefs.effective_warehouse_id !== undefined &&
                prefs.effective_warehouse_id !== null
                    ? String(prefs.effective_warehouse_id)
                    : "all";
            setWarehouseId(nextWh);
        }
    }, [
        prefsReady,
        prefs.default_date_range,
        prefs.effective_date_range?.start_date,
        prefs.effective_date_range?.end_date,
        prefs.effective_warehouse_id,
        serverToday,
        activeStoreKey,
    ]);

    const handleDateSelector = (dateObj) => {
        userOverrodeDateRef.current = true;
        let nextRange;
        let nextPreset;

        if (dateObj?.params && dateObj.params.start_date && dateObj.params.end_date) {
            nextRange = {
                start_date: dateObj.params.start_date,
                end_date: dateObj.params.end_date,
            };
            nextPreset =
                dateObj.type || detectMatchingPreset(nextRange, serverToday) || "custom";
        } else {
            nextPreset = prefs.default_date_range || dateLabelSelector.TODAY;
            nextRange = resolvePresetDateRange(nextPreset, serverToday);
        }

        setSelectDate(nextRange);

        if (prefs.remember_last_date_range) {
            dispatch(
                rememberDashboardSessionState({
                    preset: nextPreset,
                    start_date: nextRange.start_date,
                    end_date: nextRange.end_date,
                })
            );
        }
    };

    const handleWarehouseChange = (nextVal) => {
        const normalized = nextVal ? String(nextVal) : "all";
        userOverrodeWarehouseRef.current = true;
        setWarehouseId(normalized);

        if (prefs.remember_last_warehouse) {
            dispatch(
                rememberDashboardSessionState({
                    warehouse_id: normalized,
                })
            );
        }
    };

    const handleManualRefresh = useCallback(() => {
        if (isBusyRef.current) return;
        setRefreshTick((t) => t + 1);
    }, []);

    // Safe, non-overlapping auto-refresh only when explicitly enabled (> 0)
    useEffect(() => {
        if (!prefsReady || !autoRefreshSeconds || autoRefreshSeconds <= 0) {
            return undefined;
        }

        const intervalId = setInterval(() => {
            if (typeof document !== "undefined" && document.visibilityState === "hidden") {
                return;
            }
            if (isBusyRef.current) {
                return;
            }
            setRefreshTick((t) => t + 1);
        }, autoRefreshSeconds * 1000);

        return () => clearInterval(intervalId);
    }, [prefsReady, autoRefreshSeconds, activeStoreKey]);

    const authorizedWarehouses = useMemo(() => {
        if (Array.isArray(prefsState.authorizedWarehouses) && prefsState.isLoaded) {
            return prefsState.authorizedWarehouses;
        }
        return null;
    }, [prefsState.authorizedWarehouses, prefsState.isLoaded]);

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("dashboard.title")} />
            <div
                className={`sm-dashboard-root ${
                    layoutDensity === "compact" ? "sm-dashboard--compact" : ""
                }`}
                data-testid="dashboard-root"
                data-density={layoutDensity}
            >
                <React.Fragment key={activeStoreKey}>
                    <TodaySalePurchaseCount
                        frontSetting={frontSetting}
                        selectDate={selectDate}
                        onDateSelector={handleDateSelector}
                        warehouseId={warehouseId}
                        onWarehouseChange={handleWarehouseChange}
                        authorizedWarehouses={authorizedWarehouses}
                        showKpiCards={visibleWidgets.kpi_cards !== false}
                        comparePreviousPeriod={comparePreviousPeriod}
                        autoRefreshInterval={autoRefreshSeconds}
                        onManualRefresh={handleManualRefresh}
                        refreshTick={refreshTick}
                        serverToday={serverToday}
                        skipInitialFetch={!prefsReady}
                    />
                    {visibleWidgets.category_shortcuts !== false && (
                        <DynamicDashboardCategories />
                    )}
                    {visibleWidgets.profitability_chart !== false && (
                        <ProfitabilityAnalysisChart
                            frontSetting={frontSetting}
                            dateRange={selectDate}
                            warehouseId={warehouseId}
                            refreshTick={refreshTick}
                            skipInitialFetch={!prefsReady}
                        />
                    )}
                    {visibleWidgets.sales_chart !== false && (
                        <ThisWeekSalePurchaseChart
                            frontSetting={frontSetting}
                            dateRange={selectDate}
                            warehouseId={warehouseId}
                            refreshTick={refreshTick}
                            skipInitialFetch={!prefsReady}
                        />
                    )}
                    {visibleWidgets.top_selling_products !== false && (
                        <TopSellingProduct
                            frontSetting={frontSetting}
                            dateRange={selectDate}
                            warehouseId={warehouseId}
                            refreshTick={refreshTick}
                            skipInitialFetch={!prefsReady}
                        />
                    )}
                    {visibleWidgets.recent_sales !== false &&
                        (getPermission(
                            allConfigData?.permissions,
                            Permissions.MANAGE_SALE
                        ) ||
                            getPermission(
                                allConfigData?.permissions,
                                Permissions.VIEW_SALES
                            )) && (
                            <RecentSale
                                frontSetting={frontSetting}
                                dateRange={selectDate}
                                warehouseId={warehouseId}
                                refreshTick={refreshTick}
                                skipInitialFetch={!prefsReady}
                            />
                        )}
                    {visibleWidgets.stock_alerts !== false && (
                        <StockAlert
                            frontSetting={frontSetting}
                            warehouseId={warehouseId}
                            refreshTick={refreshTick}
                            skipInitialFetch={!prefsReady}
                        />
                    )}
                </React.Fragment>
            </div>
        </MasterLayout>
    );
};

export default Dashboard;
