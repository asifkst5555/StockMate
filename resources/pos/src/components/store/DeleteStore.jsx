import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteStore = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="store"
        entityLabel={getFormattedMessage("store.title") || "Store"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/store/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteStore;
