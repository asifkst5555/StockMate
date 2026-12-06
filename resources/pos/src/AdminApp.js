import React, { Suspense, useEffect } from "react";
import { Route, Navigate, Routes } from "react-router-dom";
import { ROLES, Tokens } from "./constants";
import { ProtectedRoute } from "./shared/sharedMethod";
import { route } from "./routes";
import TopProgressBar from "./shared/components/loaders/TopProgressBar";
import ChunkErrorBoundary from "./shared/components/ChunkErrorBoundary";
import { useSelector } from "react-redux";
import SubscriptionAccountGuard from "./components/subscription-portal/SubscriptionAccountGuard";

function AdminApp(props) {
    const { config } = props;
    const token = localStorage.getItem(Tokens.ADMIN);
    const { allConfigData, loginUser } = useSelector((state) => state);

    useEffect(() => {
        if (loginUser?.roles === ROLES.SUPER_ADMIN) {
            window.location.href = "/admin/dashboard";
        }
    }, [loginUser]);

    const prepareRoutes = (config) => {
        const permissions = config;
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

    if (config.length === 0 && token !== null) {
        return <TopProgressBar />;
    }

    const routes = config && prepareRoutes(config);

    return (
        <ChunkErrorBoundary>
            <Suspense fallback={<TopProgressBar isLoading={true} />}>
                <Routes>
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
            <Route path="*" element={<Navigate replace to={"/login"} />} />
                </Routes>
            </Suspense>
        </ChunkErrorBoundary>
    );
}

export default AdminApp;
