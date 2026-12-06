import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

const emptyForm = {
    nombre: '',
    tipo: 'transferencia_ves',
    moneda: 'VES',
    es_empresa: true,
    conductor_id: '',
    referencia_requerida: true,
    banco: '',
    titular: '',
    cedula: '',
    cuenta: '',
    telefono: '',
    email: '',
    id_billetera: '',
    predeterminado: false,
    activo: true,
};

const AMBITOS = {
    empresa: 'Empresa',
    conductores: 'Conductores',
};

export default function Index({
    metodos,
    stats,
    conductores,
    tipos,
    filters,
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [ambito, setAmbito] = useState(filters.ambito ?? '');
    const [activo, setActivo] = useState(filters.activo ?? '');
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingMetodo, setEditingMetodo] = useState(null);

    const form = useForm({ ...emptyForm });

    const openCreateModal = () => {
        setEditingMetodo(null);
        form.setData({ ...emptyForm });
        form.clearErrors();
        setIsModalOpen(true);
    };

    const openEditModal = (metodo) => {
        setEditingMetodo(metodo);
        form.setData({
            nombre: metodo.nombre ?? '',
            tipo: metodo.tipo ?? '',
            moneda: metodo.moneda ?? 'USD',
            es_empresa: Boolean(metodo.es_empresa),
            conductor_id: metodo.conductor_id ?? '',
            referencia_requerida: Boolean(metodo.referencia_requerida),
            banco: metodo.banco ?? '',
            titular: metodo.titular ?? '',
            cedula: metodo.cedula ?? '',
            cuenta: metodo.cuenta ?? '',
            telefono: metodo.telefono ?? '',
            email: metodo.email ?? '',
            id_billetera: metodo.id_billetera ?? '',
            predeterminado: Boolean(metodo.predeterminado),
            activo: Boolean(metodo.activo),
        });
        form.clearErrors();
        setIsModalOpen(true);
    };

    const closeModal = () => {
        setIsModalOpen(false);
        form.reset();
        form.clearErrors();
    };

    const submitSearch = (event) => {
        event.preventDefault();

        router.get(
            route('metodos-pago.index'),
            { search, ambito, activo },
            { preserveState: true, replace: true },
        );
    };

    const submit = (event) => {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            conductor_id: data.es_empresa ? null : data.conductor_id,
            predeterminado: data.es_empresa ? false : data.predeterminado,
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        };

        if (editingMetodo) {
            form.put(route('metodos-pago.update', editingMetodo.id), options);
        } else {
            form.post(route('metodos-pago.store'), options);
        }
    };

    const deleteMetodo = (metodo) => {
        if (
            window.confirm(
                `¿Eliminar el método de pago "${metodo.nombre}"? Esta acción no se puede deshacer.`,
            )
        ) {
            router.delete(route('metodos-pago.destroy', metodo.id), {
                preserveScroll: true,
            });
        }
    };

    const cambiarAmbito = (esEmpresa) => {
        form.setData({
            ...form.data,
            es_empresa: esEmpresa,
            conductor_id: esEmpresa ? '' : form.data.conductor_id,
            predeterminado: esEmpresa ? false : form.data.predeterminado,
        });
    };

    const statCards = [
        {
            label: 'Total',
            value: stats.total,
            icon: 'credit-card-2-front',
            color: 'primary',
        },
        {
            label: 'Empresa',
            value: stats.empresa,
            icon: 'building',
            color: 'success',
        },
        {
            label: 'Conductores',
            value: stats.conductores,
            icon: 'person-badge',
            color: 'info',
        },
        {
            label: 'Activos',
            value: stats.activos,
            icon: 'check2-circle',
            color: 'warning',
        },
    ];

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Métodos de pago</h3>
                        <p className="text-secondary mb-0">
                            Administra las cuentas de cobro de la empresa y de
                            los conductores.
                        </p>
                    </div>
                    <PrimaryButton type="button" onClick={openCreateModal}>
                        <i className="bi bi-plus-lg me-2"></i>
                        Nuevo método
                    </PrimaryButton>
                </div>
            }
        >
            <Head title="Métodos de pago" />

            <div className="row g-3 mb-3">
                {statCards.map((card) => (
                    <div className="col-12 col-sm-6 col-xl-3" key={card.label}>
                        <div className="small-box bg-white border shadow-sm h-100">
                            <div className="inner">
                                <h3>{card.value}</h3>
                                <p className="text-secondary mb-0">
                                    {card.label}
                                </p>
                            </div>
                            <div className={`icon text-${card.color}`}>
                                <i className={`bi bi-${card.icon}`}></i>
                            </div>
                        </div>
                    </div>
                ))}
            </div>

            <div className="card shadow-sm">
                <div className="card-header bg-white border-bottom-0 pb-0">
                    <form
                        onSubmit={submitSearch}
                        className="row g-2 align-items-end mb-3"
                    >
                        <div className="col-12 col-lg-6">
                            <InputLabel
                                htmlFor="search"
                                value="Buscar método de pago"
                            />
                            <TextInput
                                id="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                className="mt-1 w-100"
                                placeholder="Nombre, tipo, banco, titular..."
                            />
                        </div>
                        <div className="col-6 col-lg-2">
                            <InputLabel htmlFor="ambito" value="Ámbito" />
                            <select
                                id="ambito"
                                className="form-select mt-1"
                                value={ambito}
                                onChange={(event) =>
                                    setAmbito(event.target.value)
                                }
                            >
                                <option value="">Todos</option>
                                {Object.entries(AMBITOS).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                        </div>
                        <div className="col-6 col-lg-2">
                            <InputLabel htmlFor="activo" value="Estado" />
                            <select
                                id="activo"
                                className="form-select mt-1"
                                value={activo}
                                onChange={(event) =>
                                    setActivo(event.target.value)
                                }
                            >
                                <option value="">Todos</option>
                                <option value="activo">Activos</option>
                                <option value="inactivo">Inactivos</option>
                            </select>
                        </div>
                        <div className="col-12 col-lg-2 d-grid">
                            <button
                                type="submit"
                                className="btn btn-primary mt-1"
                            >
                                <i className="bi bi-search me-2"></i>
                                Buscar
                            </button>
                        </div>
                    </form>
                </div>

                <div className="card-body p-0">
                    <div className="table-responsive">
                        <table className="table table-hover align-middle mb-0">
                            <thead className="table-light">
                                <tr>
                                    <th className="ps-3">Método</th>
                                    <th>Ámbito</th>
                                    <th>Moneda</th>
                                    <th>Datos de la cuenta</th>
                                    <th>Referencia</th>
                                    <th>Estado</th>
                                    <th className="text-end pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                {metodos.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="text-center text-secondary py-4"
                                        >
                                            No hay métodos de pago registrados.
                                        </td>
                                    </tr>
                                )}

                                {metodos.data.map((metodo) => (
                                    <tr key={metodo.id}>
                                        <td className="ps-3">
                                            <div className="fw-semibold">
                                                {metodo.nombre}
                                            </div>
                                            <div className="small text-secondary font-monospace">
                                                {metodo.tipo}
                                            </div>
                                        </td>
                                        <td>
                                            {metodo.es_empresa ? (
                                                <span className="badge text-bg-primary-subtle text-primary-emphasis">
                                                    <i className="bi bi-building me-1"></i>
                                                    Empresa
                                                </span>
                                            ) : (
                                                <>
                                                    <span className="badge text-bg-info-subtle text-info-emphasis">
                                                        <i className="bi bi-person-badge me-1"></i>
                                                        Conductor
                                                    </span>
                                                    <div className="small text-secondary mt-1">
                                                        {metodo.conductor
                                                            ?.nombre ??
                                                            'Sin conductor'}
                                                        {metodo.conductor
                                                            ?.placa
                                                            ? ` · ${metodo.conductor.placa}`
                                                            : ''}
                                                    </div>
                                                </>
                                            )}
                                        </td>
                                        <td>{metodo.moneda}</td>
                                        <td>
                                            {metodo.datos.length > 0 ? (
                                                <div className="small">
                                                    {metodo.datos
                                                        .slice(0, 2)
                                                        .map((dato) => (
                                                            <div key={dato.label}>
                                                                <span className="fw-semibold">
                                                                    {dato.label}:
                                                                </span>{' '}
                                                                {dato.value}
                                                            </div>
                                                        ))}
                                                    {metodo.datos.length >
                                                        2 && (
                                                        <div className="text-secondary">
                                                            +
                                                            {metodo.datos
                                                                .length - 2}{' '}
                                                            más
                                                        </div>
                                                    )}
                                                </div>
                                            ) : (
                                                <span className="text-secondary">
                                                    —
                                                </span>
                                            )}
                                        </td>
                                        <td>
                                            <span
                                                className={`badge ${
                                                    metodo.referencia_requerida
                                                        ? 'text-bg-warning'
                                                        : 'text-bg-light border'
                                                }`}
                                            >
                                                {metodo.referencia_requerida
                                                    ? 'Requerida'
                                                    : 'No requerida'}
                                            </span>
                                        </td>
                                        <td>
                                            <span
                                                className={`badge ${
                                                    metodo.activo
                                                        ? 'text-bg-success'
                                                        : 'text-bg-secondary'
                                                }`}
                                            >
                                                {metodo.activo
                                                    ? 'Activo'
                                                    : 'Inactivo'}
                                            </span>
                                        </td>
                                        <td>
                                            <div className="d-flex justify-content-end gap-2 table-actions">
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-outline-primary"
                                                    onClick={() =>
                                                        openEditModal(metodo)
                                                    }
                                                    title="Editar"
                                                >
                                                    <i className="bi bi-pencil-square"></i>
                                                </button>
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-outline-danger"
                                                    onClick={() =>
                                                        deleteMetodo(metodo)
                                                    }
                                                    title="Eliminar"
                                                >
                                                    <i className="bi bi-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span className="text-secondary small">
                        Mostrando {metodos.from ?? 0} a {metodos.to ?? 0} de{' '}
                        {metodos.total} métodos
                    </span>
                    <Pagination links={metodos.links} />
                </div>
            </div>

            <Modal show={isModalOpen} onClose={closeModal} maxWidth="lg">
                <form onSubmit={submit}>
                    <div className="modal-header">
                        <h5 className="modal-title">
                            {editingMetodo
                                ? 'Editar método de pago'
                                : 'Nuevo método de pago'}
                        </h5>
                        <button
                            type="button"
                            className="btn-close"
                            onClick={closeModal}
                            aria-label="Cerrar"
                        ></button>
                    </div>

                    <div className="modal-body">
                        <div className="p-3 mb-4 rounded border bg-light">
                            <div className="form-check form-switch">
                                <input
                                    id="es_empresa"
                                    type="checkbox"
                                    className="form-check-input"
                                    checked={form.data.es_empresa}
                                    onChange={(event) =>
                                        cambiarAmbito(event.target.checked)
                                    }
                                />
                                <InputLabel
                                    htmlFor="es_empresa"
                                    value="Método de la empresa"
                                    className="form-check-label fw-semibold"
                                />
                            </div>
                            <div className="small text-secondary mt-1">
                                Si está desmarcado, el método pertenece a un
                                conductor.
                            </div>
                            <InputError message={form.errors.es_empresa} />
                        </div>

                        <div className="row g-3">
                            {!form.data.es_empresa && (
                                <div className="col-12 col-md-6">
                                    <InputLabel
                                        htmlFor="conductor_id"
                                        value="Conductor"
                                    />
                                    <select
                                        id="conductor_id"
                                        className="form-select mt-1"
                                        value={form.data.conductor_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'conductor_id',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        <option value="">
                                            Selecciona un conductor
                                        </option>
                                        {conductores.map((conductor) => (
                                            <option
                                                key={conductor.id}
                                                value={conductor.id}
                                            >
                                                {conductor.nombre} ·{' '}
                                                {conductor.placa}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={form.errors.conductor_id}
                                    />
                                </div>
                            )}

                            <div className="col-12 col-md-6">
                                <InputLabel htmlFor="nombre" value="Nombre" />
                                <TextInput
                                    id="nombre"
                                    value={form.data.nombre}
                                    onChange={(event) =>
                                        form.setData(
                                            'nombre',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                    placeholder="Ej. Transferencia Bs"
                                />
                                <InputError message={form.errors.nombre} />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="tipo"
                                    value="Código del tipo"
                                />
                                <TextInput
                                    id="tipo"
                                    list="tipos-pago"
                                    value={form.data.tipo}
                                    onChange={(event) =>
                                        form.setData(
                                            'tipo',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                    placeholder="transferencia_ves"
                                />
                                <datalist id="tipos-pago">
                                    {tipos.map((tipo) => (
                                        <option
                                            key={tipo.value}
                                            value={tipo.value}
                                        >
                                            {tipo.label}
                                        </option>
                                    ))}
                                </datalist>
                                <div className="small text-secondary mt-1">
                                    Código interno del método. Puedes elegir uno
                                    existente o escribir uno nuevo.
                                </div>
                                <InputError message={form.errors.tipo} />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="moneda"
                                    value="Moneda"
                                />
                                <select
                                    id="moneda"
                                    className="form-select mt-1"
                                    value={form.data.moneda}
                                    onChange={(event) =>
                                        form.setData(
                                            'moneda',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="USD">USD</option>
                                    <option value="VES">VES</option>
                                </select>
                                <InputError message={form.errors.moneda} />
                            </div>

                            <div className="col-12">
                                <div className="form-check">
                                    <input
                                        id="referencia_requerida"
                                        type="checkbox"
                                        className="form-check-input"
                                        checked={
                                            form.data.referencia_requerida
                                        }
                                        onChange={(event) =>
                                            form.setData(
                                                'referencia_requerida',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    <InputLabel
                                        htmlFor="referencia_requerida"
                                        value="Exige referencia de la transacción"
                                        className="form-check-label"
                                    />
                                </div>
                                <InputError
                                    message={form.errors.referencia_requerida}
                                />
                            </div>
                        </div>

                        <h6 className="text-uppercase text-secondary small fw-bold mt-4">
                            Datos de la cuenta
                        </h6>
                        <div className="row g-3">
                            <div className="col-12 col-md-6">
                                <InputLabel htmlFor="banco" value="Banco" />
                                <TextInput
                                    id="banco"
                                    value={form.data.banco}
                                    onChange={(event) =>
                                        form.setData(
                                            'banco',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError message={form.errors.banco} />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="titular"
                                    value="Titular"
                                />
                                <TextInput
                                    id="titular"
                                    value={form.data.titular}
                                    onChange={(event) =>
                                        form.setData(
                                            'titular',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError message={form.errors.titular} />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="cedula"
                                    value="Cédula / RIF"
                                />
                                <TextInput
                                    id="cedula"
                                    value={form.data.cedula}
                                    onChange={(event) =>
                                        form.setData(
                                            'cedula',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError message={form.errors.cedula} />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="cuenta"
                                    value="Cuenta"
                                />
                                <TextInput
                                    id="cuenta"
                                    value={form.data.cuenta}
                                    onChange={(event) =>
                                        form.setData(
                                            'cuenta',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError message={form.errors.cuenta} />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="telefono"
                                    value="Teléfono"
                                />
                                <TextInput
                                    id="telefono"
                                    value={form.data.telefono}
                                    onChange={(event) =>
                                        form.setData(
                                            'telefono',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError message={form.errors.telefono} />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel htmlFor="email" value="Correo" />
                                <TextInput
                                    id="email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(event) =>
                                        form.setData(
                                            'email',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError message={form.errors.email} />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="id_billetera"
                                    value="ID de billetera / usuario"
                                />
                                <TextInput
                                    id="id_billetera"
                                    value={form.data.id_billetera}
                                    onChange={(event) =>
                                        form.setData(
                                            'id_billetera',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError
                                    message={form.errors.id_billetera}
                                />
                            </div>
                        </div>

                        <div className="row g-3 mt-4">
                            {!form.data.es_empresa && (
                                <div className="col-12 col-md-6">
                                    <div className="form-check">
                                        <input
                                            id="predeterminado"
                                            type="checkbox"
                                            className="form-check-input"
                                            checked={form.data.predeterminado}
                                            onChange={(event) =>
                                                form.setData(
                                                    'predeterminado',
                                                    event.target.checked,
                                                )
                                            }
                                        />
                                        <InputLabel
                                            htmlFor="predeterminado"
                                            value="Método predeterminado del conductor"
                                            className="form-check-label"
                                        />
                                    </div>
                                    <InputError
                                        message={form.errors.predeterminado}
                                    />
                                </div>
                            )}

                            <div className="col-12 col-md-6">
                                <div className="form-check">
                                    <input
                                        id="activo"
                                        type="checkbox"
                                        className="form-check-input"
                                        checked={form.data.activo}
                                        onChange={(event) =>
                                            form.setData(
                                                'activo',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    <InputLabel
                                        htmlFor="activo"
                                        value="Método activo"
                                        className="form-check-label"
                                    />
                                </div>
                                <InputError message={form.errors.activo} />
                            </div>
                        </div>
                    </div>

                    <div className="modal-footer">
                        <SecondaryButton
                            onClick={closeModal}
                            disabled={form.processing}
                        >
                            Cancelar
                        </SecondaryButton>
                        <PrimaryButton disabled={form.processing}>
                            {editingMetodo
                                ? 'Guardar cambios'
                                : 'Crear método'}
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
