import React, { useEffect, useState } from "react";
import Form from "react-bootstrap/Form";
import { connect } from "react-redux";
import { useNavigate } from "react-router-dom";
import moment from "moment";
import { InputGroup } from "react-bootstrap-v5";
import { decimalValidate, getFormattedMessage, placeholderText } from "../../shared/sharedMethod";
import { editExpense } from "../../store/action/expenseAction";
import ModelFooter from "../../shared/components/modelFooter";
import ReactSelect from "../../shared/select/reactSelect";
import ReactDatePicker from "../../shared/datepicker/ReactDatePicker";
import { fetchUsers } from "../../store/action/userAction";
import useFormFieldConfig from "../../hooks/useFormFieldConfig";

const ExpenseForm = (props) => {
    const {
        addExpenseData,
        id,
        editExpense,
        singleExpense,
        warehouses,
        expenseCategories,
        frontSetting,
        fetchUsers,
        users,
    } = props;
    const navigate = useNavigate();
    const { isVisible, isRequired, getLabel, getHelpText } = useFormFieldConfig("expense");

    const [usersData, setUsersData] = useState([]);
    const [expenseValue, setExpenseValue] = useState({
        date: singleExpense ? moment(singleExpense[0].date).toDate() : new Date(),
        warehouse_id: singleExpense && singleExpense[0].warehouse_id?.value
            ? singleExpense[0].warehouse_id
            : null,
        expense_category_id: singleExpense && singleExpense[0].expense_category_id?.value
            ? singleExpense[0].expense_category_id
            : null,
        amount: singleExpense ? (singleExpense[0].amount ?? "") : "",
        details: singleExpense ? (singleExpense[0].details || "") : "",
        title: singleExpense ? (singleExpense[0].title || "") : "",
        user_id: singleExpense && singleExpense[0].user_id?.value
            ? singleExpense[0].user_id
            : null,
    });

    const [errors, setErrors] = useState({
        date: "",
        title: "",
        warehouse_id: "",
        expense_category_id: "",
        user_id: "",
        amount: "",
        details: "",
    });

    const disabled = Boolean(
        singleExpense &&
            (singleExpense[0].title || "") === (expenseValue.title || "") &&
            (singleExpense[0].expense_category_id?.value ?? null) ===
                (expenseValue.expense_category_id?.value ?? null) &&
            (singleExpense[0].warehouse_id?.value ?? null) ===
                (expenseValue.warehouse_id?.value ?? null) &&
            String(singleExpense[0].amount ?? "") === String(expenseValue.amount ?? "") &&
            (singleExpense[0].details || "") === (expenseValue.details || "") &&
            (singleExpense[0].user_id?.value ?? null) === (expenseValue.user_id?.value ?? null) &&
            moment(singleExpense[0].date).format("YYYY-MM-DD") ===
                moment(expenseValue.date).format("YYYY-MM-DD")
    );

    const handleValidation = () => {
        const errorss = {};
        let isValid = true;

        if (!expenseValue.date) {
            errorss.date = "Please select a valid date";
            isValid = false;
        }

        if (
            isVisible("title") &&
            isRequired("title") &&
            !String(expenseValue.title || "").trim()
        ) {
            errorss.title = getFormattedMessage("expense.input.title.validate.label");
            isValid = false;
        }

        if (
            isVisible("warehouse_id") &&
            isRequired("warehouse_id") &&
            !expenseValue.warehouse_id?.value
        ) {
            errorss.warehouse_id = getFormattedMessage("product.input.warehouse.validate.label");
            isValid = false;
        }

        if (!expenseValue.expense_category_id?.value) {
            errorss.expense_category_id = getFormattedMessage(
                "expense.input.expense-category.validate.label"
            );
            isValid = false;
        }

        if (
            isVisible("user_id") &&
            isRequired("user_id") &&
            !expenseValue.user_id?.value
        ) {
            errorss.user_id = "Please select a user";
            isValid = false;
        }

        const numericAmount = Number(expenseValue.amount);
        if (
            expenseValue.amount === "" ||
            expenseValue.amount === null ||
            expenseValue.amount === undefined ||
            Number.isNaN(numericAmount) ||
            numericAmount <= 0
        ) {
            errorss.amount = getFormattedMessage("expense.input.amount.validate.label");
            isValid = false;
        }

        if (
            isVisible("details") &&
            isRequired("details") &&
            !String(expenseValue.details || "").trim()
        ) {
            errorss.details = "Please enter expense details";
            isValid = false;
        }

        setErrors(errorss);
        return isValid;
    };

    useEffect(() => {
        fetchUsers({}, true, "?page[size]=0");
    }, [fetchUsers]);

    useEffect(() => {
        if (users?.length > 0) {
            setUsersData(
                users.map((user) => ({
                    id: user?.id,
                    label: `${user?.attributes?.first_name || ""} ${
                        user?.attributes?.last_name !== "" &&
                        user?.attributes?.last_name !== null &&
                        user?.attributes?.last_name !== undefined
                            ? user?.attributes?.last_name
                            : ""
                    }`.trim(),
                }))
            );
        }
    }, [users]);

    const onWarehouseChange = (obj) => {
        setExpenseValue((inputs) => ({ ...inputs, warehouse_id: obj || null }));
        setErrors((prev) => ({ ...prev, warehouse_id: "" }));
    };

    const onExpenseChange = (obj) => {
        setExpenseValue((inputs) => ({ ...inputs, expense_category_id: obj || null }));
        setErrors((prev) => ({ ...prev, expense_category_id: "" }));
    };

    const onUserChange = (obj) => {
        setExpenseValue((inputs) => ({ ...inputs, user_id: obj || null }));
        setErrors((prev) => ({ ...prev, user_id: "" }));
    };

    const onChangeInput = (e) => {
        e.preventDefault();
        const { name, value } = e.target;
        setExpenseValue((inputs) => ({ ...inputs, [name]: value }));
        setErrors((prev) => ({ ...prev, [name]: "" }));
    };

    const handleCallback = (date) => {
        setExpenseValue((previousState) => ({ ...previousState, date }));
        setErrors((prev) => ({ ...prev, date: "" }));
    };

    const prepareData = (data) => {
        const formValue = {
            date: moment(data.date).locale("en").toDate(),
            expense_category_id: data.expense_category_id?.value || "",
            amount: data.amount,
        };

        if (isVisible("title")) {
            formValue.title = data.title || "";
        }
        if (isVisible("warehouse_id")) {
            formValue.warehouse_id = data.warehouse_id?.value || null;
        }
        if (isVisible("user_id")) {
            formValue.user_id = data.user_id?.value || null;
        }
        if (isVisible("details")) {
            formValue.details = data.details || "";
        }

        return formValue;
    };

    const onSubmit = (event) => {
        event.preventDefault();
        const valid = handleValidation();
        if (singleExpense && valid) {
            if (!disabled) {
                editExpense(id, prepareData(expenseValue), navigate);
            }
        } else if (valid) {
            addExpenseData(prepareData(expenseValue));
        }
    };

    const dateLabel = getLabel("date", getFormattedMessage("react-data-table.date.column.label"));
    const titleLabel = getLabel("title", getFormattedMessage("expense.input.title.label"));
    const warehouseLabel = getLabel("warehouse_id", getFormattedMessage("warehouse.title"));
    const categoryLabel = getLabel("expense_category_id", getFormattedMessage("expense-category.title"));
    const userLabel = getLabel("user_id", getFormattedMessage("users.table.user.column.title"));
    const amountLabel = getLabel("amount", getFormattedMessage("amount.title"));
    const detailsLabel = getLabel("details", getFormattedMessage("expense.input.details.label"));

    return (
        <div className="card">
            <div className="card-body">
                <Form onSubmit={onSubmit}>
                    <div className="row g-3">
                        {/* Date (Protected Mandatory) */}
                        <div className="col-md-6 mb-2">
                            <label className="form-label" htmlFor="expense-date">
                                {dateLabel}:
                            </label>
                            <span className="required" />
                            <div className="position-relative">
                                <ReactDatePicker
                                    onChangeDate={handleCallback}
                                    newStartDate={expenseValue.date}
                                />
                            </div>
                            {getHelpText("date") && (
                                <small className="text-muted d-block mt-1 fs-8">
                                    {getHelpText("date")}
                                </small>
                            )}
                            {errors.date ? (
                                <span className="text-danger d-block fw-400 fs-small mt-2">
                                    {errors.date}
                                </span>
                            ) : null}
                        </div>

                        {/* Expense Title */}
                        {isVisible("title") && (
                            <div className="col-md-6 mb-2">
                                <label className="form-label" htmlFor="expense-title">
                                    {titleLabel}:
                                </label>
                                {isRequired("title") && <span className="required" />}
                                <input
                                    id="expense-title"
                                    type="text"
                                    name="title"
                                    className="form-control"
                                    placeholder={placeholderText("expense.input.title.placeholder.label")}
                                    onChange={onChangeInput}
                                    value={expenseValue.title || ""}
                                />
                                {getHelpText("title") && (
                                    <small className="text-muted d-block mt-1 fs-8">
                                        {getHelpText("title")}
                                    </small>
                                )}
                                {errors.title ? (
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors.title}
                                    </span>
                                ) : null}
                            </div>
                        )}

                        {/* Warehouse (Optional by default -> Store-level when blank) */}
                        {isVisible("warehouse_id") && (
                            <div className="col-md-6 mb-2">
                                <ReactSelect
                                    inputId="expense-warehouse"
                                    title={warehouseLabel}
                                    placeholder={
                                        isRequired("warehouse_id")
                                            ? placeholderText("product.input.warehouse.placeholder.label")
                                            : "Store-level expense (no warehouse)"
                                    }
                                    value={expenseValue.warehouse_id}
                                    errors={errors.warehouse_id}
                                    data={warehouses}
                                    onChange={onWarehouseChange}
                                    isRequired={!isRequired("warehouse_id")}
                                    isClearable={!isRequired("warehouse_id")}
                                />
                                {getHelpText("warehouse_id") && (
                                    <small className="text-muted d-block mt-1 fs-8">
                                        {getHelpText("warehouse_id")}
                                    </small>
                                )}
                            </div>
                        )}

                        {/* Expense Category (Protected Mandatory) */}
                        <div className="col-md-6 mb-2">
                            <ReactSelect
                                inputId="expense-category"
                                title={categoryLabel}
                                placeholder={placeholderText("expense.input.expense-category.placeholder.label")}
                                value={expenseValue.expense_category_id}
                                errors={errors.expense_category_id}
                                data={expenseCategories}
                                onChange={onExpenseChange}
                                isRequired={!isRequired("expense_category_id")}
                            />
                            {getHelpText("expense_category_id") && (
                                <small className="text-muted d-block mt-1 fs-8">
                                    {getHelpText("expense_category_id")}
                                </small>
                            )}
                        </div>

                        {/* User */}
                        {isVisible("user_id") && (
                            <div className="col-md-6 mb-2">
                                <ReactSelect
                                    inputId="expense-user"
                                    title={userLabel}
                                    placeholder={placeholderText("select.user.label")}
                                    value={expenseValue.user_id}
                                    errors={errors.user_id}
                                    data={usersData}
                                    onChange={onUserChange}
                                    isRequired={!isRequired("user_id")}
                                    isClearable={!isRequired("user_id")}
                                />
                                {getHelpText("user_id") && (
                                    <small className="text-muted d-block mt-1 fs-8">
                                        {getHelpText("user_id")}
                                    </small>
                                )}
                            </div>
                        )}

                        {/* Amount (Protected Mandatory) */}
                        <div className="col-md-6 mb-2">
                            <label className="form-label" htmlFor="expense-amount">
                                {amountLabel}:
                            </label>
                            <span className="required" />
                            <InputGroup>
                                <input
                                    id="expense-amount"
                                    type="text"
                                    name="amount"
                                    value={expenseValue.amount ?? ""}
                                    placeholder={placeholderText("expense.input.amount.placeholder.label")}
                                    pattern="[0-9]*"
                                    min={0}
                                    className="form-control"
                                    onKeyPress={(event) => decimalValidate(event)}
                                    onChange={onChangeInput}
                                />
                                <InputGroup.Text>
                                    {frontSetting?.value?.currency_symbol}
                                </InputGroup.Text>
                            </InputGroup>
                            {getHelpText("amount") && (
                                <small className="text-muted d-block mt-1 fs-8">
                                    {getHelpText("amount")}
                                </small>
                            )}
                            {errors.amount ? (
                                <span className="text-danger d-block fw-400 fs-small mt-2">
                                    {errors.amount}
                                </span>
                            ) : null}
                        </div>

                        {/* Details */}
                        {isVisible("details") && (
                            <div className="col-12 mb-2">
                                <label className="form-label" htmlFor="expense-details">
                                    {detailsLabel}:
                                </label>
                                {isRequired("details") && <span className="required" />}
                                <textarea
                                    id="expense-details"
                                    name="details"
                                    className="form-control"
                                    rows="3"
                                    placeholder={placeholderText("expense.input.details.placeholder.label")}
                                    onChange={onChangeInput}
                                    value={expenseValue.details || ""}
                                />
                                {getHelpText("details") && (
                                    <small className="text-muted d-block mt-1 fs-8">
                                        {getHelpText("details")}
                                    </small>
                                )}
                                {errors.details ? (
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors.details}
                                    </span>
                                ) : null}
                            </div>
                        )}

                        <ModelFooter
                            onEditRecord={singleExpense}
                            onSubmit={onSubmit}
                            editDisabled={disabled}
                            link="/user/expenses"
                            addDisabled={
                                !expenseValue.date ||
                                !expenseValue.expense_category_id ||
                                !expenseValue.amount
                            }
                        />
                    </div>
                </Form>
            </div>
        </div>
    );
};

const mapStateToProps = (state) => {
    const { frontSetting, users } = state;
    return { frontSetting, users };
};

export default connect(mapStateToProps, { editExpense, fetchUsers })(ExpenseForm);
