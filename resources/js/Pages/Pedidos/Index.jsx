import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import Modal from '@/Components/Modal';
import NumericInput, {
    formatDecimal,
    normalizeDecimal,
} from '@/Components/NumericInput';
import Pagination from '@/Components/Pagination';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

const SERVICE_TYPES = {
    estándar: 'Estándar',
    express: 'Express',
};

const STATUSES = {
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

const STATUS_BADGES = {
    recibido: 'text-bg-secondary',
    validando: 'text-bg-info',
    aprobado: 'text-bg-primary',
    asignado: 'text-bg-primary',
    recogida_en_progreso: 'text-bg-warning',
    recogido: 'text-bg-warning',
    en_trayecto: 'text-bg-warning',
    entregado: 'text-bg-success',
    cancelado: 'text-bg-danger',
};

const WEIGHTS = {
    menos_2: 'Menos de 2 kg',
    '2_5': '2 a 5 kg',
    '5_10': '5 a 10 kg',
};

const PACKAGES = {
    sobre: 'Sobre',
    caja_mediana: 'Caja mediana',
    caja_grande: 'Caja grande',
};

const INSURANCES = {
    básico: 'Básico',
    ampliado: 'Ampliado',
};

const PAYMENT_STATUSES = {
    pendiente: 'Pendiente',
    enviado: 'Enviado',
    verificado: 'Verificado',
    rechazado: 'Rechazado',
    reembolsado: 'Reembolsado',
};

const PAYMENT_BADGES = {
    pendiente: 'text-bg-secondary',
    enviado: 'text-bg-info',
    verificado: 'text-bg-success',
    rechazado: 'text-bg-danger',
    reembolsado: 'text-bg-warning',
};

const emptyForm = {
    code: '',
    cliente_id: '',
    viaje_id: '',
    tipo_servicio: 'estándar',
    estado: 'recibido',
    tracking_mrw: '',
    remitente: '',
    rango_peso: 'menos_2',
    tipo_paquete: 'sobre',
    tipo_seguro: 'básico',
    valor_declarado_usd: '',
    tarifa_seguro_usd: '',
    sector_entrega: '',
    calle_entrega: '',
    referencia_entrega: '',
    fecha_recogida_agendada: '',
    pin_entrega: '',
    tarifa_base_usd: '3,50',
    total_usd: '3,50',
    tasa_cambio: '',
    metodo_pago: '',
    estado_pago: 'pendiente',
    notas: '',
};

export default function Index({
    orders,
    stats,
    clients,
    viajes,
    filters,
    metodosPago = [],
}) {
    const { auth } = usePage().props;
    const can = (permission) => auth.permissions.includes(permission);

    const [search, setSearch] = useState(filters.search ?? '');
    const [estado, setEstado] = useState(filters.estado ?? '');
    const [tipoServicio, setTipoServicio] = useState(
        filters.tipo_servicio ?? '',
    );
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingOrder, setEditingOrder] = useState(null);

    const defaultMetodoPago = metodosPago[0]?.value ?? '';

    const opcionesMetodoPago = [...metodosPago];

    if (
        editingOrder?.metodo_pago &&
        !opcionesMetodoPago.some(
            (metodo) => metodo.value === editingOrder.metodo_pago,
        )
    ) {
        opcionesMetodoPago.push({
            value: editingOrder.metodo_pago,
            label: `${editingOrder.metodo_pago} (inactivo)`,
        });
    }

    const opcionesCliente = [...clients];

    if (
        editingOrder?.cliente_id &&
        !opcionesCliente.some(
            (client) => String(client.id) === String(editingOrder.cliente_id),
        )
    ) {
        opcionesCliente.push({
            id: editingOrder.cliente_id,
            name: editingOrder.cliente?.name ?? 'Cliente actual',
            email: editingOrder.cliente?.email ?? '',
        });
    }

    const form = useForm({
        ...emptyForm,
        metodo_pago: defaultMetodoPago,
    });

    const openCreateModal = () => {
        setEditingOrder(null);
        form.setData({
            ...emptyForm,
            metodo_pago: defaultMetodoPago,
        });
        form.clearErrors();
        setIsModalOpen(true);
    };

    const openEditModal = (order) => {
        setEditingOrder(order);
        form.setData({
            code: order.code ?? '',
            cliente_id: order.cliente_id ?? '',
            viaje_id: order.viaje_id ?? '',
            tipo_servicio: order.tipo_servicio ?? 'estándar',
            estado: order.estado ?? 'recibido',
            tracking_mrw: order.tracking_mrw ?? '',
            remitente: order.remitente ?? '',
            rango_peso: order.rango_peso ?? 'menos_2',
            tipo_paquete: order.tipo_paquete ?? 'sobre',
            tipo_seguro: order.tipo_seguro ?? 'básico',
            valor_declarado_usd: formatDecimal(order.valor_declarado_usd),
            tarifa_seguro_usd: formatDecimal(order.tarifa_seguro_usd),
            sector_entrega: order.sector_entrega ?? '',
            calle_entrega: order.calle_entrega ?? '',
            referencia_entrega: order.referencia_entrega ?? '',
            fecha_recogida_agendada: order.fecha_recogida_agendada ?? '',
            pin_entrega: order.pin_entrega ?? '',
            tarifa_base_usd: formatDecimal(order.tarifa_base_usd),
            total_usd: formatDecimal(order.total_usd),
            tasa_cambio: formatDecimal(order.tasa_cambio),
            metodo_pago: order.metodo_pago ?? '',
            estado_pago: order.estado_pago ?? 'pendiente',
            notas: order.notas ?? '',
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
            route('orders.index'),
            {
                search,
                estado,
                tipo_servicio: tipoServicio,
            },
            { preserveState: true, replace: true },
        );
    };

    const clearFilters = () => {
        setSearch('');
        setEstado('');
        setTipoServicio('');
        router.get(route('orders.index'));
    };

    const submit = (event) => {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            valor_declarado_usd: normalizeDecimal(data.valor_declarado_usd),
            tarifa_seguro_usd: normalizeDecimal(data.tarifa_seguro_usd),
            tarifa_base_usd: normalizeDecimal(data.tarifa_base_usd),
            total_usd: normalizeDecimal(data.total_usd),
            tasa_cambio: normalizeDecimal(data.tasa_cambio),
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        };

        if (editingOrder) {
            form.put(route('orders.update', editingOrder.id), options);
        } else {
            form.post(route('orders.store'), options);
        }
    };

    const deleteOrder = (order) => {
        if (
            window.confirm(
                `¿Eliminar el pedido "${order.code}"? Esta acción no se puede deshacer.`,
            )
        ) {
            router.delete(route('orders.destroy', order.id), {
                preserveScroll: true,
            });
        }
    };

    const formatDate = (value) =>
        value ? new Date(value).toLocaleDateString('es-ES') : '—';

    const formatMoney = (value, currency = 'USD') => {
        if (value === null || value === undefined || value === '') {
            return '—';
        }

        return `${Number(value).toLocaleString('es-VE', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })} ${currency}`;
    };

    const statCards = [
        {
            label: 'Pedidos',
            value: stats.total,
            icon: 'bi-box-seam',
            color: 'primary',
        },
        {
            label: 'Recibidos',
            value: stats.recibidos,
            icon: 'bi-inbox',
            color: 'secondary',
        },
        {
            label: 'En tránsito',
            value: stats.en_trayecto,
            icon: 'bi-truck',
            color: 'warning',
        },
        {
            label: 'Entregados',
            value: stats.entregados,
            icon: 'bi-check2-circle',
            color: 'success',
        },
    ];

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Pedidos</h3>
                        <p className="text-secondary mb-0">
                            Administra los pedidos y su estado de entrega.
                        </p>
                    </div>

                    <div className="d-flex gap-2">
                        <Link
                            href={route('orders.trash')}
                            className="btn btn-outline-secondary"
                        >
                            <i className="bi bi-trash3 me-2"></i>
                            Papelera
                        </Link>
                        {can('pedidos.crear') && (
                            <PrimaryButton onClick={openCreateModal}>
                                <i className="bi bi-plus-lg me-2"></i>
                                Nuevo pedido
                            </PrimaryButton>
                        )}
                    </div>
                </div>
            }
        >
            <Head title="Pedidos" />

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
                        <div className="col-12 col-md-4">
                            <div className="input-group">
                                <span className="input-group-text">
                                    <i className="bi bi-search"></i>
                                </span>
                                <TextInput
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Código, guía, remitente..."
                                    aria-label="Buscar pedidos"
                                />
                            </div>
                        </div>

                        <div className="col-6 col-md-3">
                            <select
                                className="form-select"
                                value={estado}
                                onChange={(event) =>
                                    setEstado(event.target.value)
                                }
                                aria-label="Filtrar por estado"
                            >
                                <option value="">Todos los estados</option>
                                {Object.entries(STATUSES).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                        </div>

                        <div className="col-6 col-md-3">
                            <select
                                className="form-select"
                                value={tipoServicio}
                                onChange={(event) =>
                                    setTipoServicio(event.target.value)
                                }
                                aria-label="Filtrar por servicio"
                            >
                                <option value="">Todos los servicios</option>
                                {Object.entries(SERVICE_TYPES).map(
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
                            <SecondaryButton onClick={clearFilters}>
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
                                    <th className="ps-3">Pedido</th>
                                    <th>Cliente</th>
                                    <th>Viaje</th>
                                    <th>Servicio</th>
                                    <th>Estado</th>
                                    <th>Pago</th>
                                    <th className="text-end">Total</th>
                                    <th>Entrega</th>
                                    <th className="text-end pe-3">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {orders.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan="9"
                                            className="text-center text-secondary py-5"
                                        >
                                            <i className="bi bi-box-seam fs-3 d-block mb-2"></i>
                                            No se encontraron pedidos.
                                        </td>
                                    </tr>
                                )}

                                {orders.data.map((order) => (
                                    <tr key={order.id}>
                                        <td className="ps-3">
                                            <div className="fw-semibold">
                                                {order.code}
                                            </div>
                                            <div className="small text-secondary">
                                                <i className="bi bi-upc-scan me-1"></i>
                                                {order.tracking_mrw}
                                            </div>
                                        </td>
                                        <td>
                                            {order.cliente ? (
                                                <>
                                                    <div className="fw-semibold">
                                                        {order.cliente.name}
                                                    </div>
                                                    <div className="small text-secondary">
                                                        {order.cliente.email}
                                                    </div>
                                                </>
                                            ) : (
                                                <span className="text-secondary small">
                                                    Sin cliente
                                                </span>
                                            )}
                                        </td>
                                        <td>
                                            {order.viaje ? (
                                                <>
                                                    <div className="fw-semibold">
                                                        {order.viaje.code}
                                                    </div>
                                                    <div className="small text-secondary">
                                                        {order.viaje.conductor
                                                            ? `${order.viaje.conductor.name ?? 'Conductor'} · ${order.viaje.conductor.placa}`
                                                            : 'Sin conductor'}
                                                    </div>
                                                </>
                                            ) : (
                                                <span className="badge text-bg-light border">
                                                    Sin viaje
                                                </span>
                                            )}
                                        </td>
                                        <td>
                                            <span className="badge text-bg-primary-subtle text-primary-emphasis">
                                                {SERVICE_TYPES[
                                                    order.tipo_servicio
                                                ] ?? order.tipo_servicio}
                                            </span>
                                        </td>
                                        <td>
                                            <span
                                                className={`badge ${
                                                    STATUS_BADGES[
                                                        order.estado
                                                    ] ?? 'text-bg-secondary'
                                                }`}
                                            >
                                                {STATUSES[order.estado] ??
                                                    order.estado}
                                            </span>
                                        </td>
                                        <td>
                                            <span
                                                className={`badge ${
                                                    PAYMENT_BADGES[
                                                        order.estado_pago
                                                    ] ?? 'text-bg-secondary'
                                                }`}
                                            >
                                                {PAYMENT_STATUSES[
                                                    order.estado_pago
                                                ] ?? order.estado_pago}
                                            </span>
                                        </td>
                                        <td className="text-end">
                                            <div className="fw-semibold">
                                                {formatMoney(order.total_usd)}
                                            </div>
                                            <div className="small text-secondary">
                                                {formatMoney(
                                                    order.total_ves,
                                                    'Bs',
                                                )}
                                            </div>
                                        </td>
                                        <td className="text-secondary">
                                            {formatDate(
                                                order.fecha_recogida_agendada,
                                            )}
                                        </td>
                                        <td className="text-end pe-3 table-actions">
                                            <div className="d-inline-flex gap-1">
                                                {can('pedidos.editar') && (
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-primary"
                                                        onClick={() =>
                                                            openEditModal(order)
                                                        }
                                                    >
                                                        <i className="bi bi-pencil me-1"></i>
                                                        Editar
                                                    </button>
                                                )}

                                                {order.viaje?.conductor ? (
                                                    <a
                                                        href={route(
                                                            'orders.carta-autorizacion',
                                                            order.id,
                                                        )}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="btn btn-sm btn-outline-secondary"
                                                        title="Carta de autorización de retiro de encomienda"
                                                    >
                                                        <i className="bi bi-file-earmark-pdf me-1"></i>
                                                        Carta
                                                    </a>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-secondary"
                                                        disabled
                                                        title="Asigne un conductor al pedido para generar la carta de autorización."
                                                    >
                                                        <i className="bi bi-file-earmark-pdf me-1"></i>
                                                        Carta
                                                    </button>
                                                )}

                                                {can('pedidos.eliminar') && (
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-danger"
                                                        onClick={() =>
                                                            deleteOrder(order)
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
                        Mostrando {orders.from ?? 0} a {orders.to ?? 0} de{' '}
                        {orders.total} pedidos
                    </span>
                    <Pagination links={orders.links} />
                </div>
            </div>

            <Modal show={isModalOpen} onClose={closeModal} maxWidth="xl">
                <form onSubmit={submit}>
                    <div className="modal-header">
                        <h5 className="modal-title">
                            {editingOrder ? 'Editar pedido' : 'Nuevo pedido'}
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
                            {editingOrder
                                ? 'Actualiza los datos del pedido y su estado.'
                                : 'Registra un pedido y define su forma de entrega y cobro.'}
                        </p>

                        <h6 className="text-uppercase text-secondary small fw-bold">
                            Datos generales
                        </h6>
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
                                    htmlFor="cliente_id"
                                    value="Cliente"
                                />
                                <select
                                    id="cliente_id"
                                    className="form-select mt-1"
                                    value={form.data.cliente_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'cliente_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Selecciona un cliente</option>
                                    {opcionesCliente.map((client) => (
                                        <option
                                            key={client.id}
                                            value={client.id}
                                        >
                                            {client.name} — {client.email}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.cliente_id} />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="viaje_id"
                                    value="Viaje"
                                />
                                <select
                                    id="viaje_id"
                                    className="form-select mt-1"
                                    value={form.data.viaje_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'viaje_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Sin viaje</option>
                                    {viajes.map((viaje) => (
                                        <option key={viaje.id} value={viaje.id}>
                                            {viaje.code}
                                            {viaje.conductor?.user
                                                ? ` — ${viaje.conductor.user.name}`
                                                : ''}
                                        </option>
                                    ))}
                                </select>
                                <div className="form-text">
                                    El conductor se define en el viaje.
                                </div>
                                <InputError message={form.errors.viaje_id} />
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
                                    value="Estado del pedido"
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
                                    {Object.entries(STATUSES).map(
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
                                    htmlFor="tracking_mrw"
                                    value="Guía MRW"
                                />
                                <TextInput
                                    id="tracking_mrw"
                                    value={form.data.tracking_mrw}
                                    onChange={(event) =>
                                        form.setData(
                                            'tracking_mrw',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError
                                    message={form.errors.tracking_mrw}
                                />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="remitente"
                                    value="Remitente"
                                />
                                <TextInput
                                    id="remitente"
                                    value={form.data.remitente}
                                    onChange={(event) =>
                                        form.setData(
                                            'remitente',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError message={form.errors.remitente} />
                            </div>
                        </div>

                        <h6 className="text-uppercase text-secondary small fw-bold mt-4">
                            Paquete y seguro
                        </h6>
                        <div className="row g-3">
                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="rango_peso"
                                    value="Rango de peso"
                                />
                                <select
                                    id="rango_peso"
                                    className="form-select mt-1"
                                    value={form.data.rango_peso}
                                    onChange={(event) =>
                                        form.setData(
                                            'rango_peso',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {Object.entries(WEIGHTS).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <InputError message={form.errors.rango_peso} />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="tipo_paquete"
                                    value="Tipo de paquete"
                                />
                                <select
                                    id="tipo_paquete"
                                    className="form-select mt-1"
                                    value={form.data.tipo_paquete}
                                    onChange={(event) =>
                                        form.setData(
                                            'tipo_paquete',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {Object.entries(PACKAGES).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <InputError
                                    message={form.errors.tipo_paquete}
                                />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="tipo_seguro"
                                    value="Tipo de seguro"
                                />
                                <select
                                    id="tipo_seguro"
                                    className="form-select mt-1"
                                    value={form.data.tipo_seguro}
                                    onChange={(event) =>
                                        form.setData(
                                            'tipo_seguro',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {Object.entries(INSURANCES).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <InputError
                                    message={form.errors.tipo_seguro}
                                />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="valor_declarado_usd"
                                    value="Valor declarado (USD)"
                                />
                                <NumericInput
                                    id="valor_declarado_usd"
                                    value={form.data.valor_declarado_usd}
                                    onChange={(event) =>
                                        form.setData(
                                            'valor_declarado_usd',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                    placeholder="0,00"
                                />
                                <InputError
                                    message={form.errors.valor_declarado_usd}
                                />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="tarifa_seguro_usd"
                                    value="Tarifa de seguro (USD)"
                                />
                                <NumericInput
                                    id="tarifa_seguro_usd"
                                    value={form.data.tarifa_seguro_usd}
                                    onChange={(event) =>
                                        form.setData(
                                            'tarifa_seguro_usd',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                    placeholder="0,00"
                                />
                                <InputError
                                    message={form.errors.tarifa_seguro_usd}
                                />
                            </div>
                        </div>

                        <h6 className="text-uppercase text-secondary small fw-bold mt-4">
                            Entrega
                        </h6>
                        <div className="row g-3">
                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="sector_entrega"
                                    value="Sector"
                                />
                                <TextInput
                                    id="sector_entrega"
                                    value={form.data.sector_entrega}
                                    onChange={(event) =>
                                        form.setData(
                                            'sector_entrega',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError
                                    message={form.errors.sector_entrega}
                                />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="calle_entrega"
                                    value="Calle"
                                />
                                <TextInput
                                    id="calle_entrega"
                                    value={form.data.calle_entrega}
                                    onChange={(event) =>
                                        form.setData(
                                            'calle_entrega',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError
                                    message={form.errors.calle_entrega}
                                />
                            </div>

                            <div className="col-12">
                                <InputLabel
                                    htmlFor="referencia_entrega"
                                    value="Referencia"
                                />
                                <textarea
                                    id="referencia_entrega"
                                    className="form-control mt-1"
                                    rows="2"
                                    value={form.data.referencia_entrega}
                                    onChange={(event) =>
                                        form.setData(
                                            'referencia_entrega',
                                            event.target.value,
                                        )
                                    }
                                ></textarea>
                                <InputError
                                    message={form.errors.referencia_entrega}
                                />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="fecha_recogida_agendada"
                                    value="Fecha de recogida"
                                />
                                <TextInput
                                    id="fecha_recogida_agendada"
                                    type="date"
                                    value={form.data.fecha_recogida_agendada}
                                    onChange={(event) =>
                                        form.setData(
                                            'fecha_recogida_agendada',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError
                                    message={
                                        form.errors.fecha_recogida_agendada
                                    }
                                />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="pin_entrega"
                                    value="PIN de entrega"
                                />
                                <TextInput
                                    id="pin_entrega"
                                    inputMode="numeric"
                                    maxLength="4"
                                    value={form.data.pin_entrega}
                                    onChange={(event) =>
                                        form.setData(
                                            'pin_entrega',
                                            event.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    className="mt-1"
                                    placeholder="4 dígitos"
                                />
                                <InputError message={form.errors.pin_entrega} />
                            </div>
                        </div>

                        <h6 className="text-uppercase text-secondary small fw-bold mt-4">
                            Cobro
                        </h6>
                        <div className="row g-3">
                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="tarifa_base_usd"
                                    value="Tarifa base (USD)"
                                />
                                <NumericInput
                                    id="tarifa_base_usd"
                                    value={form.data.tarifa_base_usd}
                                    onChange={(event) =>
                                        form.setData(
                                            'tarifa_base_usd',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                    placeholder="0,00"
                                />
                                <InputError
                                    message={form.errors.tarifa_base_usd}
                                />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="total_usd"
                                    value="Total (USD)"
                                />
                                <NumericInput
                                    id="total_usd"
                                    value={form.data.total_usd}
                                    onChange={(event) =>
                                        form.setData(
                                            'total_usd',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                    placeholder="0,00"
                                />
                                <InputError message={form.errors.total_usd} />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="tasa_cambio"
                                    value="Tasa de cambio (Bs/USD)"
                                />
                                <NumericInput
                                    id="tasa_cambio"
                                    value={form.data.tasa_cambio}
                                    onChange={(event) =>
                                        form.setData(
                                            'tasa_cambio',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                    placeholder="0,00"
                                />
                                <InputError
                                    message={form.errors.tasa_cambio}
                                />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="metodo_pago"
                                    value="Método de pago"
                                />
                                <select
                                    id="metodo_pago"
                                    className="form-select mt-1"
                                    value={form.data.metodo_pago}
                                    onChange={(event) =>
                                        form.setData(
                                            'metodo_pago',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Sin definir</option>
                                    {opcionesMetodoPago.map((metodo) => (
                                        <option
                                            key={metodo.value}
                                            value={metodo.value}
                                        >
                                            {metodo.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.metodo_pago} />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel
                                    htmlFor="estado_pago"
                                    value="Estado del pago"
                                />
                                <select
                                    id="estado_pago"
                                    className="form-select mt-1"
                                    value={form.data.estado_pago}
                                    onChange={(event) =>
                                        form.setData(
                                            'estado_pago',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {Object.entries(PAYMENT_STATUSES).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <InputError message={form.errors.estado_pago} />
                            </div>

                            <div className="col-12">
                                <InputLabel
                                    htmlFor="notas"
                                    value="Notas internas"
                                />
                                <textarea
                                    id="notas"
                                    className="form-control mt-1"
                                    rows="2"
                                    value={form.data.notas}
                                    onChange={(event) =>
                                        form.setData('notas', event.target.value)
                                    }
                                ></textarea>
                                <InputError message={form.errors.notas} />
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
                            {editingOrder ? 'Guardar cambios' : 'Crear pedido'}
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
