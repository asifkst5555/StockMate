import React, { useEffect, useRef, useState } from "react";
import moment from "moment";
import { connect, useDispatch, useSelector } from "react-redux";
import MasterLayout from "../MasterLayout";
import TabTitle from "../../shared/tab-title/TabTitle";
import ReactDataTable from "../../shared/table/ReactDataTable";
import { fetchSales, deleteSale } from "../../store/action/salesAction";
import { useInteraction } from "../../shared/interaction/InteractionProvider";
import {
    currencySymbolHandling,
    getFormattedDate,
    getFormattedMessage,
    getPermission,
    paymentMethodName,
    placeholderText,
} from "../../shared/sharedMethod";
import { salePdfAction } from "../../store/action/salePdfAction";
import ActionDropDownButton from "../../shared/action-buttons/ActionDropDownButton";
import ShowPayment from "../../shared/showPayment/ShowPayment";
import CreatePaymentModal from "./CreatePaymentModal";
import { fetchSalePayments } from "../../store/action/salePaymentAction";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import { fetchSetting } from "../../store/action/settingAction";
import { fetchTax } from "../../store/action/taxAction";
import { saleDetailsAction } from "../../store/action/saleDetailsAction";
import SalePaymentSlipModal from "../../frontend/components/paymentSlipModal/SalePaymentSlipModal";
import PrintDataSales from "./PrintDataSales";
import { useReactToPrint } from "react-to-print";
import { Permissions } from "../../constants";
import { fetchPaymentMethods } from "../../store/action/paymentMethodAction";
import { useNavigate } from "react-router";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faPenToSquare, faTrash } from "@fortawesome/free-solid-svg-icons";
import EditSaleModal from "./EditSaleModal";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import LifecycleStatusBadge from "../../shared/lifecycle/LifecycleStatusBadge";
import "./SalesTableStickyAction.css";

