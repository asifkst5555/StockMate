import React, { Suspense, lazy, useEffect, useState } from "react";
import { connect } from "react-redux";
import { useLocation } from "react-router-dom";
import AsideDefault from "./sidebar/asideDefault";
import Header from "./header/Header";
import ActiveStoreIndicator from "./header/ActiveStoreIndicator";
import Footer from "./footer/Footer";
import AsideTopSubMenuItem from "./sidebar/asideTopSubMenuItem";
import ReportsSecondaryNav from "./navigation/ReportsSecondaryNav";
import SettingsSecondaryNav from "./navigation/SettingsSecondaryNav";
import { ROLES, Tokens, Permissions } from "../constants";
import { getPermission } from "../shared/sharedMethod";
import {
    hasPermissionAccess,
    prepareAdminMenuRoutes,
    prepareUserMenuRoutes,
} from "../config/asideConfig";
import { environment } from "../config/environment";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faBars } from "@fortawesome/free-solid-svg-icons";
import GlobalSubscriptionBanner from "./subscription-portal/GlobalSubscriptionBanner";
const CopilotWidget = lazy(() => import(/* webpackChunkName: "ai-copilot-widget" */ "./AI/CopilotWidget"));
import {
    fetchPortalSubscription,
    setQuotaExceededAlert,
    setRuntimeSubscriptionStatus,
} from "../store/action/subscriptionPortalAction";

