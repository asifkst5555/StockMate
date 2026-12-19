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
import { fetchAllWarehouses } from "../../../store/action/warehouseAction";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import { fetchSuppliersReport, suppliersPdfAction } from "../../../store/action/suppliersReportAction";
import { useNavigate } from "react-router";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faFilePdf } from "@fortawesome/free-solid-svg-icons";
import DocumentActionMenu from "../../../shared/documents/DocumentActionMenu";

const SuppliersReport = (props) => {
    const {
        isLoading,
        totalRecord,
        fetchAllWarehouses,
        frontSetting,
        fetchSuppliersReport,
        allSupplierReport,
        allConfigData,
        suppliersPdfAction
    } = props;
    const navigate = useNavigate();
    const currencySymbol =
        frontSetting &&
        frontSetting.value &&
        frontSetting.value.currency_symbol;

    useEffect(() => {
        fetchAllWarehouses();
    }, []);

    const itemsValue =
        currencySymbol &&
        allSupplierReport.length >= 0 &&
        allSupplierReport.map((report) => ({
            name: report.name,
            phone: report.phone,
            purchase: report.purchases_count,
            total_amount: report.total_grand_amount,
            id: report.id,
            currency: currencySymbol,
        }));

    const onChange = (filter) => {
        fetchSuppliersReport(filter, true);
    };

    const onReportsClick = (item) => {
        const id = item.id;
        navigate("/user/report/suppliers/details/" + id);
    };

    const onPdfClick = (item) => {
        const id = item.id;
        suppliersPdfAction(id);
    };

    const columns = [
        {
            name: getFormattedMessage("globally.input.name.label"),
            sortField: "name",
            sortable: true,
            cell: (row) => {
                return (
                    <span className="badge bg-light-danger">
                        <span>{row.name}</span>
                    </span>
                );
            },
        },
        {
            name: getFormattedMessage("globally.input.phone-number.label"),
            selector: (row) => row.phone,
            sortField: "phone",
            sortable: false,
        },
        {
            name: getFormattedMessage("purchases.title"),
            selector: (row) => row.purchase,
            sortField: "purchase",
            sortable: false,
            cell: (row) => {
                return (
                    <span className="text-center w-25">{row.purchase}</span>
                );
            }
        },
        {
            name: getFormattedMessage("pos-total-amount.title"),
            selector: (row) =>
                currencySymbolHandling(
                    allConfigData,
                    row.currency,
                    row.total_amount
                ),
            sortField: "total_amount",
            sortable: false,
        },
        {
            name: getFormattedMessage("react-data-table.action.column.label"),
            right: true,
            ignoreRowClick: true,
            allowOverflow: true,
            button: true,
            width: "210px",
            style: {
                justifyContent: "start",
            },
            cell: (row) => (
                <div className="d-flex align-items-center gap-2">
                    <button
                        type="button"
                        className="btn btn-sm btn-outline-primary"
                        onClick={() => navigate("/user/suppliers/" + row.id + "/ledger")}
                    >
                        Ledger
                    </button>
                    {row.purchase > 0 ? (
                        <>
                            <button
                                className="btn btn-sm btn-primary"
                                variant="primary"
                                onClick={() => onPdfClick(row)}
                            >
                                <FontAwesomeIcon icon={faFilePdf} />
                            </button>
                            <button
                                className="btn btn-sm btn-primary"
                                variant="primary"
                                onClick={() => onReportsClick(row)}
                            >
                                {getFormattedMessage("reports.title")}
                            </button>
                        </>
                    ) : null}
                </div>
            ),
        },
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("supplier.report.title")} />
            <div className="pt-md-7">
                <ReactDataTable
                    columns={columns}
                    items={itemsValue}
                    onChange={onChange}
                    isLoading={isLoading}
                    totalRows={totalRecord}
                />
                <div className="d-flex justify-content-end mt-3">
                    <DocumentActionMenu
                        documentType="report"
                        allowThermal={false}
                        currencySymbol={currencySymbol || "৳"}
                        label="Print / PDF Suppliers Report"
                        documentData={{
                            title: "SUPPLIERS REPORT",
                            date: new Date().toISOString().slice(0, 10),
                            store: {
                                name: frontSetting?.value?.company_name || frontSetting?.value?.store_name || "",
                                address: frontSetting?.value?.address || "",
                                phone: frontSetting?.value?.phone || "",
                            },
                            columns: [
                                { key: "name", label: "Supplier" },
                                { key: "phone", label: "Phone" },
                                { key: "total_purchase", label: "Purchases", align: "right" },
                                { key: "total_amount", label: "Total Amount", align: "right" },
                            ],
                            rows: (allSupplierReport || []).map((s) => ({
                                name: s.name || "",
                                phone: s.phone || "—",
                                total_purchase: s.total_purchase ?? 0,
                                total_amount: currencySymbolHandling(
                                    allConfigData,
                                    currencySymbol || "৳",
                                    s.total_amount ?? 0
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
        warehouses,
        frontSetting,
        allSupplierReport,
        allConfigData,
    } = state;
    return {
        isLoading,
        totalRecord,
        warehouses,
        frontSetting,
        allSupplierReport,
        allConfigData,
    };
};

export default connect(mapStateToProps, {
    fetchAllWarehouses,
    fetchSuppliersReport,
    suppliersPdfAction
})(SuppliersReport);
