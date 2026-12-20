import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Checkbox from '@/Components/Checkbox';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

const permissionLabels = {
    'usuarios.ver': 'Ver usuarios',
    'usuarios.crear': 'Crear usuarios',
    'usuarios.editar': 'Editar usuarios',
    'usuarios.eliminar': 'Eliminar usuarios',
    'roles.ver': 'Ver roles',
    'roles.crear': 'Crear roles',
    'roles.editar': 'Editar roles',
    'roles.eliminar': 'Eliminar roles',
    'conductores.ver': 'Ver conductores',
    'conductores.crear': 'Crear conductores',
    'conductores.editar': 'Editar conductores',
    'conductores.eliminar': 'Eliminar conductores',
    'conductores.aprobar': 'Aprobar conductores',
    'conductores.suspender': 'Suspender conductores',
    'conductores.pagar': 'Pagar conductores',
    'pedidos.ver': 'Ver pedidos',
    'pedidos.crear': 'Crear pedidos',
    'pedidos.editar': 'Editar pedidos',
    'pedidos.eliminar': 'Eliminar pedidos',
    'pedidos.validar': 'Validar pedidos',
    'pedidos.asignar': 'Asignar pedidos',
    'pagos.ver': 'Ver pagos',
    'pagos.verificar': 'Verificar pagos',
    'pagos.rechazar': 'Rechazar pagos',
    'pagos.reembolsar': 'Reembolsar pagos',
    'billeteras.ver': 'Ver billeteras',
    'billeteras.ajustar': 'Ajustar billeteras',
    'billeteras.retirar': 'Retirar de billeteras',
    'viajes.ver': 'Ver viajes',
    'viajes.crear': 'Crear viajes',
    'viajes.editar': 'Editar viajes',
    'viajes.eliminar': 'Eliminar viajes',
    'configuracion.ver': 'Ver configuración',
    'configuracion.editar': 'Editar configuración',
    'tasas_cambio.ver': 'Ver tasas de cambio',
    'tasas_cambio.crear': 'Crear tasas de cambio',
    'tasas_cambio.editar': 'Editar tasas de cambio',
    'tasas_cambio.eliminar': 'Eliminar tasas de cambio',
    'reportes.ver': 'Ver reportes',
    'reportes.exportar': 'Exportar reportes',
    'calificaciones.ver': 'Ver calificaciones',
};

const groupLabels = {
    usuarios: 'Usuarios',
    roles: 'Roles y permisos',
    conductores: 'Conductores',
    pedidos: 'Pedidos',
    pagos: 'Pagos',
    billeteras: 'Billeteras',
    viajes: 'Viajes',
    configuracion: 'Configuración',
    tasas_cambio: 'Tasas de cambio',
    reportes: 'Reportes',
    calificaciones: 'Calificaciones',
};

