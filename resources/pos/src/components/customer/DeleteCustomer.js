import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteCustomer = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="customer"
        entityLabel={getFormattedMessage("customer.title") || "Customer"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/customers/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteCustomer;
