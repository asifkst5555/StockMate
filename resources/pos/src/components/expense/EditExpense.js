import React, { useEffect } from "react";
import { connect } from "react-redux";
import { useParams } from "react-router-dom";
import { fetchAllWarehouses } from "../../store/action/warehouseAction";
import HeaderTitle from "../header/HeaderTitle";
import MasterLayout from "../MasterLayout";
import ExpenseForm from "./ExpenseForm";
import { fetchExpense } from "../../store/action/expenseAction";
import { fetchAllExpenseCategories } from "../../store/action/expenseCategoryAction";
import { getFormattedMessage } from "../../shared/sharedMethod";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";

const EditExpense = (props) => {
    const {
        fetchExpense,
        expenses,
        warehouses,
        fetchAllExpenseCategories,
        expenseCategories,
        fetchAllWarehouses,
    } = props;
    const { id } = useParams();

    useEffect(() => {
        fetchExpense(id);
        fetchAllWarehouses();
        fetchAllExpenseCategories();
    }, [fetchExpense, fetchAllWarehouses, fetchAllExpenseCategories, id]);

    const itemsValue =
        expenses &&
        expenses.length === 1 &&
        expenses.map((expense) => ({
            date: expense.attributes.date,
            title: expense.attributes.title || "",
            warehouse_id: expense.attributes.warehouse_id
                ? {
                      value: expense.attributes.warehouse_id,
                      label: expense.attributes.warehouse_name || "",
                  }
                : null,
            expense_category_id: expense.attributes.expense_category_id
                ? {
                      value: expense.attributes.expense_category_id,
                      label: expense.attributes.expense_category_name || "",
                  }
                : null,
            amount: expense.attributes.amount,
            details: expense.attributes.details || "",
            id: expense.id,
            user_id: expense.attributes.user_id
                ? {
                      value: expense.attributes.user_id,
                      label: expense.attributes.user_name || "",
                  }
                : null,
        }));

    return (
        <MasterLayout>
            <TopProgressBar />
            <HeaderTitle
                title={getFormattedMessage("expense.edit.title")}
                to="/user/expenses"
            />
            {expenses && expenses.length === 1 && (
                <ExpenseForm
                    singleExpense={itemsValue}
                    id={id}
                    warehouses={warehouses}
                    expenseCategories={expenseCategories}
                />
            )}
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { expenses, warehouses, expenseCategories } = state;
    return { expenses, warehouses, expenseCategories };
};

export default connect(mapStateToProps, {
    fetchExpense,
    fetchAllWarehouses,
    fetchAllExpenseCategories,
})(EditExpense);
