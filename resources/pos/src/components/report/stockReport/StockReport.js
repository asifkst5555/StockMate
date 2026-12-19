import React, { useEffect, useState } from "react";
import MasterLayout from "../../MasterLayout";
import TabTitle from "../../../shared/tab-title/TabTitle";
import {
    currencySymbolHandling,
    getFormattedMessage,
    placeholderText,
} from "../../../shared/sharedMethod";
import ReactDataTable from "../../../shared/table/ReactDataTable";
import { connect } from "react-redux";
import { fetchAllWarehouses } from "../../../store/action/warehouseAction";
import { stockReportAction } from "../../../store/action/stockReportAction";
import { totalStockReportExcel } from "../../../store/action/totalStockReportExcel";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import { useNavigate } from "react-router";
import useSelectedWarehouse from "../../../utils/useSelectedWarehouse";
import ReportCustomizationPanel from "../../../shared/reports/ReportCustomizationPanel";

const StockReport = (props) => {
    const {
        isLoading,
        totalRecord,
        stockReports,
        fetchAllWarehouses,
        totalStockReportExcel,
        frontSetting,
        warehouses,
        stockReportAction,
        allConfigData,
    } = props;
    const navigate = useNavigate();
    const { selectedWarehouseId } = useSelectedWarehouse();
    const [isWarehouseValue, setIsWarehouseValue] = useState(false);
    const currencySymbol =
        frontSetting &&
        frontSetting.value &&
        frontSetting.value.currency_symbol;

    useEffect(() => {
        const wid =
            selectedWarehouseId && selectedWarehouseId !== "all"
                ? selectedWarehouseId
                : frontSetting?.value?.default_warehouse;
        stockReportAction(wid);
    }, [frontSetting, selectedWarehouseId]);

    useEffect(() => {
        fetchAllWarehouses();
    }, []);

    useEffect(() => {
        if (isWarehouseValue === true) {
            const wid =
                selectedWarehouseId && selectedWarehouseId !== "all"
                    ? selectedWarehouseId
                    : frontSetting?.value?.default_warehouse;
            totalStockReportExcel(wid, setIsWarehouseValue);
            setIsWarehouseValue(false);
        }
    }, [isWarehouseValue, selectedWarehouseId]);

    const itemsValue =
        currencySymbol &&
        stockReports.length >= 0 &&
        stockReports.map((stockReport) => ({
            code: stockReport.attributes.product.code,
            name: stockReport.attributes.product.name,
            product_category_name: stockReport.attributes.product_category_name,
            product_cost: stockReport.attributes.product.product_cost,
            product_price: stockReport.attributes.product.product_price,
            product_unit: stockReport.attributes.product_unit_name,
            current_stock: stockReport.attributes.quantity,
            id: stockReport.attributes.product_id,
            currency: currencySymbol,
        }));

    const onChange = (filter) => {
        const wid =
            selectedWarehouseId && selectedWarehouseId !== "all"
                ? selectedWarehouseId
                : frontSetting?.value?.default_warehouse;
        stockReportAction(wid, filter);
    };

    const onExcelClick = () => {
        setIsWarehouseValue(true);
    };

    const onReportsClick = (item) => {
        const id = item.id;
        navigate("/user/report/report-detail-stock/" + id);
    };

    const columns = [
        {
            name: getFormattedMessage("globally.code.label"),
            sortField: "code",
            sortable: false,
            cell: (row) => {
                return (
                    <span className="badge bg-light-danger">
                        <span>{row.code}</span>
                    </span>
                );
            },
        },
        {
            name: getFormattedMessage("globally.input.name.label"),
            selector: (row) => row.name,
            sortField: "name",
            sortable: false,
        },
        {
            name: getFormattedMessage("product.product-details.category.label"),
            selector: (row) => row.product_category_name,
            sortField: "product_category_name",
            sortable: false,
        },
        {
            name: getFormattedMessage("product.product-details.cost.label"),
            selector: (row) =>
                currencySymbolHandling(
                    allConfigData,
                    row.currency,
                    row.product_cost
                ),
            sortField: "product_cost",
            sortable: false,
        },
        {
            name: getFormattedMessage("price.title"),
            selector: (row) =>
                currencySymbolHandling(
                    allConfigData,
                    row.currency,
                    row.product_price
                ),
            sortField: "product_price",
            sortable: false,
        },
        {
            name: getFormattedMessage("current.stock.label"),
            sortField: "current_stock",
            sortable: false,
            cell: (row) => {
                return (
                    <div>
                        <div className="badge bg-light-info me-2">
                            <span>{row.current_stock}</span>
                        </div>

                        <span className="badge bg-light-success me-2">
                            <span>{row.product_unit}</span>
                        </span>
                    </div>
                );
            },
        },
        {
            name: getFormattedMessage("react-data-table.action.column.label"),
            right: true,
            ignoreRowClick: true,
            allowOverflow: true,
            button: true,
            width: "115px",
            cell: (row) => (
                <button
                    className="btn btn-sm btn-primary"
                    variant="primary"
                    onClick={() => onReportsClick(row)}
                >
                    {getFormattedMessage("reports.title")}
                </button>
            ),
        },
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("stock.reports.title")} />
            <div className="pt-2">
                <ReactDataTable
                    columns={columns}
                    items={itemsValue}
                    onChange={onChange}
                    isLoading={isLoading}
                    totalRows={totalRecord}
                    isEXCEL={itemsValue && itemsValue.length > 0}
                    onExcelClick={onExcelClick}
                />
                <ReportCustomizationPanel
                    module="stock"
                    title="STOCK REPORT"
                    currencySymbol={frontSetting?.value?.currency_symbol || "৳"}
                    columns={[
                        { key: "code", label: "Code", type: "string" },
                        { key: "product_name", label: "Product", type: "string" },
                        { key: "warehouse_name", label: "Warehouse", type: "string" },
                        { key: "quantity", label: "Quantity", type: "number", align: "right" },
                        { key: "product_price", label: "Price", type: "currency", align: "right" },
                    ]}
                    rows={(Array.isArray(stockReports) ? stockReports : []).map((item) => ({
                        code: item.attributes?.code || item.code || "",
                        product_name: item.attributes?.name || item.name || "",
                        warehouse_name: item.attributes?.warehouse_name || "",
                        quantity: Number(item.attributes?.stock?.quantity ?? item.current_stock ?? 0),
                        product_price: Number(item.attributes?.product_price ?? 0),
                    }))}
                />
            </div>
        </MasterLayout>
    );
};
const mapStateToProps = (state) => {
    const {
        isLoading,
        totalRecord,
        warehouses,
        frontSetting,
        stockReports,
        allConfigData,
    } = state;
    return {
        isLoading,
        totalRecord,
        warehouses,
        frontSetting,
        stockReports,
        allConfigData,
    };
};

export default connect(mapStateToProps, {
    fetchAllWarehouses,
    totalStockReportExcel,
    stockReportAction,
})(StockReport);