export default function Index({ roles, permissions }) {
    const { auth } = usePage().props;
    const can = (permission) => auth.permissions.includes(permission);

    const [isModalOpen, setIsModalOpen] = useState(false);
    const [isPermissionModalOpen, setIsPermissionModalOpen] = useState(false);
    const [editingRole, setEditingRole] = useState(null);
    const [editingPermission, setEditingPermission] = useState(null);

    const form = useForm({
        name: '',
        permissions: [],
    });

    const permissionForm = useForm({
        name: '',
    });

    const groupedPermissions = permissions.reduce((groups, permission) => {
        const group = permission.split('.')[0];
        groups[group] = [...(groups[group] ?? []), permission];

        return groups;
    }, {});

    const openCreateModal = () => {
        setEditingRole(null);
        form.reset();
        form.clearErrors();
        setIsModalOpen(true);
    };

    const openEditModal = (role) => {
        setEditingRole(role);
        form.setData({
            name: role.name,
            permissions: [...role.permissions],
        });
        form.clearErrors();
        setIsModalOpen(true);
    };

    const closeModal = () => {
        setIsModalOpen(false);
        form.reset();
        form.clearErrors();
    };

    const openPermissionModal = () => {
        setEditingPermission(null);
        permissionForm.reset();
        permissionForm.clearErrors();
        setIsPermissionModalOpen(true);
    };

    const openEditPermissionModal = (permission) => {
        setEditingPermission(permission);
        permissionForm.setData({ name: permission });
        permissionForm.clearErrors();
        setIsPermissionModalOpen(true);
    };

    const closePermissionModal = () => {
        setIsPermissionModalOpen(false);
        setEditingPermission(null);
        permissionForm.reset();
        permissionForm.clearErrors();
    };

    const submitPermission = (event) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => closePermissionModal(),
        };

        if (editingPermission) {
            permissionForm.put(
                route('permisos.update', editingPermission),
                options,
            );
        } else {
            permissionForm.post(route('permisos.store'), options);
        }
    };

    const deletePermission = (permission) => {
        if (
            window.confirm(
                `¿Eliminar el permiso "${permission}"? Se quitará de todos los roles que lo tengan asignado.`,
            )
        ) {
            router.delete(route('permisos.destroy', permission), {
                preserveScroll: true,
            });
        }
    };

    const submit = (event) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        };

        if (editingRole) {
            form.put(route('roles.update', editingRole.id), options);
        } else {
            form.post(route('roles.store'), options);
        }
    };

    const togglePermission = (permission, checked) => {
        form.setData(
            'permissions',
            checked
                ? [...form.data.permissions, permission]
                : form.data.permissions.filter((name) => name !== permission),
        );
    };

    const toggleGroup = (groupPermissions) => {
        const allSelected = groupPermissions.every((permission) =>
            form.data.permissions.includes(permission),
        );

        form.setData(
            'permissions',
            allSelected
                ? form.data.permissions.filter(
                      (permission) =>
                          !groupPermissions.includes(permission),
                  )
                : [
                      ...new Set([
                          ...form.data.permissions,
                          ...groupPermissions,
                      ]),
                  ],
        );
    };

    const deleteRole = (role) => {
        if (
            window.confirm(
                `¿Eliminar el rol "${role.name}"? Los usuarios que lo tengan quedarán sin este rol.`,
            )
        ) {
            router.delete(route('roles.destroy', role.id), {
                preserveScroll: true,
            });
        }
    };

    const capitalize = (value) =>
        value.charAt(0).toUpperCase() + value.slice(1);

    const groupLabel = (group) =>
        groupLabels[group] ?? capitalize(group.replace(/_/g, ' '));

    const permissionLabel = (permission) => {
        if (permissionLabels[permission]) {
            return permissionLabels[permission];
        }

        const [group, ...actionParts] = permission.split('.');

        if (!group || actionParts.length === 0) {
            return permission;
        }

        return `${capitalize(actionParts.join('.').replace(/_/g, ' '))} ${group.replace(/_/g, ' ')}`;
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Roles y permisos</h3>
                        <p className="text-secondary mb-0">
                            Define qué puede hacer cada tipo de usuario.
                        </p>
                    </div>

                    {can('roles.crear') && (
                        <div className="d-flex flex-wrap gap-2">
                            <SecondaryButton onClick={openPermissionModal}>
                                <i className="bi bi-key me-2"></i>
                                Nuevo permiso
                            </SecondaryButton>
                            <PrimaryButton onClick={openCreateModal}>
                                <i className="bi bi-plus-lg me-2"></i>
                                Nuevo rol
                            </PrimaryButton>
                        </div>
                    )}
                </div>
            }
        >
            <Head title="Roles y permisos" />

            <div className="alert alert-info d-flex gap-2" role="alert">
                <i className="bi bi-info-circle-fill"></i>
                <div>
                    El rol <strong>admin</strong> es un rol protegido: tiene
                    todos los permisos y no puede editarse ni eliminarse.
                </div>
            </div>

            <div className="card">
                <div className="card-body p-0">
                    <div className="table-responsive">
                        <table className="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th className="ps-3">Rol</th>
                                    <th>Usuarios</th>
                                    <th>Permisos</th>
                                    <th className="text-end pe-3">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {roles.map((role) => (
                                    <tr key={role.id}>
                                        <td className="ps-3">
                                            <div className="d-flex align-items-center gap-2">
                                                <span className="fw-semibold">
                                                    {role.name}
                                                </span>
                                                {role.name === 'admin' && (
                                                    <span className="badge text-bg-primary">
                                                        <i className="bi bi-lock-fill me-1"></i>
                                                        Protegido
                                                    </span>
                                                )}
                                            </div>
                                        </td>
                                        <td className="text-secondary">
                                            {role.users_count}
                                        </td>
                                        <td>
                                            <div className="d-flex flex-wrap gap-1">
                                                {role.name === 'admin' ? (
                                                    <span className="badge text-bg-success">
                                                        Todos los permisos
                                                    </span>
                                                ) : role.permissions
                                                      .length === 0 ? (
                                                    <span className="text-secondary small">
                                                        Sin permisos
                                                    </span>
                                                ) : (
                                                    role.permissions.map(
                                                        (permission) => (
                                                            <span
                                                                key={
                                                                    permission
                                                                }
                                                                className="badge text-bg-light border permission-badge"
                                                            >
                                                                {permissionLabel(
                                                                    permission,
                                                                )}
                                                            </span>
                                                        ),
                                                    )
                                                )}
                                            </div>
                                        </td>
                                        <td className="text-end pe-3 table-actions">
                                            {role.name !== 'admin' && (
                                                <div className="d-inline-flex gap-1">
                                                    {can('roles.editar') && (
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-outline-primary"
                                                            onClick={() =>
                                                                openEditModal(
                                                                    role,
                                                                )
                                                            }
                                                        >
                                                            <i className="bi bi-pencil me-1"></i>
                                                            Editar
                                                        </button>
                                                    )}

                                                    {can('roles.eliminar') && (
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-outline-danger"
                                                            onClick={() =>
                                                                deleteRole(role)
                                                            }
                                                        >
                                                            <i className="bi bi-trash me-1"></i>
                                                            Eliminar
                                                        </button>
                                                    )}
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div className="card mt-4">
                <div className="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span className="fw-semibold">Permisos del sistema</span>
                    <span className="text-secondary small">
                        {permissions.length} permisos
                    </span>
                </div>
                <div className="card-body p-0">
                    <div className="table-responsive">
                        <table className="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th className="ps-3">Permiso</th>
                                    <th>Grupo</th>
                                    <th>Nombre técnico</th>
                                    <th className="text-end pe-3">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {permissions.map((permission) => {
                                    const [group] = permission.split('.');

                                    return (
                                        <tr key={permission}>
                                            <td className="ps-3 fw-medium">
                                                {permissionLabel(permission)}
                                            </td>
                                            <td>
                                                <span className="badge text-bg-light border">
                                                    {groupLabel(group)}
                                                </span>
                                            </td>
                                            <td>
                                                <code>{permission}</code>
                                            </td>
                                            <td className="text-end pe-3 table-actions">
                                                <div className="d-inline-flex gap-1">
                                                    {can('roles.editar') && (
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-outline-primary"
                                                            onClick={() =>
                                                                openEditPermissionModal(
                                                                    permission,
                                                                )
                                                            }
                                                        >
                                                            <i className="bi bi-pencil me-1"></i>
                                                            Editar
                                                        </button>
                                                    )}
                                                    {can('roles.eliminar') && (
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-outline-danger"
                                                            onClick={() =>
                                                                deletePermission(
                                                                    permission,
                                                                )
                                                            }
                                                        >
                                                            <i className="bi bi-trash me-1"></i>
                                                            Eliminar
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <Modal
                show={isPermissionModalOpen}
                onClose={closePermissionModal}
                maxWidth="md"
            >
                <form onSubmit={submitPermission}>
                    <div className="modal-header">
                        <h5 className="modal-title">
                            {editingPermission
                                ? 'Editar permiso'
                                : 'Nuevo permiso'}
                        </h5>
                        <button
                            type="button"
                            className="btn-close"
                            onClick={closePermissionModal}
                            aria-label="Cerrar"
                        ></button>
                    </div>

                    <div className="modal-body">
                        <p className="text-secondary small mb-3">
                            {editingPermission
                                ? 'Actualiza el nombre del permiso. Los roles que lo tengan asignado conservarán el acceso.'
                                : 'Crea un permiso personalizado para asignarlo posteriormente a los roles.'}
                        </p>

                        <div className="mb-3">
                            <InputLabel
                                htmlFor="permission_name"
                                value="Nombre del permiso"
                            />
                            <TextInput
                                id="permission_name"
                                value={permissionForm.data.name}
                                onChange={(event) =>
                                    permissionForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                                className="mt-1"
                                placeholder="ej. viajes.aprobar"
                            />
                            <div className="form-text">
                                Usa el formato modulo.accion en minúsculas.
                            </div>
                            <InputError message={permissionForm.errors.name} />
                        </div>
                    </div>

                    <div className="modal-footer">
                        <SecondaryButton
                            onClick={closePermissionModal}
                            disabled={permissionForm.processing}
                        >
                            Cancelar
                        </SecondaryButton>
                        <PrimaryButton disabled={permissionForm.processing}>
                            {editingPermission
                                ? 'Guardar cambios'
                                : 'Crear permiso'}
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>

            <Modal show={isModalOpen} onClose={closeModal} maxWidth="lg">
                <form onSubmit={submit}>
                    <div className="modal-header">
                        <h5 className="modal-title">
                            {editingRole ? 'Editar rol' : 'Nuevo rol'}
                        </h5>
                        <button
                            type="button"
                            className="btn-close"
                            onClick={closeModal}
                            aria-label="Cerrar"
                        ></button>
                    </div>

                    <div className="modal-body">
                        <p className="text-secondary small mb-3">
                            Asigna un nombre y marca los permisos que tendrá
                            este rol.
                        </p>

                        <div className="mb-3">
                            <InputLabel htmlFor="role_name" value="Nombre" />
                            <TextInput
                                id="role_name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                className="mt-1"
                                placeholder="ej. editor"
                            />
                            <InputError message={form.errors.name} />
                        </div>

                        {Object.entries(groupedPermissions).map(
                            ([group, groupPermissions]) => (
                                <div className="card mb-3" key={group}>
                                    <div className="card-header d-flex justify-content-between align-items-center">
                                        <span className="fw-semibold">
                                            {groupLabel(group)}
                                        </span>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                toggleGroup(groupPermissions)
                                            }
                                            className="btn btn-link btn-sm p-0 text-decoration-none"
                                        >
                                            {groupPermissions.every(
                                                (permission) =>
                                                    form.data.permissions.includes(
                                                        permission,
                                                    ),
                                            )
                                                ? 'Quitar todos'
                                                : 'Seleccionar todos'}
                                        </button>
                                    </div>
                                    <div className="card-body">
                                        <div className="row g-2">
                                            {groupPermissions.map(
                                                (permission) => (
                                                    <div
                                                        className="col-12 col-sm-6"
                                                        key={permission}
                                                    >
                                                        <div className="form-check">
                                                            <Checkbox
                                                                id={`permission-${permission}`}
                                                                checked={form.data.permissions.includes(
                                                                    permission,
                                                                )}
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    togglePermission(
                                                                        permission,
                                                                        event
                                                                            .target
                                                                            .checked,
                                                                    )
                                                                }
                                                            />
                                                            <label
                                                                className="form-check-label"
                                                                htmlFor={`permission-${permission}`}
                                                            >
                                                                {permissionLabel(
                                                                    permission,
                                                                )}
                                                            </label>
                                                        </div>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    </div>
                                </div>
                            ),
                        )}
                        <InputError message={form.errors.permissions} />
                    </div>

                    <div className="modal-footer">
                        <SecondaryButton
                            onClick={closeModal}
                            disabled={form.processing}
                        >
                            Cancelar
                        </SecondaryButton>
                        <PrimaryButton disabled={form.processing}>
                            {editingRole ? 'Guardar cambios' : 'Crear rol'}
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
