import { useEffect, useRef } from 'react';
import { connect } from 'react-redux';
import { deleteSale } from '../../store/action/salesAction';
import { useInteraction } from '../../shared/interaction/InteractionProvider';

/**
 * Legacy wrapper delegating Sale deletion confirmation to centralized InteractionProvider.
 */
const DeleteSale = ({ deleteSale, onDelete, deleteModel, onClickDeleteModel }) => {
    const { confirmAction } = useInteraction();
    const activeSaleIdRef = useRef(null);

    useEffect(() => {
        if (!deleteModel || !onDelete?.id) {
            activeSaleIdRef.current = null;
            return;
        }
        if (activeSaleIdRef.current === onDelete.id) {
            return;
        }
        activeSaleIdRef.current = onDelete.id;

        confirmAction({
            title: 'Confirm Sale Deletion',
            details: onDelete.reference_code ? `Reference: ${onDelete.reference_code}` : null,
            message:
                'Are you sure you want to delete this sale? This action may affect inventory and financial records and may not be reversible.',
            variant: 'danger',
            confirmText: 'Yes, Delete Sale',
            cancelText: 'No, Keep Sale',
            onConfirm: async () => {
                let apiError = null;
                const ok = await deleteSale(onDelete.id, (msg) => {
                    apiError = msg;
                });
                if (ok !== true) {
                    throw new Error(apiError || 'Failed to delete sale. Please try again.');
                }
            },
        }).finally(() => {
            activeSaleIdRef.current = null;
            onClickDeleteModel?.(false);
        });
    }, [deleteModel, onDelete, deleteSale, confirmAction, onClickDeleteModel]);

    return null;
};

export default connect(null, { deleteSale })(DeleteSale);
