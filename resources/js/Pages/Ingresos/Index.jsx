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
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

const ESTADO_BADGES = {
    pendiente: 'text-bg-secondary',
    enviado: 'text-bg-info',
    verificado: 'text-bg-success',
    rechazado: 'text-bg-danger',
    reembolsado: 'text-bg-warning',
};

const emptyForm = {
    pedido_id: '',
    metodo: '',
    monto: '',
    tasa: '',
    referencia: '',
    banco: '',
    telefono_pagante: '',
    estado: 'enviado',
};

export default function Index({
    ingresos,
    stats,
    pedidos,
    metodos,
    estados,
    filters,
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [estado, setEstado] = useState(filters.estado ?? '');
    const [moneda, setMoneda] = useState(filters.moneda ?? '');
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingIngreso, setEditingIngreso] = useState(null);

    const defaultMetodo = metodos[0]?.value ?? '';

    const form = useForm({ ...emptyForm, metodo: defaultMetodo });

    const opcionesMetodos = [...metodos];

    if (
        editingIngreso?.metodo &&
        !opcionesMetodos.some((metodo) => metodo.value === editingIngreso.metodo)
    ) {
        opcionesMetodos.push({
            value: editingIngreso.metodo,
            label: `${editingIngreso.metodo_label ?? editingIngreso.metodo} (inactivo)`,
            moneda: editingIngreso.moneda,
            referencia_requerida: false,
        });
    }

    const metodoSeleccionado = opcionesMetodos.find(
        (metodo) => metodo.value === form.data.metodo,
    );
    const esBolivares = metodoSeleccionado?.moneda === 'VES';

    const openCreateModal = () => {
        setEditingIngreso(null);
        form.setData({ ...emptyForm, metodo: defaultMetodo });
        form.clearErrors();
        setIsModalOpen(true);
    };

    const openEditModal = (ingreso) => {
        setEditingIngreso(ingreso);
        form.setData({
            pedido_id: ingreso.pedido_id ?? '',
            metodo: ingreso.metodo ?? '',
            monto: formatDecimal(ingreso.monto),
            tasa: formatDecimal(ingreso.tasa),
            referencia: ingreso.referencia ?? '',
            banco: ingreso.banco ?? '',
            telefono_pagante: ingreso.telefono_pagante ?? '',
            estado: ingreso.estado ?? 'enviado',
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
            route('ingresos.index'),
            { search, estado, moneda },
            { preserveState: true, replace: true },
        );
    };

    const submit = (event) => {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            monto: normalizeDecimal(data.monto),
            tasa: esBolivares ? normalizeDecimal(data.tasa) : null,
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        };

        if (editingIngreso) {
            form.put(route('ingresos.update', editingIngreso.id), options);
        } else {
            form.post(route('ingresos.store'), options);
        }
    };

    const deleteIngreso = (ingreso) => {
        if (
            window.confirm(
                `¿Eliminar el ingreso del pedido ${ingreso.pedido_code ?? ingreso.id}? Esta acción no se puede deshacer.`,
            )
        ) {
            router.delete(route('ingresos.destroy', ingreso.id), {
                preserveScroll: true,
            });
        }
    };

    const formatMoney = (value, currency = 'USD') => {
        if (value === null || value === undefined || value === '') {
            return '—';
        }

        return `${Number(value).toLocaleString('es-VE', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })} ${currency}`;
    };

    const formatDate = (value) =>
        value ? new Date(`${value}T00:00:00`).toLocaleDateString('es-ES') : '—';

    const statCards = [
        {
            label: 'Ingresos totales',
            value: formatMoney(stats.total_usd),
            icon: 'bi-cash-stack',
            color: 'success',
        },
        {
            label: 'Registros',
            value: stats.cantidad,
            icon: 'bi-list-check',
            color: 'primary',
        },
        {
            label: 'Verificados',
            value: stats.verificados,
            icon: 'bi-check2-circle',
            color: 'info',
        },
        {
            label: 'Por verificar',
            value: stats.pendientes,
            icon: 'bi-hourglass-split',
            color: 'warning',
        },
    ];

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Ingresos</h3>
                        <p className="text-secondary mb-0">
                            Pagos recibidos de los pedidos.
                        </p>
                    </div>
                    <PrimaryButton type="button" onClick={openCreateModal}>
                        <i className="bi bi-plus-lg me-2"></i>
                        Nuevo ingreso
                    </PrimaryButton>
                </div>
            }
        >
            <Head title="Ingresos" />

            <div className="row g-3 mb-3">
                {statCards.map((card) => (
                    <div className="col-12 col-sm-6 col-xl-3" key={card.label}>
                        <div className="small-box bg-white border shadow-sm h-100">
                            <div className="inner">
                                <h3 className="fs-3">{card.value}</h3>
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
                                value="Buscar ingreso"
                            />
                            <TextInput
                                id="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                className="mt-1 w-100"
                                placeholder="Pedido, cliente, referencia..."
                            />
                        </div>
                        <div className="col-6 col-lg-2">
                            <InputLabel htmlFor="estado" value="Estado" />
                            <select
                                id="estado"
                                className="form-select mt-1"
                                value={estado}
                                onChange={(event) =>
                                    setEstado(event.target.value)
                                }
                            >
                                <option value="">Todos</option>
                                {estados.map((opcion) => (
                                    <option
                                        key={opcion.value}
                                        value={opcion.value}
                                    >
                                        {opcion.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="col-6 col-lg-2">
                            <InputLabel htmlFor="moneda" value="Moneda" />
                            <select
                                id="moneda"
                                className="form-select mt-1"
                                value={moneda}
                                onChange={(event) =>
                                    setMoneda(event.target.value)
                                }
                            >
                                <option value="">Todas</option>
                                <option value="USD">USD</option>
                                <option value="VES">VES</option>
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
                                    <th className="ps-3">Fecha</th>
                                    <th>Pedido</th>
                                    <th>Método</th>
                                    <th className="text-end">Monto</th>
                                    <th className="text-end">Monto USD</th>
                                    <th>Estado</th>
                                    <th className="text-end pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                {ingresos.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="text-center text-secondary py-4"
                                        >
                                            No hay ingresos registrados.
                                        </td>
                                    </tr>
                                )}

                                {ingresos.data.map((ingreso) => (
                                    <tr key={ingreso.id}>
                                        <td className="ps-3 text-nowrap">
                                            {formatDate(ingreso.fecha)}
                                        </td>
                                        <td>
                                            <div className="fw-semibold font-monospace">
                                                {ingreso.pedido_code ??
                                                    `#${ingreso.pedido_id}`}
                                            </div>
                                            <div className="small text-secondary">
                                                {ingreso.cliente ??
                                                    'Sin cliente'}
                                            </div>
                                        </td>
                                        <td>
                                            <div className="fw-semibold">
                                                {ingreso.metodo_label}
                                            </div>
                                            {ingreso.referencia && (
                                                <div className="small text-secondary font-monospace">
                                                    Ref. {ingreso.referencia}
                                                </div>
                                            )}
                                        </td>
                                        <td className="text-end text-nowrap">
                                            {formatMoney(
                                                ingreso.monto,
                                                ingreso.moneda,
                                            )}
                                        </td>
                                        <td className="text-end text-nowrap fw-semibold">
                                            {formatMoney(ingreso.monto_usd)}
                                        </td>
                                        <td>
                                            <span
                                                className={`badge ${
                                                    ESTADO_BADGES[
                                                        ingreso.estado
                                                    ] ?? 'text-bg-secondary'
                                                }`}
                                            >
                                                {ingreso.estado}
                                            </span>
                                        </td>
                                        <td>
                                            <div className="d-flex justify-content-end gap-2 table-actions">
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-outline-primary"
                                                    onClick={() =>
                                                        openEditModal(ingreso)
                                                    }
                                                    title="Editar"
                                                >
                                                    <i className="bi bi-pencil-square"></i>
                                                </button>
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-outline-danger"
                                                    onClick={() =>
                                                        deleteIngreso(ingreso)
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
                        Mostrando {ingresos.from ?? 0} a {ingresos.to ?? 0} de{' '}
                        {ingresos.total} ingresos
                    </span>
                    <Pagination links={ingresos.links} />
                </div>
            </div>

            <Modal show={isModalOpen} onClose={closeModal} maxWidth="lg">
                <form onSubmit={submit}>
                    <div className="modal-header">
                        <h5 className="modal-title">
                            {editingIngreso
                                ? 'Editar ingreso'
                                : 'Nuevo ingreso'}
                        </h5>
                        <button
                            type="button"
                            className="btn-close"
                            onClick={closeModal}
                            aria-label="Cerrar"
                        ></button>
                    </div>

                    <div className="modal-body">
                        <div className="row g-3">
                            <div className="col-12">
                                <InputLabel
                                    htmlFor="pedido_id"
                                    value="Pedido"
                                />
                                <select
                                    id="pedido_id"
                                    className="form-select mt-1"
                                    value={form.data.pedido_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'pedido_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">
                                        Selecciona un pedido
                                    </option>
                                    {pedidos.map((pedido) => (
                                        <option
                                            key={pedido.id}
                                            value={pedido.id}
                                        >
                                            {pedido.code}
                                            {pedido.cliente
                                                ? ` — ${pedido.cliente}`
                                                : ''}
                                            {` — ${formatMoney(pedido.total_usd)}`}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    message={form.errors.pedido_id}
                                />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="metodo"
                                    value="Método de pago"
                                />
                                <select
                                    id="metodo"
                                    className="form-select mt-1"
                                    value={form.data.metodo}
                                    onChange={(event) =>
                                        form.setData(
                                            'metodo',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">
                                        Selecciona un método
                                    </option>
                                    {opcionesMetodos.map((metodo) => (
                                        <option
                                            key={metodo.value}
                                            value={metodo.value}
                                        >
                                            {metodo.label} ({metodo.moneda})
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.metodo} />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="estado"
                                    value="Estado del pago"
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
                                    {estados.map((opcion) => (
                                        <option
                                            key={opcion.value}
                                            value={opcion.value}
                                        >
                                            {opcion.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.estado} />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="monto"
                                    value={`Monto${
                                        metodoSeleccionado
                                            ? ` (${metodoSeleccionado.moneda})`
                                            : ''
                                    }`}
                                />
                                <NumericInput
                                    id="monto"
                                    value={form.data.monto}
                                    onChange={(event) =>
                                        form.setData(
                                            'monto',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                    placeholder="0,00"
                                />
                                <InputError message={form.errors.monto} />
                            </div>

                            {esBolivares && (
                                <div className="col-12 col-md-6">
                                    <InputLabel
                                        htmlFor="tasa"
                                        value="Tasa de cambio"
                                    />
                                    <NumericInput
                                        id="tasa"
                                        value={form.data.tasa}
                                        onChange={(event) =>
                                            form.setData(
                                                'tasa',
                                                event.target.value,
                                            )
                                        }
                                        className="mt-1"
                                        placeholder="0,00"
                                    />
                                    <div className="small text-secondary mt-1">
                                        Si se deja vacío se usa la tasa activa.
                                    </div>
                                    <InputError message={form.errors.tasa} />
                                </div>
                            )}

                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="referencia"
                                    value={`Referencia${
                                        metodoSeleccionado?.referencia_requerida
                                            ? ' *'
                                            : ''
                                    }`}
                                />
                                <TextInput
                                    id="referencia"
                                    value={form.data.referencia}
                                    onChange={(event) =>
                                        form.setData(
                                            'referencia',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                    placeholder="Número de operación"
                                />
                                <InputError
                                    message={form.errors.referencia}
                                />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="banco"
                                    value="Banco emisor"
                                />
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
                                    htmlFor="telefono_pagante"
                                    value="Teléfono del pagante"
                                />
                                <TextInput
                                    id="telefono_pagante"
                                    value={form.data.telefono_pagante}
                                    onChange={(event) =>
                                        form.setData(
                                            'telefono_pagante',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError
                                    message={form.errors.telefono_pagante}
                                />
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
                            {editingIngreso
                                ? 'Guardar cambios'
                                : 'Registrar ingreso'}
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
