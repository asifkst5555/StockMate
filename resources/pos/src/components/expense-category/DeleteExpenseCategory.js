import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteExpenseCategory = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="expense_category"
        entityLabel={getFormattedMessage("expense.categories.title") || "Expense Category"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/expense-categories/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteExpenseCategory;
