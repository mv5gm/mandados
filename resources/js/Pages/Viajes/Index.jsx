import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import UserAvatar from '@/Components/UserAvatar';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

const SERVICE_TYPES = {
    estándar: 'Estándar',
    express: 'Express',
};

const VIAJE_STATUSES = {
    abierto: 'Abierto',
    asignado: 'Asignado',
    en_progreso: 'En progreso',
    completado: 'Completado',
    cancelado: 'Cancelado',
};

const VIAJE_BADGES = {
    abierto: 'text-bg-secondary',
    asignado: 'text-bg-primary',
    en_progreso: 'text-bg-warning',
    completado: 'text-bg-success',
    cancelado: 'text-bg-danger',
};

const ORDER_STATUSES = {
    recibido: 'Recibido',
    validando: 'Validando',
    aprobado: 'Aprobado',
    asignado: 'Asignado',
    recogida_en_progreso: 'Recogida en progreso',
    recogido: 'Recogido',
    en_trayecto: 'En tránsito',
    entregado: 'Entregado',
    cancelado: 'Cancelado',
};

const WEIGHT_LABELS = {
    menos_2: 'Menos de 2 kg',
    '2_5': '2 a 5 kg',
    '5_10': '5 a 10 kg',
};

const emptyForm = {
    code: '',
    conductor_id: '',
    tipo_servicio: 'estándar',
    estado: 'abierto',
    fecha_agendada: new Date().toISOString().slice(0, 10),
    hora_corte: '',
    pedidos: [],
};

const thumbStyle = { width: 50, height: 50, objectFit: 'cover' };

function PedidoThumb({ url, code }) {
    if (url) {
        return (
            <img
                src={url}
                alt={`Imagen del pedido ${code}`}
                className="rounded border flex-shrink-0"
                style={thumbStyle}
            />
        );
    }

    return (
        <span
            className="rounded border bg-light text-secondary d-inline-flex align-items-center justify-content-center flex-shrink-0"
            style={thumbStyle}
            aria-hidden="true"
        >
            <i className="bi bi-box-seam"></i>
        </span>
    );
}

