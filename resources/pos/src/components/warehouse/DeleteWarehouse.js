import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteWarehouse = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="warehouse"
        entityLabel={getFormattedMessage("warehouse.title") || "Warehouse"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/warehouses/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteWarehouse;
