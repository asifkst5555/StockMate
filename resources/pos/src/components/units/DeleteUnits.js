import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteUnits = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="unit"
        entityLabel={getFormattedMessage("unit.title") || "Unit"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/units/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteUnits;
