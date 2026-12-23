import React, { useEffect, useMemo, useState } from 'react';
import { Form } from 'react-bootstrap-v5';
import { connect } from 'react-redux';
import { Link, useNavigate } from 'react-router-dom';
import { editRole, cloneRole } from '../../store/action/roleAction';
import { getFormattedMessage, placeholderText } from "../../shared/sharedMethod";
import { Table } from 'react-bootstrap';

const EMPTY_ARRAY = [];

const RoleForm = (props) => {
    const {
        addRolesData,
        singleRole,
        editRole,
        cloneRole,
        permissionsArray,
        id,
        extraPermissions = EMPTY_ARRAY,
        initialSelectedExtraIds = EMPTY_ARRAY,
        assignedUsersCount = 0,
        isReadOnly = false,
        isSystemPreset = false,
        canClone = false,
    } = props;
    const navigate = useNavigate();
    const [rolesValue, setRolesValue] = useState({
        name: '',
        permissions: []
    });
    const [selectedExtraIds, setSelectedExtraIds] = useState([]);
    const [errors, setErrors] = useState({ name: '', permissions: '' });

    const extraSyncKey = (initialSelectedExtraIds || []).map(Number).sort((a, b) => a - b).join(',');

    useEffect(() => {
        setRolesValue({
            name: singleRole?.name || '',
            permissions: singleRole?.permissions ? singleRole.permissions : permissionsArray
        });
        setSelectedExtraIds((initialSelectedExtraIds || []).map(Number));
    }, [singleRole, extraSyncKey]);

    const saveButtonEnable = useMemo(() => {
        const selectedIds = rolesValue.permissions.flatMap(p =>
            p.attributes.child_permissions.filter(cp => cp.selected).map(cp => cp.id)
        );
        return Array.from(new Set([...selectedIds, ...selectedExtraIds]));
    }, [rolesValue.permissions, selectedExtraIds]);

    const allChecked = useMemo(() => {
        const crudAllChecked =
            rolesValue.permissions.length > 0 &&
            rolesValue.permissions.every(p =>
                p.attributes.child_permissions.every(cp => cp.selected)
            );
        const extraAllChecked =
            extraPermissions.length === 0 ||
            extraPermissions.every((ep) => selectedExtraIds.includes(Number(ep.id)));
        return crudAllChecked && extraAllChecked;
    }, [rolesValue.permissions, selectedExtraIds, extraPermissions]);

    const handleValidation = () => {
        const errors = {};
        let isValid = true;

        if (!rolesValue.name) {
            errors.name = getFormattedMessage("globally.input.name.validate.label");
            isValid = false;
        } else if (rolesValue.name.length > 50) {
            errors.name = getFormattedMessage("brand.input.name.valid.validate.label");
            isValid = false;
        }

        if (saveButtonEnable.length === 0) {
            errors.permissions = "Please select permissions";
            isValid = false;
        }

        setErrors(errors);
        return isValid;
    };

    const onChangeInput = (e) => {
        if (isReadOnly) return;
        setRolesValue({ ...rolesValue, [e.target.name]: e.target.value });
        setErrors({});
    };

    const handleChanged = (e, permission = null, child = null) => {
        if (isReadOnly) return;
        const checked = e.target.checked;
        if (e.target.name === 'all_check' && extraPermissions.length > 0) {
            setSelectedExtraIds(checked ? extraPermissions.map((ep) => Number(ep.id)) : []);
        }

        const updatedPermissions = rolesValue.permissions.map(p => {
            if (e.target.name === 'all_check') {
                return {
                    ...p,
                    attributes: {
                        ...p.attributes,
                        child_permissions: p.attributes.child_permissions.map(cp => ({
                            ...cp,
                            selected: checked
                        }))
                    }
                };
            }

            // Handle "Select All" for individual permission row
            if (e.target.name === `select_all_${permission.id}`) {
                return {
                    ...p,
                    attributes: {
                        ...p.attributes,
                        child_permissions: p.id === permission.id
                            ? p.attributes.child_permissions.map(cp => ({
                                ...cp,
                                selected: checked
                            }))
                            : p.attributes.child_permissions
                    }
                };
            }

            if (p.id === permission.id) {
                const updatedChildren = p.attributes.child_permissions.map(cp => {
                    if (cp.id === child.id) {
                        return { ...cp, selected: checked };
                    }

                    if (
                        (child.name.startsWith('create_') || child.name.startsWith('edit_') || child.name.startsWith('delete_')) &&
                        cp.name.startsWith('view_') &&
                        checked
                    ) {
                        return { ...cp, selected: true };
                    }

                    if (
                        cp.name.startsWith('view_') &&
                        (child.name.startsWith('create_') || child.name.startsWith('edit_') || child.name.startsWith('delete_')) &&
                        !checked
                    ) {
                        return cp;
                    }
                    return cp;
                });
                return {
                    ...p,
                    attributes: {
                        ...p.attributes,
                        child_permissions: updatedChildren
                    }
                };
            }
            return p;
        });

        setRolesValue(prev => ({ ...prev, permissions: updatedPermissions }));
    };

    const toggleExtraPermission = (permId, checked) => {
        if (isReadOnly) return;
        const numId = Number(permId);
        setSelectedExtraIds((prev) =>
            checked ? Array.from(new Set([...prev, numId])) : prev.filter((x) => x !== numId)
        );
    };

    const collectFlatPermissionIds = () => {
        const matrixIds = rolesValue.permissions.flatMap((p) =>
            p.attributes.child_permissions
                .filter((cp) => cp.selected)
                .map((cp) => Number(cp.id))
        );
        return Array.from(new Set([...matrixIds, ...selectedExtraIds.map(Number)])).filter(
            (itemId) => Number.isInteger(itemId) && itemId > 0
        );
    };

    const onSubmit = (e) => {
        e.preventDefault();
        if (isReadOnly) return;
        if (handleValidation()) {
            const payload = {
                ...rolesValue,
                permissions: collectFlatPermissionIds(),
            };

            addRolesData(payload);
        }
    };

    const onEdit = (e) => {
        e.preventDefault();
        if (isReadOnly) return;
        if (handleValidation()) {
            const payload = {
                ...rolesValue,
                permissions: collectFlatPermissionIds(),
            };
            editRole(id, payload, navigate);
        }
    };

    return (
        <div className='container-fluid pt-10'>
            <div className='card custom-card p-5 bg-white'>
                <Form className='m-4'>
                    {isSystemPreset && (
                        <div
                            className='alert alert-info d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4'
                            data-testid='role-system-template-banner'
                        >
                            <div>
                                <strong>System Role Template (Read-Only):</strong> Predefined Store templates are protected from direct modification.
                            </div>
                            {canClone && id && (
                                <button
                                    type='button'
                                    className='btn btn-sm btn-primary'
                                    onClick={() => cloneRole(id, {}, navigate)}
                                >
                                    Clone to Custom Role
                                </button>
                            )}
                        </div>
                    )}

                    {!isReadOnly && singleRole && assignedUsersCount > 0 && (
                        <div
                            className='alert alert-warning mb-4'
                            data-testid='role-assigned-users-warning'
                        >
                            <strong>Assigned Users Impact ({assignedUsersCount}):</strong>{' '}
                            {assignedUsersCount} {assignedUsersCount === 1 ? 'user currently uses' : 'users currently use'} this role. Saving permission updates will immediately change their effective permissions and require re-authentication.
                        </div>
                    )}

                    <div className='row'>
                        <div className='col-md-12'>
                            <Form.Group className='mb-5 form-group'>
                                <Form.Label className='form-label fs-6 fw-bolder text-gray-700 mb-3'>
                                    {getFormattedMessage("globally.input.name.label")}:
                                </Form.Label>
                                <span className='required' />
                                <Form.Control
                                    type='text'
                                    name='name'
                                    placeholder={placeholderText("globally.input.name.placeholder.label")}
                                    className='form-control-solid'
                                    autoFocus={!isReadOnly}
                                    disabled={isReadOnly}
                                    onChange={onChangeInput}
                                    value={rolesValue.name}
                                />
                                <span className='text-danger'>{errors.name}</span>
                            </Form.Group>
                        </div>

                        <Form.Group className='mb-5 form-group'>
                            <div className='d-flex col-md-12 flex-wrap align-items-center justify-content-between gap-2 mb-3'>
                                <div className='d-flex align-items-center flex-wrap gap-3'>
                                    <div>
                                        <Form.Label className='form-label fs-6 fw-bolder text-gray-700 mb-0'>
                                            {getFormattedMessage("role.input.permission.label")}:
                                        </Form.Label>
                                        <span className='required' />
                                    </div>
                                    <span
                                        className='badge'
                                        style={{
                                            backgroundColor: '#FFF7ED',
                                            color: '#C2410C',
                                            border: '1px solid #FED7AA',
                                            fontWeight: 600,
                                            fontSize: '12px',
                                            padding: '6px 10px',
                                            borderRadius: '8px',
                                        }}
                                        data-testid='role-selected-permissions-count'
                                    >
                                        {saveButtonEnable.length} selected
                                    </span>
                                </div>
                                {!isReadOnly && (
                                    <div className='d-flex flex-wrap'>
                                        <label className='form-check form-check-custom form-check-solid form-check-inline d-flex align-items-center my-1 cursor-pointer custom-label'>
                                            <input
                                                type='checkbox'
                                                checked={allChecked}
                                                name='all_check'
                                                onChange={handleChanged}
                                                className='me-2 form-check-input cursor-pointer'
                                            />
                                            <div className='control__indicator' />
                                            <span className='fw-semibold text-dark'>
                                                {getFormattedMessage("role.select.all-permission.label")}
                                            </span>
                                        </label>
                                    </div>
                                )}
                            </div>

                            {extraPermissions.length > 0 && (
                                <div className='mb-4 p-3 rounded border bg-light'>
                                    <div className='fw-semibold text-dark mb-2'>
                                        Granular Reports &amp; Export Permissions
                                    </div>
                                    <div className='d-flex flex-wrap gap-3'>
                                        {extraPermissions.map((ep) => (
                                            <label
                                                key={ep.id}
                                                className='form-check d-flex align-items-center gap-2 mb-0 cursor-pointer'
                                            >
                                                <input
                                                    type='checkbox'
                                                    disabled={isReadOnly}
                                                    checked={selectedExtraIds.includes(Number(ep.id))}
                                                    onChange={(e) => toggleExtraPermission(ep.id, e.target.checked)}
                                                    className='form-check-input mt-0 cursor-pointer'
                                                />
                                                <span className='small text-dark'>{ep.display_name || ep.name}</span>
                                            </label>
                                        ))}
                                    </div>
                                </div>
                            )}

                            <Table responsive hover className='align-middle sm-role-matrix-table mb-2'>
                                <thead>
                                    <tr>
                                        <th>{getFormattedMessage("role.input.permission.label")}</th>
                                        <th className='text-center'>Select All</th>
                                        <th className='text-center'>{getFormattedMessage("globally.view.title")}</th>
                                        <th className='text-center'>{getFormattedMessage("globally.create.title")}</th>
                                        <th className='text-center'>{getFormattedMessage("globally.update.title")}</th>
                                        <th className='text-center'>{getFormattedMessage("globally.delete.title")}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rolesValue.permissions
                                        .slice()
                                        .sort((a, b) =>
                                            (a?.attributes?.display_name || a?.attributes?.name || "").localeCompare(
                                                b?.attributes?.display_name || b?.attributes?.name || ""
                                            )
                                        )
                                        .map((permission) => {
                                        const childPermissionsMap = {};
                                        permission.attributes.child_permissions.forEach((child) => {
                                            if (child.name.startsWith("view_")) childPermissionsMap.view = child;
                                            if (child.name.startsWith("create_")) childPermissionsMap.create = child;
                                            if (child.name.startsWith("edit_")) childPermissionsMap.update = child;
                                            if (child.name.startsWith("delete_")) childPermissionsMap.delete = child;
                                        });

                                        const hasCreateOrEditSelected =
                                            (childPermissionsMap.create && childPermissionsMap.create.selected) ||
                                            (childPermissionsMap.update && childPermissionsMap.update.selected) ||
                                            (childPermissionsMap.delete && childPermissionsMap.delete.selected);

                                        const allPermissionsSelected = Object.values(childPermissionsMap)
                                            .every(permission => permission && permission.selected);

                                        return (
                                            <tr key={permission.id}>
                                                <td>{permission.attributes.display_name || permission.attributes.name}</td>

                                                <td className='text-center'>
                                                    <input
                                                        type="checkbox"
                                                        name={`select_all_${permission.id}`}
                                                        disabled={isReadOnly}
                                                        checked={allPermissionsSelected}
                                                        onChange={(e) => handleChanged(e, permission)}
                                                        className="form-check-input cursor-pointer"
                                                    />
                                                </td>

                                                <td className='text-center'>
                                                    {childPermissionsMap.view ? (
                                                        <input
                                                            type="checkbox"
                                                            disabled={isReadOnly || hasCreateOrEditSelected}
                                                            checked={childPermissionsMap.view.selected || false}
                                                            onChange={(e) =>
                                                                handleChanged(e, permission, childPermissionsMap.view)
                                                            }
                                                            className="form-check-input cursor-pointer"
                                                        />
                                                    ) : null}
                                                </td>

                                                <td className='text-center'>
                                                    {childPermissionsMap.create ? (
                                                        <input
                                                            type="checkbox"
                                                            disabled={isReadOnly}
                                                            checked={childPermissionsMap.create.selected || false}
                                                            onChange={(e) =>
                                                                handleChanged(e, permission, childPermissionsMap.create)
                                                            }
                                                            className="form-check-input cursor-pointer"
                                                        />
                                                    ) : null}
                                                </td>

                                                <td className='text-center'>
                                                    {childPermissionsMap.update ? (
                                                        <input
                                                            type="checkbox"
                                                            disabled={isReadOnly}
                                                            checked={childPermissionsMap.update.selected || false}
                                                            onChange={(e) =>
                                                                handleChanged(e, permission, childPermissionsMap.update)
                                                            }
                                                            className="form-check-input cursor-pointer"
                                                        />
                                                    ) : null}
                                                </td>

                                                <td className='text-center'>
                                                    {childPermissionsMap.delete ? (
                                                        <div className='d-inline-flex flex-column align-items-center'>
                                                            <input
                                                                type="checkbox"
                                                                disabled={isReadOnly}
                                                                checked={childPermissionsMap.delete.selected || false}
                                                                onChange={(e) =>
                                                                    handleChanged(e, permission, childPermissionsMap.delete)
                                                                }
                                                                className="form-check-input cursor-pointer"
                                                            />
                                                            {childPermissionsMap.delete.name === 'delete_products' && (
                                                                <span className='text-danger' style={{ fontSize: '10px', fontWeight: 600 }}>
                                                                    Admin Only
                                                                </span>
                                                            )}
                                                        </div>
                                                    ) : null}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </Table>
                            <span className='text-danger'>{errors.permissions}</span>
                        </Form.Group>

                        <div className='d-flex mt-5'>
                            {!isReadOnly && (
                                singleRole ? (
                                    <div onClick={onEdit}>
                                        <input
                                            className='btn btn-primary me-3'
                                            type='submit'
                                            value={placeholderText("globally.save-btn")}
                                        />
                                    </div>
                                ) : (
                                    <div onClick={onSubmit}>
                                        <input
                                            className='btn btn-primary me-3'
                                            type='submit'
                                            value={placeholderText("globally.save-btn")}
                                        />
                                    </div>
                                )
                            )}
                            <Link
                                to='/user/roles'
                                className='btn btn-light border text-dark me-3'
                            >
                                {isReadOnly ? "Back to Roles" : getFormattedMessage("globally.cancel-btn")}
                            </Link>
                        </div>
                    </div>
                </Form>
            </div>
        </div>
    );
};

export default connect(null, { editRole, cloneRole })(RoleForm);
