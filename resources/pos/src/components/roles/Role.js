import React, { useState } from "react";
import { connect } from "react-redux";
import { Modal, Button, Form } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faCopy, faEye, faPenToSquare, faTrash, faUsers } from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../MasterLayout";
import ReactDataTable from "../../shared/table/ReactDataTable";
import { fetchRoles, cloneRole } from "../../store/action/roleAction";
import DeleteRole from "./DeleteRole";
import TabTitle from "../../shared/tab-title/TabTitle";
import {
    getFormattedDate,
    getFormattedMessage,
    getPermission,
    placeholderText,
} from "../../shared/sharedMethod";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import { Permissions } from "../../constants";
import { useNavigate } from "react-router";

const Role = (props) => {
    const { roles, fetchRoles, cloneRole, totalRecord, isLoading, allConfigData, isCallFetchDataApi } = props;
    const [deleteModel, setDeleteModel] = useState(false);
    const [isDelete, setIsDelete] = useState(null);
    const [cloneTarget, setCloneTarget] = useState(null);
    const [cloneName, setCloneName] = useState("");
    const [cloning, setCloning] = useState(false);
    const navigate = useNavigate();

    const onClickDeleteModel = (target = null) => {
        setDeleteModel(!deleteModel);
        setIsDelete(target);
    };

    const itemsValue =
        roles.length >= 0 &&
        roles.map((role) => ({
            date: getFormattedDate(role.attributes.created_at, allConfigData && allConfigData),
            name: role.attributes.display_name || role.attributes.name,
            raw_name: role.attributes.name,
            description: role.attributes.description,
            id: role.id,
            is_default: Boolean(role.attributes.is_default),
            is_system: Boolean(role.attributes.is_system),
            is_system_preset: Boolean(role.attributes.is_system_preset),
            is_customized: Boolean(role.attributes.is_customized),
            template_key: role.attributes.template_key,
            users_count: Number(role.attributes.users_count ?? 0),
        }));

    const onChange = (filter) => {
        fetchRoles(filter, true);
    };

    const goToEdit = (item) => {
        navigate("/user/roles/edit/" + item.id);
    };

    const goToView = (item) => {
        navigate("/user/roles/view/" + item.id);
    };

    const openCloneModal = (item) => {
        setCloneTarget(item);
        setCloneName(`${item.name} Custom`);
    };

    const handleConfirmClone = async (e) => {
        e.preventDefault();
        if (!cloneTarget) return;
        setCloning(true);
        const res = await cloneRole(
            cloneTarget.id,
            { name: cloneName.trim() || `${cloneTarget.name} Custom` },
            navigate
        );
        setCloning(false);
        if (res?.ok) {
            setCloneTarget(null);
            setCloneName("");
        }
    };

    const canViewRoles =
        getPermission(allConfigData?.permissions, Permissions.VIEW_ROLES) ||
        getPermission(allConfigData?.permissions, Permissions.MANAGE_ROLES);
    const canCreateRoles =
        getPermission(allConfigData?.permissions, Permissions.CREATE_ROLES) ||
        getPermission(allConfigData?.permissions, Permissions.MANAGE_ROLES);
    const canEditRoles =
        getPermission(allConfigData?.permissions, Permissions.EDIT_ROLES) ||
        getPermission(allConfigData?.permissions, Permissions.MANAGE_ROLES);
    const canDeleteRoles =
        getPermission(allConfigData?.permissions, Permissions.DELETE_ROLES) ||
        getPermission(allConfigData?.permissions, Permissions.MANAGE_ROLES);

    const columns = [
        {
            name: getFormattedMessage("globally.input.name.label"),
            selector: (row) => row.name,
            sortable: true,
            sortField: "name",
            grow: 2,
            cell: (row) => (
                <div className="py-1">
                    <div className="d-flex align-items-center gap-2 flex-wrap">
                        <span className="fw-semibold text-dark">{row.name}</span>
                        {row.is_system_preset ? (
                            <span
                                className="badge"
                                style={{
                                    backgroundColor: "#EEF2FF",
                                    color: "#1E3A8A",
                                    border: "1px solid #C7D2FE",
                                    fontWeight: 600,
                                    fontSize: "11px",
                                }}
                            >
                                System Template
                            </span>
                        ) : row.is_default || row.is_system ? (
                            <span
                                className="badge"
                                style={{
                                    backgroundColor: "#F1F5F9",
                                    color: "#334155",
                                    border: "1px solid #CBD5E1",
                                    fontWeight: 600,
                                    fontSize: "11px",
                                }}
                            >
                                System Role
                            </span>
                        ) : (
                            <span
                                className="badge"
                                style={{
                                    backgroundColor: "#FFF7ED",
                                    color: "#C2410C",
                                    border: "1px solid #FED7AA",
                                    fontWeight: 600,
                                    fontSize: "11px",
                                }}
                            >
                                {row.is_customized ? "Customized Role" : "Custom Role"}
                            </span>
                        )}
                    </div>
                    {row.description ? (
                        <div className="text-muted small mt-1" style={{ maxWidth: "460px" }}>
                            {row.description}
                        </div>
                    ) : null}
                </div>
            ),
        },
        {
            name: "Assigned Users",
            selector: (row) => row.users_count,
            sortable: false,
            cell: (row) => (
                <span className="badge bg-light text-dark border px-3 py-2 fw-medium">
                    <FontAwesomeIcon icon={faUsers} className="me-1 text-secondary" />
                    {row.users_count} {row.users_count === 1 ? "user" : "users"}
                </span>
            ),
        },
        {
            name: getFormattedMessage("react-data-table.date.column.label"),
            selector: (row) => row.date,
            sortField: "date",
            sortable: false,
            cell: (row) => (
                <span className="badge bg-light text-dark border fw-normal px-3 py-2">
                    {row.date}
                </span>
            ),
        },
        ...(canViewRoles || canCreateRoles || canEditRoles || canDeleteRoles
            ? [
                  {
                      name: getFormattedMessage("react-data-table.action.column.label"),
                      right: true,
                      ignoreRowClick: true,
                      allowOverflow: true,
                      button: true,
                      width: "160px",
                      cell: (row) => {
                          const isProtectedSystem =
                              row.is_default || row.is_system || row.is_system_preset;
                          return (
                              <div className="sm-row-actions" role="group" aria-label="Role Actions">
                                  {canViewRoles && (
                                      <button
                                          type="button"
                                          title="View Permissions"
                                          aria-label="View Permissions"
                                          className="sm-row-action-btn sm-row-action-btn--view"
                                          onClick={(e) => {
                                              e.stopPropagation();
                                              goToView(row);
                                          }}
                                      >
                                          <FontAwesomeIcon icon={faEye} />
                                      </button>
                                  )}
                                  {canCreateRoles && (
                                      <button
                                          type="button"
                                          title="Clone Role"
                                          aria-label="Clone Role"
                                          className="sm-row-action-btn sm-row-action-btn--price"
                                          onClick={(e) => {
                                              e.stopPropagation();
                                              openCloneModal(row);
                                          }}
                                      >
                                          <FontAwesomeIcon icon={faCopy} />
                                      </button>
                                  )}
                                  {!isProtectedSystem && canEditRoles && (
                                      <button
                                          type="button"
                                          title={placeholderText("globally.edit-btn")}
                                          aria-label={placeholderText("globally.edit-btn")}
                                          className="sm-row-action-btn sm-row-action-btn--edit"
                                          onClick={(e) => {
                                              e.stopPropagation();
                                              goToEdit(row);
                                          }}
                                      >
                                          <FontAwesomeIcon icon={faPenToSquare} />
                                      </button>
                                  )}
                                  {!isProtectedSystem && canDeleteRoles && (
                                      <button
                                          type="button"
                                          title={
                                              row.users_count > 0
                                                  ? "Reassign users before deleting this role"
                                                  : placeholderText("globally.delete.tooltip.label")
                                          }
                                          aria-label={placeholderText("globally.delete.tooltip.label")}
                                          className="sm-row-action-btn sm-row-action-btn--delete"
                                          onClick={(e) => {
                                              e.stopPropagation();
                                              onClickDeleteModel(row);
                                          }}
                                      >
                                          <FontAwesomeIcon icon={faTrash} />
                                      </button>
                                  )}
                              </div>
                          );
                      },
                  },
              ]
            : []),
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("roles.title")} />
            <ReactDataTable
                columns={columns}
                items={itemsValue}
                onChange={onChange}
                {...(canCreateRoles && {
                    to: "/user/roles/create",
                    buttonValue: getFormattedMessage("role.create.title"),
                })}
                totalRows={totalRecord}
                isLoading={isLoading}
                isCallFetchDataApi={isCallFetchDataApi}
            />
            <DeleteRole
                onClickDeleteModel={onClickDeleteModel}
                deleteModel={deleteModel}
                onDelete={isDelete}
            />
            <Modal show={Boolean(cloneTarget)} onHide={() => !cloning && setCloneTarget(null)} centered>
                <Form onSubmit={handleConfirmClone}>
                    <Modal.Header closeButton={!cloning}>
                        <Modal.Title>Clone Role to Custom Role</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <p className="text-muted small mb-3">
                            Create an editable custom role based on <strong>{cloneTarget?.name}</strong> without modifying the original role or existing users.
                        </p>
                        <Form.Group>
                            <Form.Label className="fw-semibold">New Custom Role Name</Form.Label>
                            <Form.Control
                                type="text"
                                maxLength={50}
                                value={cloneName}
                                onChange={(e) => setCloneName(e.target.value)}
                                placeholder="e.g. Store Supervisor"
                                required
                            />
                        </Form.Group>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="light" onClick={() => setCloneTarget(null)} disabled={cloning}>
                            Cancel
                        </Button>
                        <Button variant="primary" type="submit" disabled={cloning || !cloneName.trim()}>
                            {cloning ? "Cloning..." : "Create Custom Clone"}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { roles, totalRecord, isLoading, allConfigData, isCallFetchDataApi } = state;
    return { roles, totalRecord, isLoading, allConfigData, isCallFetchDataApi };
};
export default connect(mapStateToProps, { fetchRoles, cloneRole })(Role);
