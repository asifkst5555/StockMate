import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteMainProduct = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="main_product"
        entityLabel={getFormattedMessage("product.title") || "Product"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/main-products/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteMainProduct;
