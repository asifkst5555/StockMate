import React from "react";
import LifecycleActionModal from "../../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../../shared/sharedMethod";

const DeleteTax = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="tax"
        entityLabel={getFormattedMessage("tax.title") || "Tax"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/taxes/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteTax;
