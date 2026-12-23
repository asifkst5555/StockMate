import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteBaseUnits = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="base_unit"
        entityLabel={getFormattedMessage("base-unit.title") || "Base Unit"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/base-units/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteBaseUnits;