export default function Index({
    viajes,
    stats,
    conductores,
    pedidosDisponibles,
    filters,
}) {
    const { auth } = usePage().props;
    const can = (permission) => auth.permissions.includes(permission);

    const [search, setSearch] = useState(filters.search ?? '');
    const [estado, setEstado] = useState(filters.estado ?? '');
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingViaje, setEditingViaje] = useState(null);
    const [detailViaje, setDetailViaje] = useState(null);

    const form = useForm({ ...emptyForm });

    const conductorSeleccionado = conductores.find(
        (conductor) => String(conductor.id) === String(form.data.conductor_id),
    );
    const capacidadKg = Number(conductorSeleccionado?.peso_maximo_kg ?? 0);
    const pedidosSeleccionados = pedidosDisponibles.filter((pedido) =>
        form.data.pedidos.map(String).includes(String(pedido.id)),
    );
    const pesoSeleccionadoKg = pedidosSeleccionados.reduce(
        (total, pedido) => total + Number(pedido.peso_kg ?? 0),
        0,
    );

    const openCreateModal = () => {
        setEditingViaje(null);
        form.setData({ ...emptyForm });
        form.clearErrors();
        setIsModalOpen(true);
    };

    const openEditModal = (viaje) => {
        setEditingViaje(viaje);
        form.setData({
            code: viaje.code ?? '',
            conductor_id: viaje.conductor_id ?? '',
            tipo_servicio: viaje.tipo_servicio ?? 'estándar',
            estado: viaje.estado ?? 'abierto',
            fecha_agendada: viaje.fecha_agendada ?? '',
            hora_corte: viaje.hora_corte ?? '',
            pedidos: (viaje.pedidos ?? []).map((pedido) => pedido.id),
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
            route('viajes.index'),
            { search, estado },
            { preserveState: true, replace: true },
        );
    };

    const submit = (event) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        };

        if (editingViaje) {
            form.put(route('viajes.update', editingViaje.id), options);
        } else {
            form.post(route('viajes.store'), options);
        }
    };

    const deleteViaje = (viaje) => {
        if (
            window.confirm(
                `¿Eliminar el viaje "${viaje.code}"? Los pedidos asignados quedarán sin viaje.`,
            )
        ) {
            router.delete(route('viajes.destroy', viaje.id), {
                preserveScroll: true,
            });
        }
    };

    const desvincularPedido = (viaje, pedido) => {
        if (
            window.confirm(
                `¿Desvincular el pedido "${pedido.code}" del viaje "${viaje.code}"? El pedido quedará sin viaje.`,
            )
        ) {
            router.post(
                route('viajes.desvincular-pedido', [viaje.id, pedido.id]),
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => setDetailViaje(null),
                },
            );
        }
    };

    const pedidosDisponiblesParaViaje = pedidosDisponibles.filter(
        (pedido) =>
            !pedido.viaje_id || pedido.viaje_id === editingViaje?.id,
    );

    const togglePedido = (pedidoId) => {
        const seleccionados = form.data.pedidos.map(String);
        const yaSeleccionado = seleccionados.includes(String(pedidoId));

        form.setData(
            'pedidos',
            yaSeleccionado
                ? form.data.pedidos.filter(
                      (id) => String(id) !== String(pedidoId),
                  )
                : [...form.data.pedidos, pedidoId],
        );
    };

    const formatDate = (value) =>
        value ? new Date(`${value}T00:00:00`).toLocaleDateString('es-ES') : '—';

    const formatMoney = (value) => {
        if (value === null || value === undefined || value === '') {
            return '—';
        }

        return `${Number(value).toLocaleString('es-VE', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })} USD`;
    };

    const statCards = [
        {
            label: 'Viajes',
            value: stats.total,
            icon: 'bi-signpost-split',
            color: 'primary',
        },
        {
            label: 'Abiertos',
            value: stats.abiertos,
            icon: 'bi-unlock',
            color: 'secondary',
        },
        {
            label: 'En curso',
            value: stats.en_curso,
            icon: 'bi-truck',
            color: 'warning',
        },
        {
            label: 'Completados',
            value: stats.completados,
            icon: 'bi-check2-circle',
            color: 'success',
        },
    ];

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Viajes</h3>
                        <p className="text-secondary mb-0">
                            Agrupa varios pedidos en un viaje con un solo
                            conductor.
                        </p>
                    </div>

                    <div className="d-flex gap-2">
                        <Link
                            href={route('viajes.trash')}
                            className="btn btn-outline-secondary"
                        >
                            <i className="bi bi-trash3 me-2"></i>
                            Papelera
                        </Link>
                        {can('viajes.crear') && (
                            <PrimaryButton onClick={openCreateModal}>
                                <i className="bi bi-plus-lg me-2"></i>
                                Nuevo viaje
                            </PrimaryButton>
                        )}
                    </div>
                </div>
            }
        >
            <Head title="Viajes" />

            <div className="row g-3 mb-3">
                {statCards.map((stat) => (
                    <div className="col-6 col-lg-3" key={stat.label}>
                        <div className="card h-100">
                            <div className="card-body d-flex align-items-center gap-3">
                                <span
                                    className={`avatar-circle avatar-circle-lg bg-${stat.color}-subtle text-${stat.color}-emphasis`}
                                >
                                    <i className={`bi ${stat.icon}`}></i>
                                </span>
                                <div>
                                    <div className="fs-4 fw-bold lh-1">
                                        {stat.value}
                                    </div>
                                    <div className="small text-secondary">
                                        {stat.label}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                ))}
            </div>

            <div className="card">
                <div className="card-header">
                    <form
                        onSubmit={submitSearch}
                        className="row g-2 align-items-center"
                    >
                        <div className="col-12 col-md-5">
                            <div className="input-group">
                                <span className="input-group-text">
                                    <i className="bi bi-search"></i>
                                </span>
                                <TextInput
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Código, conductor o placa..."
                                    aria-label="Buscar viajes"
                                />
                            </div>
                        </div>

                        <div className="col-12 col-md-3">
                            <select
                                className="form-select"
                                value={estado}
                                onChange={(event) =>
                                    setEstado(event.target.value)
                                }
                                aria-label="Filtrar por estado"
                            >
                                <option value="">Todos los estados</option>
                                {Object.entries(VIAJE_STATUSES).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                        </div>

                        <div className="col-12 col-md-auto d-flex gap-2">
                            <button type="submit" className="btn btn-primary">
                                Buscar
                            </button>
                            <SecondaryButton
                                onClick={() => {
                                    setSearch('');
                                    setEstado('');
                                    router.get(route('viajes.index'));
                                }}
                            >
                                <i className="bi bi-x-lg me-1"></i>
                                Limpiar
                            </SecondaryButton>
                        </div>
                    </form>
                </div>

                <div className="card-body p-0">
                    <div className="table-responsive">
                        <table className="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th className="ps-3">Viaje</th>
                                    <th>Conductor</th>
                                    <th>Pedidos</th>
                                    <th>Servicio</th>
                                    <th>Estado</th>
                                    <th>Fecha</th>
                                    <th className="text-end">Total</th>
                                    <th className="text-end pe-3">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {viajes.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan="8"
                                            className="text-center text-secondary py-5"
                                        >
                                            <i className="bi bi-signpost-split fs-3 d-block mb-2"></i>
                                            No se encontraron viajes.
                                        </td>
                                    </tr>
                                )}

                                {viajes.data.map((viaje) => (
                                    <tr key={viaje.id}>
                                        <td className="ps-3">
                                            <div className="fw-semibold">
                                                {viaje.code}
                                            </div>
                                            {viaje.hora_corte && (
                                                <div className="small text-secondary">
                                                    <i className="bi bi-clock me-1"></i>
                                                    Corte:{' '}
                                                    {viaje.hora_corte
                                                        .split('T')[1]
                                                        ?.slice(0, 5)}
                                                </div>
                                            )}
                                        </td>
                                        <td>
                                            {viaje.conductor ? (
                                                <div className="d-flex flex-column align-items-start gap-1">
                                                    <UserAvatar
                                                        user={{
                                                            name: viaje.conductor
                                                                .name,
                                                            foto_perfil_url:
                                                                viaje.conductor
                                                                    .foto_perfil_url,
                                                        }}
                                                        style={thumbStyle}
                                                    />
                                                    <div className="fw-semibold">
                                                        {viaje.conductor.name ??
                                                            'Conductor'}
                                                    </div>
                                                    <div className="small text-secondary">
                                                        {viaje.conductor.placa}
                                                    </div>
                                                </div>
                                            ) : (
                                                <span className="badge text-bg-light border">
                                                    Sin conductor
                                                </span>
                                            )}
                                        </td>
                                        <td>
                                            <button
                                                type="button"
                                                className="btn btn-sm btn-outline-secondary"
                                                onClick={() =>
                                                    setDetailViaje(viaje)
                                                }
                                            >
                                                <i className="bi bi-box-seam me-1"></i>
                                                {viaje.pedidos_count}
                                            </button>
                                        </td>
                                        <td>
                                            <span className="badge text-bg-primary-subtle text-primary-emphasis">
                                                {SERVICE_TYPES[
                                                    viaje.tipo_servicio
                                                ] ?? viaje.tipo_servicio}
                                            </span>
                                        </td>
                                        <td>
                                            <span
                                                className={`badge ${
                                                    VIAJE_BADGES[
                                                        viaje.estado
                                                    ] ?? 'text-bg-secondary'
                                                }`}
                                            >
                                                {VIAJE_STATUSES[viaje.estado] ??
                                                    viaje.estado}
                                            </span>
                                        </td>
                                        <td className="text-secondary">
                                            {formatDate(viaje.fecha_agendada)}
                                        </td>
                                        <td className="text-end fw-semibold">
                                            {formatMoney(viaje.total_usd)}
                                        </td>
                                        <td className="text-end pe-3 table-actions">
                                            <div className="d-inline-flex gap-1">
                                                {viaje.pedidos_count > 0 ? (
                                                    <a
                                                        href={route(
                                                            'viajes.carta-autorizacion',
                                                            viaje.id,
                                                        )}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="btn btn-sm btn-outline-secondary"
                                                        title="Imprimir las cartas de autorización de los pedidos del viaje"
                                                    >
                                                        <i className="bi bi-file-earmark-pdf me-1"></i>
                                                        Carta
                                                    </a>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-secondary"
                                                        disabled
                                                        title="El viaje no tiene pedidos para generar cartas."
                                                    >
                                                        <i className="bi bi-file-earmark-pdf me-1"></i>
                                                        Carta
                                                    </button>
                                                )}

                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-outline-secondary"
                                                    onClick={() =>
                                                        setDetailViaje(viaje)
                                                    }
                                                >
                                                    <i className="bi bi-list-ul"></i>
                                                </button>

                                                {can('viajes.editar') && (
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-primary"
                                                        onClick={() =>
                                                            openEditModal(viaje)
                                                        }
                                                    >
                                                        <i className="bi bi-pencil me-1"></i>
                                                        Editar
                                                    </button>
                                                )}

                                                {can('viajes.eliminar') && (
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-danger"
                                                        onClick={() =>
                                                            deleteViaje(viaje)
                                                        }
                                                    >
                                                        <i className="bi bi-trash me-1"></i>
                                                        Eliminar
                                                    </button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span className="text-secondary small">
                        Mostrando {viajes.from ?? 0} a {viajes.to ?? 0} de{' '}
                        {viajes.total} viajes
                    </span>
                    <Pagination links={viajes.links} />
                </div>
            </div>

            <Modal show={isModalOpen} onClose={closeModal} maxWidth="lg">
                <form onSubmit={submit}>
                    <div className="modal-header">
                        <h5 className="modal-title">
                            {editingViaje ? 'Editar viaje' : 'Nuevo viaje'}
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
                            Un viaje agrupa varios pedidos y se asigna a un solo
                            conductor.
                        </p>

                        <div className="row g-3">
                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="code"
                                    value="Código (opcional)"
                                />
                                <TextInput
                                    id="code"
                                    value={form.data.code}
                                    onChange={(event) =>
                                        form.setData('code', event.target.value)
                                    }
                                    className="mt-1"
                                    placeholder="Automático"
                                />
                                <InputError message={form.errors.code} />
                            </div>

                            <div className="col-12 col-md-4">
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
                                    <option value="">Selecciona un conductor</option>
                                    {conductores.map((conductor) => (
                                        <option
                                            key={conductor.id}
                                            value={conductor.id}
                                        >
                                            {conductor.placa}
                                            {conductor.user
                                                ? ` — ${conductor.user.name}`
                                                : ''}
                                            {` · ${conductor.peso_maximo_kg ?? 0} kg máx.`}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    message={form.errors.conductor_id}
                                />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="tipo_servicio"
                                    value="Tipo de servicio"
                                />
                                <select
                                    id="tipo_servicio"
                                    className="form-select mt-1"
                                    value={form.data.tipo_servicio}
                                    onChange={(event) =>
                                        form.setData(
                                            'tipo_servicio',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {Object.entries(SERVICE_TYPES).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <InputError
                                    message={form.errors.tipo_servicio}
                                />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="estado"
                                    value="Estado del viaje"
                                />
                                <select
                                    id="estado"
                                    className="form-select mt-1"
                                    value={form.data.estado}
                                    onChange={(event) =>
                                        form.setData(
                                            'estado',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {Object.entries(VIAJE_STATUSES).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <InputError message={form.errors.estado} />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="fecha_agendada"
                                    value="Fecha agendada"
                                />
                                <TextInput
                                    id="fecha_agendada"
                                    type="date"
                                    value={form.data.fecha_agendada}
                                    onChange={(event) =>
                                        form.setData(
                                            'fecha_agendada',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError
                                    message={form.errors.fecha_agendada}
                                />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="hora_corte"
                                    value="Hora de corte"
                                />
                                <TextInput
                                    id="hora_corte"
                                    type="datetime-local"
                                    value={form.data.hora_corte}
                                    onChange={(event) =>
                                        form.setData(
                                            'hora_corte',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError
                                    message={form.errors.hora_corte}
                                />
                            </div>

                            <div className="col-12">
                                <InputLabel
                                    htmlFor="pedidos"
                                    value="Pedidos del viaje"
                                />
                                <div
                                    className="border rounded mt-1 overflow-auto"
                                    style={{ maxHeight: '320px' }}
                                >
                                    {pedidosDisponiblesParaViaje.length ===
                                        0 && (
                                        <p className="text-secondary small text-center mb-0 py-3">
                                            No hay pedidos disponibles para este
                                            viaje.
                                        </p>
                                    )}

                                    {pedidosDisponiblesParaViaje.map(
                                        (pedido) => {
                                            const seleccionado = form.data.pedidos
                                                .map(String)
                                                .includes(String(pedido.id));

                                            return (
                                                <label
                                                    key={pedido.id}
                                                    className={`d-flex align-items-center gap-2 px-2 py-2 border-bottom mb-0 ${
                                                        seleccionado
                                                            ? 'bg-primary-subtle'
                                                            : ''
                                                    }`}
                                                    style={{ cursor: 'pointer' }}
                                                >
                                                    <input
                                                        type="checkbox"
                                                        className="form-check-input mt-0 flex-shrink-0"
                                                        checked={seleccionado}
                                                        onChange={() =>
                                                            togglePedido(
                                                                pedido.id,
                                                            )
                                                        }
                                                    />

                                                    <PedidoThumb
                                                        url={
                                                            pedido.foto_recogida_url
                                                        }
                                                        code={pedido.code}
                                                    />

                                                    <div className="flex-grow-1 min-w-0">
                                                        <div className="fw-semibold text-truncate">
                                                            {pedido.code}
                                                        </div>
                                                        <div className="small text-secondary">
                                                            {WEIGHT_LABELS[
                                                                pedido.rango_peso
                                                            ] ??
                                                                pedido.rango_peso}{' '}
                                                            · {pedido.peso_kg} kg
                                                        </div>
                                                    </div>

                                                    <div className="d-flex align-items-center gap-2">
                                                        <UserAvatar
                                                            user={{
                                                                name: pedido.cliente,
                                                                foto_perfil_url:
                                                                    pedido.cliente_foto_perfil_url,
                                                            }}
                                                            style={thumbStyle}
                                                        />
                                                        <span
                                                            className="small fw-medium text-truncate"
                                                            style={{
                                                                maxWidth:
                                                                    '160px',
                                                            }}
                                                        >
                                                            {pedido.cliente ??
                                                                'Sin cliente'}
                                                        </span>
                                                    </div>
                                                </label>
                                            );
                                        },
                                    )}
                                </div>
                                <div className="d-flex flex-wrap justify-content-between gap-2 mt-1">
                                    <small className="text-secondary">
                                        Marca los pedidos que formarán parte de
                                        este viaje.
                                    </small>
                                    <small
                                        className={
                                            pesoSeleccionadoKg > capacidadKg
                                                ? 'text-danger fw-semibold'
                                                : 'text-secondary'
                                        }
                                    >
                                        Peso seleccionado: {pesoSeleccionadoKg}{' '}
                                        kg / Capacidad: {capacidadKg} kg
                                    </small>
                                </div>
                                <InputError message={form.errors.pedidos} />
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
                            {editingViaje ? 'Guardar cambios' : 'Crear viaje'}
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>

            <Modal
                show={detailViaje !== null}
                onClose={() => setDetailViaje(null)}
                maxWidth="lg"
            >
                <div className="modal-header">
                    <div>
                        <h5 className="modal-title mb-0">
                            Pedidos del viaje {detailViaje?.code}
                        </h5>
                        <small className="text-secondary">
                            {detailViaje?.conductor
                                ? `${detailViaje.conductor.name ?? 'Conductor'} · ${detailViaje.conductor.placa}`
                                : 'Sin conductor'}
                        </small>
                    </div>
                    <button
                        type="button"
                        className="btn-close"
                        onClick={() => setDetailViaje(null)}
                        aria-label="Cerrar"
                    ></button>
                </div>

                <div className="modal-body p-0">
                    <table className="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th className="ps-3">Pedido</th>
                                <th>Cliente</th>
                                <th>Peso</th>
                                <th>Estado</th>
                                <th className="text-end">Total</th>
                                <th className="text-end pe-3">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            {detailViaje?.pedidos.length === 0 && (
                                <tr>
                                    <td
                                        colSpan="6"
                                        className="text-center text-secondary py-4"
                                    >
                                        Este viaje todavía no tiene pedidos.
                                    </td>
                                </tr>
                            )}

                            {detailViaje?.pedidos.map((pedido) => (
                                <tr key={pedido.id}>
                                    <td className="ps-3 fw-semibold">
                                        {pedido.code}
                                    </td>
                                    <td>{pedido.cliente ?? '—'}</td>
                                    <td>{pedido.peso_kg ?? '—'} kg</td>
                                    <td>
                                        <span className="badge text-bg-light border">
                                            {ORDER_STATUSES[pedido.estado] ??
                                                pedido.estado}
                                        </span>
                                    </td>
                                    <td className="text-end">
                                        {formatMoney(pedido.total_usd)}
                                    </td>
                                    <td className="text-end pe-3">
                                        {can('viajes.editar') && (
                                            <button
                                                type="button"
                                                className="btn btn-sm btn-outline-warning"
                                                onClick={() =>
                                                    desvincularPedido(
                                                        detailViaje,
                                                        pedido,
                                                    )
                                                }
                                                title="Desvincular este pedido del viaje"
                                            >
                                                <i className="bi bi-link-45deg me-1"></i>
                                                Desvincular
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <div className="modal-footer">
                    <SecondaryButton onClick={() => setDetailViaje(null)}>
                        Cerrar
                    </SecondaryButton>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