const MasterLayout = (props) => {
    const {
        children,
        newPermissions,
        frontSetting,
        config,
        allConfigData,
        loginUser,
        portalSubscription,
        fetchPortalSubscription,
        setRuntimeSubscriptionStatus,
        setQuotaExceededAlert,
    } = props;
    const location = useLocation();
    const [isResponsiveMenu, setIsResponsiveMenu] = useState(false);
    const [isMenuCollapse, setIsMenuCollapse] = useState(false);
    const newRoutes = config && prepareUserMenuRoutes(config, allConfigData, loginUser);
    const adminRoutes = prepareAdminMenuRoutes();
    const token = localStorage.getItem(Tokens.ADMIN);

    const isReportRoute =
        loginUser.roles !== ROLES.SUPER_ADMIN &&
        (location.pathname.startsWith("/user/report") ||
            location.pathname.includes("/report-")) &&
        hasPermissionAccess(
            [
                Permissions.VIEW_OPERATIONAL_REPORTS,
                Permissions.VIEW_SALES_REPORTS,
                Permissions.VIEW_PROFIT_LOSS_REPORTS,
                Permissions.VIEW_COST_MARGIN_REPORTS,
                Permissions.VIEW_STOCK_VALUATION_REPORTS,
                Permissions.VIEW_WAREHOUSE_VALUATION_REPORTS,
                Permissions.VIEW_CUSTOMER_SUPPLIER_REPORTS,
                Permissions.EXPORT_CUSTOM_REPORTS,
                Permissions.MANAGE_REPORTS,
            ],
            config || allConfigData?.permissions || []
        );

    const canManageSettings =
        loginUser?.roles === ROLES.ADMIN ||
        getPermission(allConfigData?.permissions, Permissions.MANAGE_SETTING);

    const hasLoadedConfig = Boolean(
        allConfigData &&
            typeof allConfigData === "object" &&
            Object.keys(allConfigData).length > 0
    );
    const isAccountOwner =
        hasLoadedConfig &&
        loginUser?.roles === ROLES.ADMIN &&
        !allConfigData?.is_sub_user &&
        allConfigData?.is_account_owner !== false;

    const isSettingsRoute =
        loginUser.roles !== ROLES.SUPER_ADMIN &&
        (canManageSettings || isAccountOwner) &&
        (location.pathname === "/user/settings" ||
            location.pathname.startsWith("/user/prefixes") ||
            location.pathname.startsWith("/user/receipt-settings") ||
            location.pathname.startsWith("/user/taxes") ||
            location.pathname.startsWith("/user/pos-settings") ||
            location.pathname.startsWith("/user/pos-display-order") ||
            location.pathname.startsWith("/user/dual-screen-settings") ||
            location.pathname.startsWith("/user/payment-methods") ||
            location.pathname.startsWith("/user/backup-restore") ||
            location.pathname.startsWith("/user/dashboard-preferences") ||
            location.pathname.startsWith("/user/dashboard-customization") ||
            location.pathname.startsWith("/user/form-field-settings"));

    useEffect(() => {
        if (!token) {
            window.location.href = environment.URL + "/login";
        }
    }, []);

    useEffect(() => {
        setIsResponsiveMenu(false);
    }, [location.pathname]);

    useEffect(() => {
        if (token && isAccountOwner && !portalSubscription) {
            fetchPortalSubscription();
        }
    }, [token, isAccountOwner]);

    useEffect(() => {
        const onLifecycleSync = (event) => {
            if (event?.detail) {
                setRuntimeSubscriptionStatus(event.detail);
            }
        };
        const onQuotaExceeded = (event) => {
            if (event?.detail) {
                setQuotaExceededAlert(event.detail);
            }
        };

        window.addEventListener("subscription:lifecycle-sync", onLifecycleSync);
        window.addEventListener("subscription:quota-exceeded", onQuotaExceeded);

        return () => {
            window.removeEventListener("subscription:lifecycle-sync", onLifecycleSync);
            window.removeEventListener("subscription:quota-exceeded", onQuotaExceeded);
        };
    }, []);

    const menuClick = () => {
        setIsResponsiveMenu(!isResponsiveMenu);
    };

    const menuIconClick = () => {
        setIsMenuCollapse(!isMenuCollapse);
    };

    return (
        <div
            className={`sm-app-shell d-flex flex-row ${
                isMenuCollapse ? "sm-sidebar-is-collapsed" : ""
            }`}
        >
            <AsideDefault
                asideConfig={
                    loginUser.roles === ROLES.SUPER_ADMIN ? adminRoutes : newRoutes
                }
                frontSetting={frontSetting}
                isResponsiveMenu={isResponsiveMenu}
                menuClick={menuClick}
                menuIconClick={menuIconClick}
                isMenuCollapse={isMenuCollapse}
            />
            <div
                className={`${
                    isMenuCollapse === true ? "wrapper-res" : "wrapper"
                } sm-main-shell d-flex flex-column flex-row-fluid`}
            >
                <div className="d-flex align-items-stretch justify-content-between header sm-top-header">
                    <div className="container-fluid d-flex align-items-center justify-content-between flex-grow-1 gap-2 sm-top-header-inner">
                        <div className="sm-header-left d-flex align-items-center flex-shrink-1 overflow-hidden" style={{ minWidth: 0 }}>
                            <button
                                type="button"
                                className="btn d-flex align-items-center d-xl-none px-0 me-2 flex-shrink-0"
                                title="Show aside menu"
                                aria-label="Show aside menu"
                                onClick={menuClick}
                            >
                                <FontAwesomeIcon icon={faBars} className="fs-1" />
                            </button>
                            <AsideTopSubMenuItem
                                asideConfig={
                                    loginUser.roles === ROLES.SUPER_ADMIN
                                        ? adminRoutes
                                        : (newRoutes || [])
                                }
                                isMenuCollapse={isMenuCollapse}
                                isAdmin={loginUser.roles === ROLES.SUPER_ADMIN}
                            />
                        </div>
                        <div
                            className="d-flex align-items-center gap-2 flex-grow-1 justify-content-end sm-header-right-group"
                            style={{ minWidth: 0 }}
                        >
                            <ActiveStoreIndicator />
                            <Header newRoutes={newRoutes} />
                        </div>
                    </div>
                </div>
                {isReportRoute && <ReportsSecondaryNav />}
                {isSettingsRoute && <SettingsSecondaryNav />}
                <div
                    className={`content d-flex flex-column flex-column-fluid ${
                        isReportRoute || isSettingsRoute ? "pt-2" : "pt-7"
                    }`}
                >
                    <div className="d-flex flex-column-fluid">
                        <div className="container-fluid">
                            <GlobalSubscriptionBanner />
                            {children}
                        </div>
                    </div>
                </div>
                <div className="container-fluid">
                    <Footer
                        allConfigData={allConfigData}
                        frontSetting={frontSetting}
                    />
                </div>
            </div>
            <Suspense fallback={null}>
                <CopilotWidget />
            </Suspense>
        </div>
    );
};

const mapStateToProps = (state) => {
    const newPermissions = [];
    const { permissions, settings, frontSetting, config, allConfigData, loginUser, subscriptionPortal } =
        state;

    if (permissions) {
        permissions.forEach((permission) =>
            newPermissions.push(permission.attributes.name)
        );
    }
    return {
        newPermissions,
        settings,
        frontSetting,
        config,
        allConfigData,
        loginUser,
        portalSubscription: subscriptionPortal?.subscription,
    };
};

export default connect(mapStateToProps, {
    fetchPortalSubscription,
    setRuntimeSubscriptionStatus,
    setQuotaExceededAlert,
})(MasterLayout);

