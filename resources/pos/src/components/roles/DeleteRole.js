import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteRole = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="role"
        entityLabel={getFormattedMessage("role.title") || "Role"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/roles/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteRole;
