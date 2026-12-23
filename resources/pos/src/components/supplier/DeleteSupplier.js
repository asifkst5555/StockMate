import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteSupplier = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="supplier"
        entityLabel={getFormattedMessage("supplier.title") || "Supplier"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/suppliers/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteSupplier;
