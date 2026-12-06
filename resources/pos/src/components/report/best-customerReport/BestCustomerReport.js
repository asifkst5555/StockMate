import React, { useEffect } from "react";
import MasterLayout from "../../MasterLayout";
import TabTitle from "../../../shared/tab-title/TabTitle";
import {
    currencySymbolHandling,
    getFormattedMessage,
    placeholderText,
} from "../../../shared/sharedMethod";
import ReactDataTable from "../../../shared/table/ReactDataTable";
import { connect } from "react-redux";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import {
    bestCustomerReportAction,
    bestCustomerPdfAction,
} from "../../../store/action/bestCustomerReport";
import DocumentActionMenu from "../../../shared/documents/DocumentActionMenu";

const BestCustomerReport = (props) => {
    const {
        isLoading,
        totalRecord,
        frontSetting,
        bestCustomerReportAction,
        bestCustomer,
        bestCustomerPdfAction,
        allConfigData,
    } = props;

    const currencySymbol =
        frontSetting &&
        frontSetting.value &&
        frontSetting.value.currency_symbol;

    const itemsValue =
        bestCustomer?.top_customers &&
        bestCustomer?.top_customers?.length >= 0 &&
        bestCustomer?.top_customers?.map((report) => ({
            name: report && report.name,
            phone: report && report.phone,
            email: report && report.email,
            grand_total: report && report.grand_total,
            sales_count: report && report.sales_count,
            currency: currencySymbol,
        }));

    const onChange = (filter) => {
        bestCustomerReportAction(filter, true);
    };

    // onClick pdf function
    const onReportPdfClick = () => {
        bestCustomerPdfAction();
    };

    const columns = [
        {
            name: getFormattedMessage("globally.input.name.label"),
            sortField: "name",
            sortable: false,
            cell: (row) => {
                return (
                    <span className="badge bg-light-danger">
                        <span>{row.name}</span>
                    </span>
                );
            },
        },
        {
            name: getFormattedMessage("pos-sale.detail.Phone.info"),
            selector: (row) => row.phone,
            sortField: "phone",
            sortable: false,
        },
        {
            name: getFormattedMessage("globally.input.email.label"),
            selector: (row) => row.email,
            sortField: "email",
            sortable: false,
        },
        {
            name: getFormattedMessage("total.sales.title"),
            sortField: "sales",
            sortable: false,
            selector: (row) => row.sales_count,
        },
        {
            name: getFormattedMessage("pos-total-amount.title"),
            selector: (row) =>
                currencySymbolHandling(
                    allConfigData,
                    row.currency,
                    row.grand_total
                ),
            sortField: "grand_total",
            sortable: false,
        },
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("best-customer.report.title")} />
            <div className="pt-md-7">
                <ReactDataTable
                    subHeader={true}
                    isShowSearch={true}
                    items={itemsValue}
                    columns={columns}
                    onChange={onChange}
                    isLoading={isLoading}
                    totalRows={totalRecord}
                    isReportPdf={bestCustomer?.top_customers?.length > 0 ? true : false}
                    onReportPdfClick={onReportPdfClick}
                />
                <div className="d-flex justify-content-end mt-3">
                    <DocumentActionMenu
                        documentType="report"
                        allowThermal={false}
                        currencySymbol={currencySymbol || "৳"}
                        label="Print / PDF Report"
                        onLegacyPdfDownload={onReportPdfClick}
                        documentData={{
                            title: "BEST CUSTOMERS REPORT",
                            date: new Date().toISOString().slice(0, 10),
                            store: {
                                name: frontSetting?.value?.company_name || frontSetting?.value?.store_name || "",
                                address: frontSetting?.value?.address || "",
                                phone: frontSetting?.value?.phone || "",
                            },
                            columns: [
                                { key: "name", label: "Customer" },
                                { key: "phone", label: "Phone" },
                                { key: "sales_count", label: "Total Sales", align: "right" },
                                { key: "total_amount", label: "Total Amount", align: "right" },
                            ],
                            rows: (bestCustomer?.top_customers || []).map((c) => ({
                                name: c.name,
                                phone: c.phone || "—",
                                sales_count: c.sales_count ?? 0,
                                total_amount: currencySymbolHandling(
                                    allConfigData,
                                    currencySymbol || "৳",
                                    c.grand_total ?? 0
                                ),
                            })),
                        }}
                    />
                </div>
            </div>
        </MasterLayout>
    );
};
const mapStateToProps = (state) => {
    const {
        isLoading,
        totalRecord,
        frontSetting,
        bestCustomer,
        allConfigData,
    } = state;
    return {
        isLoading,
        totalRecord,
        frontSetting,
        bestCustomer,
        allConfigData,
    };
};

export default connect(mapStateToProps, {
    bestCustomerReportAction,
    bestCustomerPdfAction,
})(BestCustomerReport);
