import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeletePurchase = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="purchase"
        entityLabel={getFormattedMessage("purchase.title") || "Purchase"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/purchases/${onDelete.id}` : null}
        mode="transaction"
    />
);

export default DeletePurchase;
