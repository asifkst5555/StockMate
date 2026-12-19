import React, { Suspense, useEffect } from "react";
import { Route, Navigate, Routes } from "react-router-dom";
import { ROLES, Tokens } from "./constants";
import { ProtectedRoute } from "./shared/sharedMethod";
import { route } from "./routes";
import TopProgressBar from "./shared/components/loaders/TopProgressBar";
import ChunkErrorBoundary from "./shared/components/ChunkErrorBoundary";
import { useSelector } from "react-redux";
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
        let filterRoutes = [];
        route.forEach((route) => {
            if (loginUser.roles !== ROLES.ADMIN && route.path === "store") return;
            if (loginUser.roles !== ROLES.ADMIN && route.path === "payment-methods") return;
            if (route.superAdminOnly && loginUser?.roles !== ROLES.SUPER_ADMIN) return;
            if (route.featureKey && loginUser?.roles !== ROLES.SUPER_ADMIN) {
                if (allConfigData?.is_expired || allConfigData?.entitlements?.[route.featureKey] !== true) {
                    return;
                }
            }
            if (
                allConfigData?.is_sub_user &&
                (route.path.includes("manage-subscription") || route.path.includes("compare-plan"))
            ) return;
            if (
                (permissions && permissions.indexOf(route.permission) !== -1) ||
                route.permission === ""
            ) {
                filterRoutes.push(route);
            }
        });
        return filterRoutes;
    };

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
    const hasExecutableRoutes = Array.isArray(routes) && routes.some((r) => r.permission !== "");

    if (configLoaded && (!routes || routes.length === 0 || !hasExecutableRoutes)) {
        return <PendingRoleAssignmentPage mode={hasValidRole ? "no_permissions" : "pending_role"} />;
    }

    const firstAllowedRoute = routes.find((r) => r.permission !== "" && !r.path.includes(":"));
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
