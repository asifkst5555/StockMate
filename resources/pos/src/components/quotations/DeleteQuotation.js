import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteQuotation = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="quotation"
        entityLabel={getFormattedMessage("quotation.title") || "Quotation"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/quotations/${onDelete.id}` : null}
        mode="transaction"
    />
);

export default DeleteQuotation;
