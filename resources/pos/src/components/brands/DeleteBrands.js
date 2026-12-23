import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteBrands = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="brand"
        entityLabel={getFormattedMessage("brand.title") || "Brand"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/brands/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteBrands;
