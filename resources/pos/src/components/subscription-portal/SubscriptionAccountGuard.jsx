import React from "react";
import { useSelector } from "react-redux";
import { ROLES } from "../../constants";
import { getFormattedMessage } from "../../shared/sharedMethod";

export const SubscriptionAccountAccessView = ({ loginUser, allConfigData, children }) => {
    const isSuperAdmin = loginUser?.roles === ROLES.SUPER_ADMIN;
    const hasResolvedSubuserStatus = Object.prototype.hasOwnProperty.call(
        allConfigData || {},
        "is_sub_user"
    );
    const isAccountOwner =
        loginUser?.roles === ROLES.ADMIN &&
        hasResolvedSubuserStatus &&
        allConfigData.is_sub_user === false;

    if (!isSuperAdmin && !isAccountOwner) {
        return (
            <div className="container py-5" role="alert" aria-live="polite">
                <div className="alert alert-warning mb-0">
                    <i className="fa fa-lock me-2" />
                    {getFormattedMessage("subscription.portal.permissionDenied")}
                </div>
            </div>
        );
    }

    return children;
};

const SubscriptionAccountGuard = ({ children }) => {
    const { loginUser, allConfigData } = useSelector((state) => state);
    return (
        <SubscriptionAccountAccessView loginUser={loginUser} allConfigData={allConfigData}>
            {children}
        </SubscriptionAccountAccessView>
    );
};

export default SubscriptionAccountGuard;
