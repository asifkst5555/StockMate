import React, { Suspense, useEffect } from "react";
import { Route, Navigate, Routes } from "react-router-dom";
import { ROLES, Tokens } from "./constants";
import { ProtectedRoute } from "./shared/sharedMethod";
import { adminRoute } from "./adminRoutes";
import { useSelector } from "react-redux";
import TopProgressBar from "./shared/components/loaders/TopProgressBar";
import ChunkErrorBoundary from "./shared/components/ChunkErrorBoundary";

function SuperAdminApp() {
    const token = localStorage.getItem(Tokens.ADMIN);
    const { loginUser } = useSelector((state) => state);

    useEffect(() => {
        if (loginUser?.roles !== ROLES.SUPER_ADMIN) {
            window.location.href = "/login";
        }
    }, [loginUser]);

    return (
        <ChunkErrorBoundary>
            <Suspense fallback={<TopProgressBar isLoading={true} />}>
                <Routes>
            {adminRoute.map((route, index) => {
                return route.ele ? (
                    <Route
                        key={index}
                        exact={true}
                        path={route.path}
                        element={
                            token !== null ? (
                                <ProtectedRoute route={route.path}>
                                    {route.ele}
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

export default SuperAdminApp;
