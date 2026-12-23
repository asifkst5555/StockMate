import React from "react";
import { getFormattedMessage, placeholderText } from "../../../shared/sharedMethod";
import TabTitle from '../../../shared/tab-title/TabTitle';
import MasterLayout from "../../MasterLayout";
import SettingSidebar from "./SettingSidebar";
import SystemSettings from "./SystemSettings";

const Settings = () => {
    return (
        <MasterLayout>
            <TabTitle title={placeholderText("settings.system-settings.title")} />
            <div className="sm-settings-page">
                <div className="sm-settings-card">
                    <div className="sm-settings-card__header">
                        <div>
                            <h1 className="sm-settings-header__title">
                                {getFormattedMessage("settings.system-settings.title") || "Platform Settings"}
                            </h1>
                            <p className="sm-settings-header__subtitle">
                                Manage platform branding, global currencies, country defaults, email security, and cache controls.
                            </p>
                        </div>
                    </div>
                    <div className="sm-settings-card__body">
                        <div className="sm-admin-settings-layout">
                            <SettingSidebar />
                            <div className="flex-grow-1 min-w-0">
                                <SystemSettings />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </MasterLayout>
    );
};

export default Settings;
