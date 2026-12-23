import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteVariation = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="variation"
        entityLabel={getFormattedMessage("variation.title") || "Variation"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/variations/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteVariation;
