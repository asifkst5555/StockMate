import React, { useEffect, useState } from "react";
import MasterLayout from "../MasterLayout";
import { connect } from "react-redux";
import moment from "moment";
import ReactDataTable from "../../shared/table/ReactDataTable";
import ActionDropDownButton from "../../shared/action-buttons/ActionDropDownButton";
import TabTitle from "../../shared/tab-title/TabTitle";
import { fetchPurchases } from "../../store/action/purchaseAction";
import DeletePurchase from "./DeletePurchase";
import {
    currencySymbolHandling,
    getFormattedDate,
    getPermission,
    paymentMethodName,
    placeholderText,
} from "../../shared/sharedMethod";
import { getFormattedMessage } from "../../shared/sharedMethod";
import { purchasePdfAction } from "../../store/action/purchasePdfAction";
import PurchasePaymentModal from "./PurchasePaymentModal";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import { useNavigate } from "react-router";
import { Permissions } from "../../constants";
import { fetchPaymentMethods } from "../../store/action/paymentMethodAction";
import LifecycleStatusBadge from "../../shared/lifecycle/LifecycleStatusBadge";

const Product = (props) => {
    const {
        fetchPurchases,
        purchases,
        totalRecord,
        isLoading,
        purchasePdfAction,
        frontSetting,
        allConfigData,
        isCallFetchDataApi,
        fetchPaymentMethods,
        paymentMethods
    } = props;
    const navigate = useNavigate();
    const [deleteModel, setDeleteModel] = useState(false);
    const [isDelete, setIsDelete] = useState(null);
    const [isShowPaymentModel, setIsShowPaymentModel] = useState(false);
    const [selectedPurchaseRow, setSelectedPurchaseRow] = useState(null);
    const [lastFilter, setLastFilter] = useState({});
    const currencySymbol =
        frontSetting &&
        frontSetting.value &&
        frontSetting.value.currency_symbol;
    const [tableArray, setTableArray] = useState([]);

    useEffect(() => {
        fetchPaymentMethods();
    }, []);

    const onClickDeleteModel = (isDelete = null) => {
        setDeleteModel(!deleteModel);
        setIsDelete(isDelete);
    };

    const onChange = (filter) => {
        setLastFilter(filter || {});
        fetchPurchases(filter, true);
    };

    const goToEditProduct = (item) => {
        const id = item.id;
        navigate("/user/purchases/edit/" + id);
    };

    const goToDetailScreen = (ProductId) => {
        navigate("/user/purchases/detail/" + ProductId);
    };

    const onShowPaymentClick = (item = null) => {
        if (item && item.id) {
            setSelectedPurchaseRow(item);
            setIsShowPaymentModel(true);
            return;
        }
        setIsShowPaymentModel(false);
        setSelectedPurchaseRow(null);
    };

    const onCreatePaymentClick = (item = null) => {
        if (item && item.id) {
            setSelectedPurchaseRow(item);
            setIsShowPaymentModel(true);
        }
    };

    //onClick pdf function
    const onPdfClick = (id) => {
        purchasePdfAction(id);
    };

    const normalizedPaymentMethods = Array.isArray(paymentMethods)
        ? paymentMethods
        : Array.isArray(paymentMethods?.data)
        ? paymentMethods.data
        : [];

    const itemsValue =
        Array.isArray(purchases) &&
        purchases.map((purchase) => {
            let paid = 0;
            let due = 0;
            let partial = 0;

            const status = purchase.attributes.payment_status == null ? 2 : purchase.attributes.payment_status;
            const returnCredit = Number(purchase.attributes.return_credit_amount ?? 0);
            const hasExplicitCashPaid = purchase.attributes.paid_amount != null || purchase.attributes.partial_amount != null;
            const recordedPaid = Number(purchase.attributes.paid_amount ?? purchase.attributes.partial_amount ?? 0);

            if (status == 1) {
                paid = hasExplicitCashPaid ? recordedPaid : Math.max(0, Number(purchase.attributes.grand_total || 0) - returnCredit);
                due = purchase.attributes.due_amount != null
                    ? Number(purchase.attributes.due_amount)
                    : Math.max(0, Number(purchase.attributes.grand_total || 0) - paid - returnCredit);
                partial = 0;
            } else if (status == 2) {
                paid = 0;
                due = purchase.attributes.due_amount != null
                    ? Number(purchase.attributes.due_amount)
                    : Number(purchase.attributes.grand_total || 0);
                partial = 0;
            } else if (status == 3) {
                partial = recordedPaid;
                paid = partial;
                due = purchase.attributes.due_amount != null
                    ? Number(purchase.attributes.due_amount)
                    : Math.max(0, Number(purchase.attributes.grand_total || 0) - partial - returnCredit);
            }
            return {
                reference_code: purchase.attributes.reference_code,
                supplier_id: purchase.attributes.supplier_id,
                supplier: purchase.attributes.supplier_name,
                warehouse: purchase.attributes.warehouse_name,
                status: purchase.attributes.status,
                paid: paid,
                due: due,
                payment_status: purchase.attributes.payment_status ? purchase.attributes.payment_status : 2,
                payment_type: purchase.attributes.payment_type,
                payment_type_name: {
                    value: purchase.attributes.payment_type,
                    label: paymentMethodName(normalizedPaymentMethods, purchases && purchase.attributes)
                },
                date: getFormattedDate(
                    purchase.attributes.date,
                    allConfigData && allConfigData
                ),
                time: moment(purchase.attributes.created_at).format("LT"),
                grand_total: purchase.attributes.grand_total,
                currency: currencySymbol || "",
                id: purchase.id,
                is_return: purchase.attributes.is_return,
                lifecycle_state: purchase.attributes.lifecycle_state || "posted",
                lifecycle_reason: purchase.attributes.lifecycle_reason || null,
            };
        });

    useEffect(() => {
        const activeItems = itemsValue.filter(
            (item) => !["voided", "reversed", "draft"].includes(String(item.lifecycle_state || "posted"))
        );
        const grandTotalSum = () => {
            let x = 0;
            activeItems.length &&
                activeItems.map((item) => {
                    x = x + Number(item.grand_total);
                    return x;
                });
            return x;
        };
        const sumField = (field) => {
            return activeItems.reduce((acc, item) => acc + Number(item[field] || 0), 0);
        };
        if (purchases.length) {
            const newObject = itemsValue.length && {
                date: "",
                time: "",
                reference_code: "Total",
                customer_name: "",
                warehouse_name: "",
                status: "",
                payment_status: "",
                payment_type: "",
                grand_total: grandTotalSum(itemsValue),
                paid: sumField("paid"),
                due: sumField("due"),
                id: "totalRows",
                payment: "",
                currency: currencySymbol || "",
            };
            const newItemValue =
                itemsValue.length && newObject && itemsValue.concat(newObject);
            const latestArray = newItemValue && newItemValue.map((item) => item);
            newItemValue && newItemValue.length && setTableArray(latestArray);
        }
    }, [purchases, currencySymbol, paymentMethods, allConfigData]);

    useEffect(() => {
        if (purchases.length === 0) {
            setTableArray([]);
        }
    }, [purchases]);

    const onCreatePurchaseReturnClick = (item) => {
        const id = item.id;
        navigate(
            item.is_return === 1
                ? "/user/purchases/return/edit/" + id
                : "/user/purchases/return/" + id
        );
    };

    const columns = [
        {
            name: getFormattedMessage("globally.detail.reference"),
            sortField: "reference_code",
            sortable: true,
            cell: (row) => {
                return row.reference_code === "Total" ? (
                    <span className="fw-bold fs-4">
                        {getFormattedMessage("pos-total.title")}
                    </span>
                ) : (
                    <span className="badge bg-light-danger">
                        <span>{row.reference_code}</span>
                    </span>
                );
            },
        },
        {
            name: getFormattedMessage("supplier.title"),
            selector: (row) => row.supplier,
            sortField: "supplier",
            sortable: false,
        },
        {
            name: getFormattedMessage("warehouse.title"),
            selector: (row) => row.warehouse,
            sortField: "warehouse",
            sortable: false,
        },
        {
            name: getFormattedMessage("globally.detail.status"),
            sortField: "status",
            sortable: false,
            cell: (row) => {
                return (
                    (row.status == 1 && (
                        <span className="badge bg-light-success">
                            <span>
                                {getFormattedMessage(
                                    "status.filter.received.label"
                                )}
                            </span>
                        </span>
                    )) ||
                    (row.status == 2 && (
                        <span className="badge bg-light-primary">
                            <span>
                                {getFormattedMessage(
                                    "status.filter.pending.label"
                                )}
                            </span>
                        </span>
                    )) ||
                    (row.status == 3 && (
                        <span className="badge bg-light-warning">
                            <span>
                                {getFormattedMessage(
                                    "status.filter.ordered.label"
                                )}
                            </span>
                        </span>
                    ))
                );
            },
        },
        {
            name: "Lifecycle",
            sortable: false,
            cell: (row) =>
                row.reference_code === "Total" ? null : (
                    <LifecycleStatusBadge record={row} mode="transaction" />
                ),
        },
        {
            name: getFormattedMessage("globally.detail.grand.total"),
            sortField: "grand_total",
            cell: (row) => {
                return row.reference_code === "Total" ? (
                    <span className="fw-bold fs-4">
                        {currencySymbolHandling(
                            allConfigData,
                            row.currency,
                            row.grand_total
                        )}
                    </span>
                ) : (
                    <span>
                        {currencySymbolHandling(
                            allConfigData,
                            row.currency,
                            row.grand_total
                        )}
                    </span>
                );
            },
            sortable: true,
        },
        {
            name: getFormattedMessage("globally.detail.paid"),
            sortField: "paid",
            cell: (row) => {
                return row.reference_code === "Total" ? (
                    <span className="fw-bold fs-4">
                        {currencySymbolHandling(
                            allConfigData,
                            row.currency,
                            row.paid
                        )}
                    </span>
                ) : (
                    <span>
                        {currencySymbolHandling(
                            allConfigData,
                            row.currency,
                            row.paid
                        )}
                    </span>
                );
            },
            sortable: false,
        },
        {
            name: getFormattedMessage("globally.detail.due"),
            sortField: "due",
            cell: (row) => {
                return row.reference_code === "Total" ? (
                    <span className="fw-bold fs-4">
                        {currencySymbolHandling(
                            allConfigData,
                            row.currency,
                            row.due
                        )}
                    </span>
                ) : (
                    <span>
                        {currencySymbolHandling(
                            allConfigData,
                            row.currency,
                            row.due
                        )}
                    </span>
                );
            },
            sortable: false,
        },
        {
            name: getFormattedMessage(
                "globally.detail.payment.status"
            ),
            selector: (row) => row.payment_status,
            sortField: "payment",
            sortField: "payment_status",
            sortable: false,
            cell: (row) => {
                return (
                    (row.payment_status == 1 && (
                        <span className="badge bg-light-success">
                            <span>
                                {getFormattedMessage(
                                    "globally.detail.paid"
                                )}
                            </span>
                        </span>
                    )) ||
                    (row.payment_status == 2 && (
                        <span className="badge bg-light-danger">
                            <span>
                                {getFormattedMessage(
                                    "payment-status.filter.unpaid.label"
                                )}
                            </span>
                        </span>
                    )) ||
                    (row.payment_status == 3 && (
                        <span className="badge bg-light-warning">
                            <span>
                                {getFormattedMessage(
                                    "payment-status.filter.partial.label"
                                )}
                            </span>
                        </span>
                    ))
                );
            },
        },
        {
            name: getFormattedMessage("select.payment-type.label"),
            sortField: "payment_type",
            sortable: false,
            cell: (row) => {
                if (row.reference_code === "Total") {
                    return null;
                }
                return (
                    ((row.payment_type == 0 || row.payment_type == null) && (
                        <span className="w-50 fw-bold text-center">
                            <span>-</span>
                        </span>
                    )) ||
                    (row.payment_status != 2 && row.payment_type >= 1 && (
                        <span className="badge bg-light-primary">
                            <span>{row.payment_type_name.label}</span>
                        </span>
                    ))
                );
            },
        },
        {
            name: getFormattedMessage(
                "globally.react-table.column.created-date.label"
            ),
            selector: (row) => row.date,
            sortField: "date",
            sortable: true,
            cell: (row) => {
                return (
                    row.date && (
                        <span className="badge bg-light-info">
                            <div className="mb-1">{row.time}</div>
                            <div>{row.date}</div>
                        </span>
                    )
                );
            },
        },
        {
            name: getFormattedMessage("react-data-table.action.column.label"),
            right: true,
            ignoreRowClick: true,
            allowOverflow: true,
            button: true,
            cell: (row) =>
                row.reference_code === "Total" ? null : (
                    <ActionDropDownButton
                        item={row}
                        goToEditProduct={getPermission(allConfigData?.permissions, Permissions.EDIT_PURCHASES) && goToEditProduct}
                        isPdfIcon={true}
                        onClickDeleteModel={onClickDeleteModel}
                        isViewIcon={getPermission(allConfigData?.permissions, Permissions.VIEW_PURCHASES)}
                        onPdfClick={onPdfClick}
                        goToDetailScreen={goToDetailScreen}
                        isPaymentShow={true}
                        onShowPaymentClick={onShowPaymentClick}
                        isCreatePayment={getPermission(allConfigData?.permissions, Permissions.CREATE_PURCHASES) || getPermission(allConfigData?.permissions, Permissions.EDIT_PURCHASES)}
                        onCreatePaymentClick={onCreatePaymentClick}
                        title={getFormattedMessage("purchase.title")}
                        isCreatePurchaseReturn={getPermission(allConfigData?.permissions, Permissions.EDIT_PURCHASE_RETURN) || getPermission(allConfigData?.permissions, Permissions.CREATE_PURCHASE_RETURN)}
                        onCreatePurchaseReturnClick={onCreatePurchaseReturnClick}
                        isDeleteMode={getPermission(allConfigData?.permissions, Permissions.DELETE_PURCHASES)}
                    />
                ),
        },
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("purchases.title")} />
            <div className="purchases_table">
                <ReactDataTable
                    columns={columns}
                    items={tableArray}
                    searchPlaceholder="Search purchases by reference, supplier, or warehouse..."
                    onChange={onChange}
                    isLoading={isLoading}
                    isShowDateRangeField
                    totalRows={totalRecord}
                    {...(getPermission(allConfigData?.permissions, Permissions.CREATE_PURCHASES) &&
                    {
                        to: "/user/purchases/create",
                        buttonValue: getFormattedMessage("purchase.create.title")
                    }
                    )}
                    isShowFilterField
                    isStatus
                    isLifecycleFilter
                    lifecycleMode="transaction"
                    isCallFetchDataApi={isCallFetchDataApi}
                />
            </div>
            <DeletePurchase
                onClickDeleteModel={onClickDeleteModel}
                deleteModel={deleteModel}
                onDelete={isDelete}
            />
            <PurchasePaymentModal
                show={isShowPaymentModel}
                onHide={() => onShowPaymentClick(null)}
                purchaseRow={selectedPurchaseRow}
                currencySymbol={currencySymbol}
                onPaymentUpdated={() => fetchPurchases(lastFilter, true)}
            />
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const {
        purchases,
        totalRecord,
        isLoading,
        frontSetting,
        allConfigData,
        isCallFetchDataApi,
        paymentMethods
    } = state;
    return {
        purchases,
        totalRecord,
        isLoading,
        frontSetting,
        allConfigData,
        isCallFetchDataApi,
        paymentMethods
    };
};

export default connect(mapStateToProps, {
    fetchPurchases,
    purchasePdfAction,
    fetchPaymentMethods
})(Product);
