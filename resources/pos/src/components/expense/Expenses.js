import React, { useEffect, useState } from "react";
import { connect } from "react-redux";
import moment from "moment";
import MasterLayout from "../MasterLayout";
import { useNavigate } from "react-router-dom";
import ReactDataTable from "../../shared/table/ReactDataTable";
import { fetchExpenses } from "../../store/action/expenseAction";
import { fetchAllWarehouses } from "../../store/action/warehouseAction";
import DeleteExpense from "./DeleteExpense";
import LifecycleStatusBadge from "../../shared/lifecycle/LifecycleStatusBadge";
import TabTitle from "../../shared/tab-title/TabTitle";
import {
    currencySymbolHandling,
    getFormattedDate,
    getFormattedMessage,
    getPermission,
    placeholderText,
} from "../../shared/sharedMethod";
import ActionButton from "../../shared/action-buttons/ActionButton";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import { Permissions } from "../../constants";
import ReportCustomizationPanel from "../../shared/reports/ReportCustomizationPanel";
import ExpensesSecondaryNav from "./ExpensesSecondaryNav";

const Expenses = (props) => {
    const {
        fetchExpenses,
        expenses,
        totalRecord,
        isLoading,
        frontSetting,
        allConfigData,
        isCallFetchDataApi,
        warehouses,
        fetchAllWarehouses
    } = props;
    const [deleteModel, setDeleteModel] = useState(false);
    const [isDelete, setIsDelete] = useState(null);
    const navigate = useNavigate();

    useEffect(() => {
        fetchAllWarehouses();
    }, [fetchAllWarehouses]);

    const onClickDeleteModel = (isDelete = null) => {
        setDeleteModel(!deleteModel);
        setIsDelete(isDelete);
    };

    const onChange = (filter) => {
        fetchExpenses(filter, true);
    };

    const goToEditProduct = (item) => {
        navigate(`/user/expenses/edit/${item.id}`);
    };

    const currencySymbol =
        frontSetting &&
        frontSetting.value &&
        frontSetting.value.currency_symbol;

    const itemsValue =
        currencySymbol &&
        expenses.length >= 0 &&
        expenses.map((expense) => ({
            date: getFormattedDate(
                expense.attributes.date,
                allConfigData && allConfigData
            ),
            time: moment(expense.attributes.created_at).format("LT"),
            reference_code: expense.attributes.reference_code,
            title: expense.attributes.title || "-",
            warehouse_name: expense.attributes.warehouse_name || "",
            is_store_level: !expense.attributes.warehouse_id,
            username: expense.attributes.user_name ? expense.attributes.user_name : "-",
            expense_category_name: expense.attributes.expense_category_name,
            amount: expense.attributes.amount,
            details: expense.attributes.details,
            id: expense.id,
            currency: currencySymbol,
            is_recurring_generated: Boolean(expense.attributes.is_recurring_generated),
            lifecycle_state: expense.attributes.lifecycle_state || "posted",
            lifecycle_reason: expense.attributes.lifecycle_reason || null,
        }));

    const columns = [
        {
            name: getFormattedMessage("globally.detail.reference"),
            sortField: "reference_code",
            sortable: true,
            cell: (row) => {
                return (
                    <span className="badge bg-light-danger">
                        <span>{row.reference_code}</span>
                    </span>
                );
            },
        },
        {
            name: getFormattedMessage("users.table.user.column.title"),
            selector: (row) => row.username,
            sortField: "username",
            sortable: false,
        },
        {
            name: getFormattedMessage("expense.input.title.label"),
            selector: (row) => row.title,
            sortField: "title",
            sortable: false,
            cell: (row) => (
                <div className="d-flex flex-wrap align-items-center gap-2">
                    <span>{row.title}</span>
                    {row.is_recurring_generated && (
                        <span
                            className="badge"
                            style={{
                                backgroundColor: "#fff7ed",
                                color: "#c2410c",
                                border: "1px solid #fed7aa",
                                fontSize: "0.7rem",
                                whiteSpace: "nowrap",
                            }}
                        >
                            Recurring
                        </span>
                    )}
                </div>
            ),
        },
        {
            name: getFormattedMessage("warehouse.title"),
            selector: (row) => row.warehouse_name || "Store-level",
            sortField: "warehouse_name",
            sortable: false,
            cell: (row) =>
                row.warehouse_name ? (
                    <span>{row.warehouse_name}</span>
                ) : (
                    <span className="badge bg-light-warning text-dark">
                        Store-level
                    </span>
                ),
        },
        {
            name: getFormattedMessage("expense-category.title"),
            selector: (row) => row.expense_category_name,
            sortField: "expense_category_name",
            sortable: false,
        },
        {
            name: getFormattedMessage("amount.title"),
            selector: (row) =>
                currencySymbolHandling(allConfigData, row.currency, row.amount),
            sortField: "amount",
            sortable: true,
        },
        {
            name: "Lifecycle",
            sortable: false,
            cell: (row) => <LifecycleStatusBadge record={row} mode="transaction" />,
        },
        {
            name: getFormattedMessage(
                "globally.react-table.column.created-date.label"
            ),
            selector: (row) => row.date,
            sortField: "created_at",
            sortable: true,
            cell: (row) => {
                return (
                    <span className="badge bg-light-info">
                        <div className="mb-1">{row.time}</div>
                        {row.date}
                    </span>
                );
            },
        },
        ...( getPermission(allConfigData?.permissions, Permissions.EDIT_EXPENSES) ||
        getPermission(allConfigData?.permissions, Permissions.DELETE_EXPENSES) ? [{
            name: getFormattedMessage("react-data-table.action.column.label"),
            right: true,
            ignoreRowClick: true,
            allowOverflow: true,
            button: true,
            cell: (row) =>
                <ActionButton
                    item={row}
                    goToEditProduct={goToEditProduct}
                    isEditMode={getPermission(allConfigData?.permissions, Permissions.EDIT_EXPENSES)}
                    onClickDeleteModel={onClickDeleteModel}
                    isDeleteMode={getPermission(allConfigData?.permissions, Permissions.DELETE_EXPENSES)}
                />
        }] : [])
    ];

    const safeWarehouses = Array.isArray(warehouses) ? warehouses : [];
    const warehouseFilterOptions = [
        {
            attributes: { name: getFormattedMessage("unit.filter.all.label") },
            id: "0",
        },
        {
            attributes: { name: "Store-level (No Warehouse)" },
            id: "store_level",
        },
        ...safeWarehouses,
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("expenses.title")} />
            <ExpensesSecondaryNav />
            <ReactDataTable
                columns={columns}
                items={itemsValue}
                searchPlaceholder="Search expenses by title, reference, category, or warehouse..."
                onChange={onChange}
                isLoading={isLoading}
                totalRows={totalRecord}
                isShowFilterField
                isWarehouseType={true}
                warehouseOptions={warehouseFilterOptions}
                {...(getPermission(allConfigData?.permissions, Permissions.CREATE_EXPENSES) &&
                {
                    to: "/user/expenses/create",
                    buttonValue: getFormattedMessage("expense.create.title")
                }
                )}
                isLifecycleFilter
                lifecycleMode="transaction"
                isCallFetchDataApi={isCallFetchDataApi}
            />
            <ReportCustomizationPanel
                module="expenses"
                title="EXPENSE REPORT"
                currencySymbol={currencySymbol || "৳"}
                columns={[
                    { key: "date", label: "Date", type: "date" },
                    { key: "reference_code", label: "Reference", type: "string" },
                    { key: "title", label: "Title", type: "string" },
                    { key: "warehouse_name", label: "Warehouse", type: "string" },
                    { key: "category_name", label: "Category", type: "string" },
                    { key: "amount", label: "Amount", type: "currency", align: "right" },
                ]}
                rows={(expenses || []).map((exp) => ({
                    date: getFormattedDate(exp.attributes.date, allConfigData),
                    reference_code: exp.attributes.reference_code,
                    title: exp.attributes.title || "-",
                    warehouse_name: exp.attributes.warehouse_name || "Store-level",
                    category_name: exp.attributes.expense_category_name,
                    amount: Number(exp.attributes.amount) || 0,
                }))}
            />
            <DeleteExpense
                onClickDeleteModel={onClickDeleteModel}
                deleteModel={deleteModel}
                onDelete={isDelete}
            />
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { expenses, totalRecord, isLoading, frontSetting, allConfigData, isCallFetchDataApi, warehouses } =
        state;
    return { expenses, totalRecord, isLoading, frontSetting, allConfigData, isCallFetchDataApi, warehouses };
};

export default connect(mapStateToProps, { fetchExpenses, fetchAllWarehouses })(
    Expenses
);
