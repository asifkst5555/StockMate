import React, { useState } from 'react';
import { useSelector } from 'react-redux';
import moment from 'moment';
import MasterLayout from '../MasterLayout';
import TabTitle from '../../shared/tab-title/TabTitle';
import TodaySalePurchaseCount from './TodaySalePurchaseCount';
import RecentSale from './RecentSale';
import TopSellingProduct from './TopSellingProduct';
import { getPermission, placeholderText } from '../../shared/sharedMethod';
import ThisWeekSalePurchaseChart from "./ThisWeekSalePurchaseChart";
import ProfitabilityAnalysisChart from "./ProfitabilityAnalysisChart";
import StockAlert from "./StockAlert";
import DynamicDashboardCategories from "./DynamicDashboardCategories";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import { dateFormat, Permissions } from '../../constants';

const Dashboard = () => {
    const { frontSetting, allConfigData } = useSelector( state => state );
    const [selectDate, setSelectDate] = useState({
        start_date: moment().locale('en').startOf('month').format(dateFormat.NATIVE),
        end_date: moment().locale('en').format(dateFormat.NATIVE),
    });
    const [warehouseId, setWarehouseId] = useState('all');

    const handleDateSelector = (dateObj) => {
        if (dateObj?.params && dateObj.params.start_date && dateObj.params.end_date) {
            setSelectDate(dateObj.params);
        } else {
            setSelectDate({
                start_date: moment().locale('en').startOf('month').format(dateFormat.NATIVE),
                end_date: moment().locale('en').format(dateFormat.NATIVE),
            });
        }
    };

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText( 'dashboard.title' )} />
            <TodaySalePurchaseCount
                frontSetting={frontSetting}
                selectDate={selectDate}
                onDateSelector={handleDateSelector}
                warehouseId={warehouseId}
                onWarehouseChange={setWarehouseId}
            />
            <DynamicDashboardCategories />
            <ProfitabilityAnalysisChart
                frontSetting={frontSetting}
                dateRange={selectDate}
                warehouseId={warehouseId}
            />
            <ThisWeekSalePurchaseChart frontSetting={frontSetting} />
            <TopSellingProduct frontSetting={frontSetting} />
            {getPermission(allConfigData?.permissions, Permissions.MANAGE_SALE) && <RecentSale frontSetting={frontSetting} />}
            <StockAlert frontSetting={frontSetting} />
        </MasterLayout>
    )
}

export default Dashboard;