const Sales = (props) => {
    const {
        sales,
        fetchSales,
        totalRecord,
        isLoading,
        salePdfAction,
        frontSetting,
        isCallSaleApi,
        allConfigData,
        isCallFetchDataApi,
        fetchSetting,
        settings,
        saleDetailsAction,
        saleDetails,
        taxes,
        fetchTax,
        fetchPaymentMethods,
        paymentMethods,
        deleteSale
    } = props;
    const { confirmAction } = useInteraction();
    const [isShowPaymentModel, setIsShowPaymentModel] = useState(false);
    const [isCreatePaymentOpen, setIsCreatePaymentOpen] = useState(false);
    const [createPaymentItem, setCreatePaymentItem] = useState({});
    const { allSalePayments } = useSelector((state) => state);
    const [tableArray, setTableArray] = useState([]);
    const [modalShowPaymentSlip, setModalShowPaymentSlip] = useState(false);
    const [isShowPdf, setIsShowPdf] = useState(false);
    const [salesError, setSalesError] = useState("");
    const lastFilterRef = useRef({});
    const [optionalCols, setOptionalCols] = useState(() => {
        try {
            const raw = localStorage.getItem("stockmate.sales.optional_columns");
            if (raw) {
                return {
                    register_name: false,
                    applied_amount: false,
                    cash_tendered: false,
                    change_returned: false,
                    cashier_name: false,
                    ...JSON.parse(raw),
                };
            }
        } catch (e) {
            // ignore storage errors
        }
        return {
            register_name: false,
            applied_amount: false,
            cash_tendered: false,
            change_returned: false,
            cashier_name: false,
        };
    });
    const [showColumnsMenu, setShowColumnsMenu] = useState(false);
    const toggleOptionalColumn = (key) => {
        setOptionalCols((prev) => {
            const next = { ...prev, [key]: !prev[key] };
            try {
                localStorage.setItem("stockmate.sales.optional_columns", JSON.stringify(next));
            } catch (e) {
                // ignore storage errors
            }
            return next;
        });
    };
    const componentRef = useRef();
    const navigate = useNavigate();

    useEffect(() => {
        fetchSetting(false);
        fetchPaymentMethods(false);
        fetchTax(false, { updateTotalRecord: false });
    }, []);

    const currencySymbol =
        frontSetting &&
        frontSetting.value &&
        frontSetting.value.currency_symbol
            ? frontSetting.value.currency_symbol
            : "";

    const safePaymentMethods = Array.isArray(paymentMethods)
        ? paymentMethods
        : Array.isArray(paymentMethods?.data)
        ? paymentMethods.data
        : [];
    const safeTaxes = Array.isArray(taxes) ? taxes : [];
    const safeSales = Array.isArray(sales) ? sales.filter((sale) => sale && typeof sale === "object") : [];

    const loadSales = (filter = {}) => {
        lastFilterRef.current = filter || {};
        setSalesError("");
        fetchSales(filter, true, false, {
            onSuccess: () => {
                setSalesError("");
            },
            onError: (msg) => {
                setSalesError(msg || "Failed to load sales records.");
            },
        });
    };

    const onChange = (filter) => {
        loadSales(filter);
    };

    const [editModel, setEditModel] = useState(false);
    const [isEditItem, setIsEditItem] = useState(null);

    //sale edit function with confirmation
    const onEditClick = (item) => {
        setIsEditItem(item);
        setEditModel(true);
    };

    const onConfirmEdit = () => {
        if (isEditItem?.id) {
            navigate("/user/sales/edit/" + isEditItem.id);
        }
        setEditModel(false);
        setIsEditItem(null);
    };

    const onCancelEdit = () => {
        setEditModel(false);
        setIsEditItem(null);
    };

    const goToEdit = (item) => {
        onEditClick(item);
    };

    const [deleteModel, setDeleteModel] = useState(false);
    const [isDelete, setIsDelete] = useState(null);

    const onClickDeleteModel = (saleToDelete = null) => {
        if (!saleToDelete || typeof saleToDelete !== "object" || !saleToDelete.id) {
            setDeleteModel(false);
            setIsDelete(null);
            return;
        }
        setIsDelete(saleToDelete);
        setDeleteModel(true);
    };
    const dispatch = useDispatch();

    const onShowPaymentClick = (item) => {
        setIsShowPaymentModel(!isShowPaymentModel);
        setCreatePaymentItem(item);
        if (item) {
            dispatch(fetchSalePayments(item.id));
        }
    };

    const onCreatePaymentClick = (item) => {
        setIsCreatePaymentOpen(!isCreatePaymentOpen);
        setCreatePaymentItem(item);
        if (item) {
            dispatch(fetchSalePayments(item.id));
        }
    };

    //sale details function
    const goToDetailScreen = (ProductId) => {
        navigate("/user/sales/detail/" + ProductId);
    };

    const [paymentPrint, setPaymentPrint] = useState({});
    const [salesId, setSalesId] = useState(null);

    //onClick pdf function
    const onPdfClick = (id) => {
        salePdfAction(id);
    };

    const onReceiptClick = (id) => {
        setModalShowPaymentSlip(true);
        setSalesId(id);
    };

    useEffect(() => {
        if (salesId && modalShowPaymentSlip) {
            saleDetailsAction(salesId);
        }
    }, [salesId, modalShowPaymentSlip]);

    useEffect(() => {
        setPaymentPrint(saleDetails);
    }, [saleDetails]);

    const onCreateSaleReturnClick = (item) => {
        const id = item.id;
        navigate(
            item.is_return === 1
                ? "/user/sales/return/edit/" + id
                : "/user/sales/return/" + id
        );
    };

    const printPaymentReceiptPdf = () => {
        setIsShowPdf(true);
        setTimeout(() => {
            document.getElementById("printReceipt")?.click();
        }, 0);
    };

    const loadPrintBlock = () => (
        <div className="d-none">
            <button id="printReceipt" onClick={handlePrint}>
                Print this out!
            </button>
            <PrintDataSales
                ref={componentRef}
                allConfigData={allConfigData}
                updateProducts={paymentPrint}
                settings={settings || {}}
                taxes={safeTaxes}
                frontSetting={frontSetting || {}}
                paymentMethods={safePaymentMethods}
            />
        </div>
    );

    const handlePrint = useReactToPrint({
        content: () => componentRef.current,
    });

    const itemsValue = safeSales.map((sale) => {
        const attrs = sale?.attributes && typeof sale.attributes === "object" ? sale.attributes : {};
        return {
            date: attrs.date
                ? getFormattedDate(attrs.date, allConfigData && allConfigData)
                : "",
            time: attrs.created_at ? moment(attrs.created_at).format("LT") : "",
            reference_code: attrs.reference_code || "",
            customer_name: attrs.customer_name || "",
            user_name: attrs.user_name || "",
            cashier_name: attrs.cashier_name || attrs.user_name || "",
            register_name: attrs.register_name || "",
            shift_reference: attrs.shift_reference || "",
            warehouse_name: attrs.warehouse_name || "",
            status: attrs.status,
            payment_status: attrs.payment_status,
            payment_type: attrs.payment_type,
            payment_method_name: attrs.payment_method_name || null,
            payment_type_name: {
                value: attrs.payment_type,
                label: attrs.payment_method_name || paymentMethodName(safePaymentMethods, attrs)
            },
            grand_total: attrs.grand_total ?? 0,
            paid_amount: attrs.paid_amount
                ? attrs.paid_amount
                : (0.0).toFixed(2),
            applied_amount: attrs.applied_amount ?? attrs.paid_amount ?? 0,
            cash_applied: attrs.cash_applied ?? 0,
            cash_tendered: attrs.cash_tendered ?? 0,
            change_returned: attrs.change_returned ?? 0,
            id: sale.id,
            currency: currencySymbol,
            is_return: attrs.is_return,
            due_amount: attrs.due_amount ?? 0,
            lifecycle_state: attrs.lifecycle_state || "posted",
            lifecycle_reason: attrs.lifecycle_reason || null,
        };
    });

    useEffect(() => {
        const activeItems = Array.isArray(itemsValue)
            ? itemsValue.filter(
                  (item) => !["voided", "reversed", "draft"].includes(String(item.lifecycle_state || "posted"))
              )
            : [];
        const grandTotalSum = () => {
            let x = 0;
            activeItems.length &&
                activeItems.map((item) => {
                    x = x + Number(item.grand_total || 0);
                    return x;
                });
            return x;
        };
        const sumField = (list, field) => {
            let x = 0;
            list.length &&
                list.map((item) => {
                    x = x + Number(item[field] || 0);
                    return x;
                });
            return x;
        };
        if (safeSales.length && Array.isArray(itemsValue) && itemsValue.length) {
            const newObject = {
                date: "",
                time: "",
                reference_code: "Total",
                customer_name: "",
                warehouse_name: "",
                status: "",
                payment_status: "",
                payment_type: "",
                grand_total: grandTotalSum(),
                paid_amount: sumField(activeItems, "paid_amount"),
                applied_amount: sumField(activeItems, "applied_amount"),
                cash_tendered: sumField(activeItems, "cash_tendered"),
                change_returned: sumField(activeItems, "change_returned"),
                due_amount: sumField(activeItems, "due_amount"),
                id: "totalRows",
                currency: currencySymbol,
            };
            setTableArray(itemsValue.concat(newObject));
        } else {
            setTableArray([]);
        }
    }, [sales, currencySymbol, safePaymentMethods.length]);

    const columns = [
        {
            name: getFormattedMessage("globally.detail.reference"),
            sortField: "reference_code",
            sortable: false,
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
            name: getFormattedMessage("users.table.user.column.title"),
            selector: (row) => row.user_name,
            sortField: "user_name",
            sortable: false,
        },
        {
            name: getFormattedMessage("customer.title"),
            selector: (row) => row.customer_name,
            sortField: "customer_name",
            sortable: false,
        },
        {
            name: getFormattedMessage("warehouse.title"),
            selector: (row) => row.warehouse_name,
            sortField: "warehouse_name",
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
                                    "status.filter.complated.label"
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
            sortField: "paid_amount",
            cell: (row) => {
                return row.reference_code === "Total" ? (
                    <span className="fw-bold fs-4">
                        {currencySymbolHandling(
                            allConfigData,
                            row.currency,
                            row.paid_amount
                        )}
                    </span>
                ) : (
                    <span>
                        {currencySymbolHandling(
                            allConfigData,
                            row.currency,
                            row.paid_amount
                        )}
                    </span>
                );
            },
            sortable: false,
        },
        {
            name: getFormattedMessage("globally.detail.due"),
            sortField: "due_amount",
            cell: (row) => {
                return row.reference_code === "Total" ? (
                    <span className="fw-bold fs-4">
                        {currencySymbolHandling(
                            allConfigData,
                            row.currency,
                            row.due_amount
                        )}
                    </span>
                ) : (
                    <span>
                        {currencySymbolHandling(
                            allConfigData,
                            row.currency,
                            row.due_amount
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
                return (
                    ((row.payment_type === 0 || row.payment_type === null) && (
                        <span className="w-50 fw-bold text-center">
                            <span>-</span>
                        </span>
                    )) ||
                    (row.payment_status !== 2 && row.payment_type >= 1 && (
                        <span className="badge bg-light-primary">
                            <span>{row?.payment_type_name?.label}</span>
                        </span>
                    ))
                );
            },
        },
        ...(optionalCols.applied_amount
            ? [
                  {
                      name: "Amount Applied",
                      sortField: "applied_amount",
                      sortable: false,
                      cell: (row) => (
                          <span className={row.reference_code === "Total" ? "fw-bold fs-4" : ""}>
                              {currencySymbolHandling(allConfigData, row.currency, row.applied_amount)}
                          </span>
                      ),
                  },
              ]
            : []),
        ...(optionalCols.cash_tendered
            ? [
                  {
                      name: "Cash Tendered",
                      sortField: "cash_tendered",
                      sortable: false,
                      cell: (row) => (
                          <span className={row.reference_code === "Total" ? "fw-bold fs-4" : ""}>
                              {currencySymbolHandling(allConfigData, row.currency, row.cash_tendered)}
                          </span>
                      ),
                  },
              ]
            : []),
        ...(optionalCols.change_returned
            ? [
                  {
                      name: "Change Returned",
                      sortField: "change_returned",
                      sortable: false,
                      cell: (row) => (
                          <span className={row.reference_code === "Total" ? "fw-bold fs-4" : ""}>
                              {currencySymbolHandling(allConfigData, row.currency, row.change_returned)}
                          </span>
                      ),
                  },
              ]
            : []),
        ...(optionalCols.register_name
            ? [
                  {
                      name: "Register / Shift",
                      sortable: false,
                      cell: (row) =>
                          row.reference_code === "Total"
                              ? null
                              : (
                                  <span className="small text-muted">
                                      {[row.register_name, row.shift_reference].filter(Boolean).join(" · ") || "—"}
                                  </span>
                              ),
                  },
              ]
            : []),
        ...(optionalCols.cashier_name
            ? [
                  {
                      name: "Cashier",
                      sortable: false,
                      cell: (row) =>
                          row.reference_code === "Total" ? null : (
                              <span>{row.cashier_name || "—"}</span>
                          ),
                  },
              ]
            : []),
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
            width: "140px",
            id: "action",
            cell: (row) =>
                row.reference_code === "Total" ? null : (
                    <div className="sales-action-btn-group">
                        {getPermission(allConfigData?.permissions, Permissions.EDIT_SALES) && (
                            <button
                                type="button"
                                title={placeholderText("globally.edit-btn")}
                                className="btn-action-icon btn-action-edit"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    onEditClick(row);
                                }}
                            >
                                <FontAwesomeIcon icon={faPenToSquare} className="fs-4" />
                            </button>
                        )}
                        {getPermission(allConfigData?.permissions, Permissions.DELETE_SALES) && (
                            <button
                                type="button"
                                title={placeholderText("globally.delete.tooltip.label")}
                                className="btn-action-icon btn-action-delete"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    onClickDeleteModel(row);
                                }}
                            >
                                <FontAwesomeIcon icon={faTrash} className="fs-4" />
                            </button>
                        )}
                        <ActionDropDownButton
                            item={row}
                            goToEditProduct={getPermission(allConfigData?.permissions, Permissions.EDIT_SALES) && onEditClick}
                            isEditMode={true}
                            isPdfIcon={true}
                            onClickDeleteModel={onClickDeleteModel}
                            onPdfClick={onPdfClick}
                            isReceiptIcon={true}
                            onReceiptClick={onReceiptClick}
                            title={getFormattedMessage("sale.title")}
                            isPaymentShow={getPermission(allConfigData?.permissions, Permissions.EDIT_SALES) ||
                                getPermission(allConfigData?.permissions, Permissions.CREATE_SALES)}
                            isCreatePayment={getPermission(allConfigData?.permissions, Permissions.EDIT_SALES) ||
                                getPermission(allConfigData?.permissions, Permissions.CREATE_SALES)}
                            isViewIcon={getPermission(allConfigData?.permissions, Permissions.VIEW_SALES)}
                            goToDetailScreen={goToDetailScreen}
                            onShowPaymentClick={onShowPaymentClick}
                            isCreateSaleReturn={getPermission(allConfigData?.permissions, Permissions.EDIT_SALE_RETURN) || 
                                getPermission(allConfigData?.permissions, Permissions.CREATE_SALE_RETURN)}
                            onCreatePaymentClick={onCreatePaymentClick}
                            onCreateSaleReturnClick={onCreateSaleReturnClick}
                            isDeleteMode={getPermission(allConfigData?.permissions, Permissions.DELETE_SALES)}
                        />
                    </div>
                ),
        },
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            {isShowPdf && loadPrintBlock()}
            <TabTitle title={placeholderText("sales.title")} />
            {salesError ? (
                <div
                    className="alert alert-danger d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"
                    role="alert"
                    data-testid="sales-page-error"
                >
                    <span>{salesError}</span>
                    <button
                        type="button"
                        className="btn btn-sm btn-outline-danger"
                        onClick={() => loadSales(lastFilterRef.current)}
                    >
                        Retry
                    </button>
                </div>
            ) : null}
            <div className="d-flex justify-content-end mb-2 position-relative">
                <button
                    type="button"
                    className="btn btn-sm btn-outline-secondary"
                    data-testid="sales-columns-toggle"
                    onClick={() => setShowColumnsMenu((prev) => !prev)}
                >
                    Columns
                </button>
                {showColumnsMenu && (
                    <div
                        className="card shadow-sm p-3 position-absolute end-0 mt-5"
                        style={{ zIndex: 30, minWidth: "220px" }}
                        data-testid="sales-columns-menu"
                    >
                        <div className="fw-bold small mb-2">Optional Cash &amp; Register Columns</div>
                        {[
                            { key: "applied_amount", label: "Amount Applied" },
                            { key: "cash_tendered", label: "Cash Tendered" },
                            { key: "change_returned", label: "Change Returned" },
                            { key: "register_name", label: "Register / Shift" },
                            { key: "cashier_name", label: "Cashier Name" },
                        ].map((opt) => (
                            <label key={opt.key} className="form-check form-check-sm mb-1 d-flex align-items-center gap-2">
                                <input
                                    type="checkbox"
                                    className="form-check-input"
                                    checked={!!optionalCols[opt.key]}
                                    onChange={() => toggleOptionalColumn(opt.key)}
                                />
                                <span className="form-check-label small">{opt.label}</span>
                            </label>
                        ))}
                    </div>
                )}
            </div>
            <div className="sale_table">
                <ReactDataTable
                    columns={columns}
                    items={tableArray}
                    searchPlaceholder="Search sales by reference, customer, or warehouse..."
                    {...(getPermission(allConfigData?.permissions, Permissions.CREATE_SALES) &&
                    {
                        to: "/user/sales/create",
                        buttonValue: getFormattedMessage("sale.create.title")
                    }
                    )}
                    isShowPaymentModel={isShowPaymentModel}
                    isCallSaleApi={isCallSaleApi}
                    isShowDateRangeField
                    onChange={onChange}
                    totalRows={totalRecord}
                    goToEdit={goToEdit}
                    isLoading={isLoading}
                    isShowFilterField
                    isPaymentStatus
                    isStatus
                    isPaymentType
                    isLifecycleFilter
                    lifecycleMode="transaction"
                    isCallFetchDataApi={isCallFetchDataApi}
                />
            </div>
            <LifecycleActionModal
                show={Boolean(deleteModel && isDelete?.id)}
                onHide={() => onClickDeleteModel(null)}
                entityType="sale"
                entityLabel={getFormattedMessage("sale.title") || "Sale"}
                record={isDelete}
                deleteUrl={isDelete?.id ? `/sales/${isDelete.id}` : null}
                mode="transaction"
            />
            <EditSaleModal
                editModel={editModel}
                item={isEditItem}
                onConfirm={onConfirmEdit}
                onCancel={onCancelEdit}
            />
            <ShowPayment
                allConfigData={allConfigData}
                setIsShowPaymentModel={setIsShowPaymentModel}
                currencySymbol={currencySymbol}
                allSalePayments={allSalePayments}
                createPaymentItem={createPaymentItem}
                onShowPaymentClick={onShowPaymentClick}
                isShowPaymentModel={isShowPaymentModel}
                paymentMethods={safePaymentMethods}
            />
            <CreatePaymentModal
                setIsCreatePaymentOpen={setIsCreatePaymentOpen}
                onCreatePaymentClick={onCreatePaymentClick}
                isCreatePaymentOpen={isCreatePaymentOpen}
                createPaymentItem={createPaymentItem}
            />
            {salesId && (
                <SalePaymentSlipModal
                    modalShowPaymentSlip={modalShowPaymentSlip}
                    setModalShowPaymentSlip={setModalShowPaymentSlip}
                    printPaymentReceiptPdf={printPaymentReceiptPdf}
                    settings={settings || {}}
                    updateProducts={paymentPrint}
                    frontSetting={frontSetting || {}}
                    allConfigData={allConfigData}
                    setIsShowPdf={setIsShowPdf}
                    taxes={safeTaxes}
                    paymentMethods={safePaymentMethods}
                />
            )}
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const {
        sales,
        totalRecord,
        isLoading,
        frontSetting,
        isCallSaleApi,
        allConfigData,
        isCallFetchDataApi,
        settings,
        saleDetails,
        taxes,
        paymentMethods
    } = state;
    return {
        sales,
        totalRecord,
        isLoading,
        frontSetting,
        isCallSaleApi,
        allConfigData,
        isCallFetchDataApi,
        settings,
        saleDetails,
        taxes,
        paymentMethods
    };
};

export default connect(mapStateToProps, {
    fetchSales,
    salePdfAction,
    fetchSetting,
    saleDetailsAction,
    fetchTax,
    fetchPaymentMethods,
    deleteSale
})(Sales);
