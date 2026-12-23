import React, { Suspense, useEffect } from "react";
import { Route, Navigate, Routes } from "react-router-dom";
import { ROLES, Tokens } from "./constants";
import { ProtectedRoute } from "./shared/sharedMethod";
import { route } from "./routes";
import TopProgressBar from "./shared/components/loaders/TopProgressBar";
import ChunkErrorBoundary from "./shared/components/ChunkErrorBoundary";
import { useSelector } from "react-redux";
import { isMenuEntryAllowed } from "./config/asideConfig";
import SubscriptionAccountGuard from "./components/subscription-portal/SubscriptionAccountGuard";
import PendingRoleAssignmentPage from "./components/auth/PendingRoleAssignmentPage";

function AdminApp(props) {
    const { config } = props;
    const token = localStorage.getItem(Tokens.ADMIN);
    const { allConfigData, loginUser } = useSelector((state) => state);

    useEffect(() => {
        if (loginUser?.roles === ROLES.SUPER_ADMIN) {
            window.location.href = "/admin/dashboard";
        }
    }, [loginUser]);

    const configLoaded = Boolean(
        allConfigData &&
        typeof allConfigData === "object" &&
        Object.keys(allConfigData).length > 0
    );

    const hasValidRole = Boolean(
        allConfigData?.has_role === true ||
        (Array.isArray(allConfigData?.roles) && allConfigData.roles.length > 0) ||
        (!configLoaded && loginUser?.roles && loginUser?.has_role !== false)
    );

    const prepareRoutes = (config) => {
        const permissions = Array.isArray(config) ? config : [];
        const filterRoutes = [];
        route.forEach((routeItem) => {
            if (
                allConfigData?.is_sub_user &&
                (routeItem.path.includes("manage-subscription") ||
                    routeItem.path.includes("compare-plan"))
            ) {
                return;
            }
            if (isMenuEntryAllowed(routeItem, permissions, allConfigData, loginUser)) {
                filterRoutes.push(routeItem);
            }
        });
        return filterRoutes;
    };

    const hasExplicitPermission = (routeItem) =>
        Boolean(
            routeItem &&
                ((Array.isArray(routeItem.permission) && routeItem.permission.length > 0) ||
                    (typeof routeItem.permission === "string" && routeItem.permission !== ""))
        );

    if (token !== null && !configLoaded && (!Array.isArray(config) || config.length === 0)) {
        return <TopProgressBar isLoading={true} />;
    }

    if (token === null) {
        return <Navigate replace to="/login" />;
    }

    if (configLoaded && (!hasValidRole || allConfigData?.has_role === false)) {
        return <PendingRoleAssignmentPage mode="pending_role" />;
    }

    const routes = config && prepareRoutes(config);
    const hasExecutableRoutes = Array.isArray(routes) && routes.some((r) => hasExplicitPermission(r));

    if (configLoaded && (!routes || routes.length === 0 || !hasExecutableRoutes)) {
        return <PendingRoleAssignmentPage mode={hasValidRole ? "no_permissions" : "pending_role"} />;
    }

    const firstAllowedRoute =
        routes.find((r) => r.path === "dashboard" && hasExplicitPermission(r)) ||
        routes.find((r) => r.path === "pos" && hasExplicitPermission(r)) ||
        routes.find((r) => r.path === "sales" && hasExplicitPermission(r)) ||
        routes.find((r) => hasExplicitPermission(r) && !r.path.includes(":"));
    const fallbackAllowedPath = firstAllowedRoute ? `/user/${firstAllowedRoute.path}` : null;

    return (
        <ChunkErrorBoundary>
            <Suspense fallback={<TopProgressBar isLoading={true} />}>
                <Routes>
            <Route
                path="access-pending"
                element={
                    hasValidRole && hasExecutableRoutes && fallbackAllowedPath ? (
                        <Navigate replace to={fallbackAllowedPath} />
                    ) : (
                        <PendingRoleAssignmentPage mode="pending_role" />
                    )
                }
            />
            {routes.map((route, index) => {
                return route.ele ? (
                    <Route
                        key={index}
                        exact={true}
                        path={route.path}
                        element={
                            token !== null ? (
                                <ProtectedRoute
                                    allConfigData={allConfigData}
                                    route={route.path}
                                >
                                    {route.path.startsWith("manage-subscription") || route.path.startsWith("compare-plan") ? (
                                        <SubscriptionAccountGuard>{route.ele}</SubscriptionAccountGuard>
                                    ) : route.ele}
                                </ProtectedRoute>
                            ) : (
                                <Navigate replace to={"/login"} />
                            )
                        }
                    />
                ) : null;
            })}
            <Route
                path="*"
                element={
                    <PendingRoleAssignmentPage
                        mode="access_denied"
                        fallbackPath={fallbackAllowedPath}
                    />
                }
            />
                </Routes>
            </Suspense>
        </ChunkErrorBoundary>
    );
}

export default AdminApp;
