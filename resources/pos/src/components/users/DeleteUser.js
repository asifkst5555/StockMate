import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteUser = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="user"
        entityLabel={getFormattedMessage("users.table.user.column.title") || "User"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/users/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteUser;
