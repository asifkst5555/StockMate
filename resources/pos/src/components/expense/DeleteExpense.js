import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteExpense = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="expense"
        entityLabel={getFormattedMessage("expense.title") || "Expense"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/expenses/${onDelete.id}` : null}
        mode="transaction"
    />
);

export default DeleteExpense;
