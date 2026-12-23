import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeletePaymentMethod = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="payment_method"
        entityLabel={getFormattedMessage("payment.methods.title") || "Payment Method"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/payment-methods/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeletePaymentMethod;
