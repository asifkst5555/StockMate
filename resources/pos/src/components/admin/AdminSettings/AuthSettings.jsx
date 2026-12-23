import React from "react";
import { placeholderText } from "../../../shared/sharedMethod";
import TabTitle from '../../../shared/tab-title/TabTitle';
import MasterLayout from "../../MasterLayout";
import SettingSidebar from "./SettingSidebar";
import AuthSecuritySettings from "./AuthSecuritySettings";

const AuthSettings = () => {
    return (
        <MasterLayout>
            <TabTitle title={placeholderText("auth-security.title")} />
            <div className="sm-settings-page">
                <div className="sm-settings-card">
                    <div className="sm-settings-card__body">
                        <div className="sm-admin-settings-layout">
                            <SettingSidebar />
                            <div className="flex-grow-1 min-w-0">
                                <AuthSecuritySettings />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </MasterLayout>
    );
};

export default AuthSettings;
