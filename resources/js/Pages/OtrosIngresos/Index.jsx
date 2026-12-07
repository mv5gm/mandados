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

const emptyForm = {
    fecha: new Date().toISOString().slice(0, 10),
    concepto: '',
    monto: '',
    moneda: 'USD',
    tasa: '',
    referencia: '',
    notas: '',
};

export default function Index({ ingresos, stats, filters }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [moneda, setMoneda] = useState(filters.moneda ?? '');
    const [desde, setDesde] = useState(filters.desde ?? '');
    const [hasta, setHasta] = useState(filters.hasta ?? '');
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingIngreso, setEditingIngreso] = useState(null);

    const form = useForm({ ...emptyForm });

    const openCreateModal = () => {
        setEditingIngreso(null);
        form.setData({ ...emptyForm });
        form.clearErrors();
        setIsModalOpen(true);
    };

    const openEditModal = (ingreso) => {
        setEditingIngreso(ingreso);
        form.setData({
            fecha: ingreso.fecha ?? '',
            concepto: ingreso.concepto ?? '',
            monto: formatDecimal(ingreso.monto),
            moneda: ingreso.moneda ?? 'USD',
            tasa: formatDecimal(ingreso.tasa),
            referencia: ingreso.referencia ?? '',
            notas: ingreso.notas ?? '',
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
            route('otros-ingresos.index'),
            { search, moneda, desde, hasta },
            { preserveState: true, replace: true },
        );
    };

    const clearFilters = () => {
        setSearch('');
        setMoneda('');
        setDesde('');
        setHasta('');
        router.get(route('otros-ingresos.index'));
    };

    const submit = (event) => {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            monto: normalizeDecimal(data.monto),
            tasa: data.moneda === 'VES' ? normalizeDecimal(data.tasa) : null,
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        };

        if (editingIngreso) {
            form.put(route('otros-ingresos.update', editingIngreso.id), options);
        } else {
            form.post(route('otros-ingresos.store'), options);
        }
    };

    const deleteIngreso = (ingreso) => {
        if (
            window.confirm(
                `¿Eliminar el ingreso "${ingreso.concepto}"? Esta acción no se puede deshacer.`,
            )
        ) {
            router.delete(route('otros-ingresos.destroy', ingreso.id), {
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
            label: 'Total otros ingresos',
            value: formatMoney(stats.total_usd),
            icon: 'bi-wallet2',
            color: 'info',
        },
        {
            label: 'Registros',
            value: stats.cantidad,
            icon: 'bi-list-check',
            color: 'primary',
        },
        {
            label: 'Ingresos del mes',
            value: formatMoney(stats.mes_usd),
            icon: 'bi-calendar-month',
            color: 'success',
        },
        {
            label: 'Ingresos de hoy',
            value: formatMoney(stats.hoy_usd),
            icon: 'bi-calendar-day',
            color: 'secondary',
        },
    ];

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Otros ingresos</h3>
                        <p className="text-secondary mb-0">
                            Registra ingresos que no provienen de pagos de pedidos.
                        </p>
                    </div>
                    <PrimaryButton type="button" onClick={openCreateModal}>
                        <i className="bi bi-plus-lg me-2"></i>
                        Nuevo ingreso
                    </PrimaryButton>
                </div>
            }
        >
            <Head title="Otros ingresos" />

            <div className="alert alert-info mb-3" role="alert">
                Estos ingresos se muestran por separado y <strong>no se incluyen</strong> en la ganancia del dashboard.
            </div>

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
                        <div className="col-12 col-lg-5">
                            <InputLabel htmlFor="search" value="Buscar ingreso" />
                            <TextInput
                                id="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                className="mt-1 w-100"
                                placeholder="Concepto, referencia, notas..."
                            />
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
                        <div className="col-6 col-lg-2">
                            <InputLabel htmlFor="desde" value="Desde" />
                            <TextInput
                                id="desde"
                                type="date"
                                value={desde}
                                onChange={(event) =>
                                    setDesde(event.target.value)
                                }
                                className="mt-1"
                            />
                        </div>
                        <div className="col-6 col-lg-2">
                            <InputLabel htmlFor="hasta" value="Hasta" />
                            <TextInput
                                id="hasta"
                                type="date"
                                value={hasta}
                                onChange={(event) =>
                                    setHasta(event.target.value)
                                }
                                className="mt-1"
                            />
                        </div>
                        <div className="col-12 d-flex flex-wrap gap-2 mt-2">
                            <button type="submit" className="btn btn-primary">
                                <i className="bi bi-search me-2"></i>
                                Buscar
                            </button>
                            <button
                                type="button"
                                className="btn btn-outline-secondary"
                                onClick={clearFilters}
                            >
                                <i className="bi bi-eraser me-2"></i>
                                Limpiar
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
                                    <th>Concepto</th>
                                    <th className="text-end">Monto</th>
                                    <th className="text-end">Monto USD</th>
                                    <th>Registrado por</th>
                                    <th className="text-end pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                {ingresos.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="text-center text-secondary py-4"
                                        >
                                            No hay otros ingresos registrados.
                                        </td>
                                    </tr>
                                )}

                                {ingresos.data.map((ingreso) => (
                                    <tr key={ingreso.id}>
                                        <td className="ps-3 text-nowrap">
                                            {formatDate(ingreso.fecha)}
                                        </td>
                                        <td>
                                            <div className="fw-semibold">
                                                {ingreso.concepto}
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
                                        <td className="text-secondary">
                                            {ingreso.creado_por ?? '—'}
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
                                ? 'Editar ingreso externo'
                                : 'Nuevo ingreso externo'}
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
                            <div className="col-12 col-md-4">
                                <InputLabel htmlFor="fecha" value="Fecha" />
                                <TextInput
                                    id="fecha"
                                    type="date"
                                    value={form.data.fecha}
                                    onChange={(event) =>
                                        form.setData(
                                            'fecha',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError message={form.errors.fecha} />
                            </div>

                            <div className="col-12 col-md-4">
                                <InputLabel htmlFor="moneda" value="Moneda" />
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
                                <InputLabel
                                    htmlFor="concepto"
                                    value="Concepto"
                                />
                                <TextInput
                                    id="concepto"
                                    value={form.data.concepto}
                                    onChange={(event) =>
                                        form.setData(
                                            'concepto',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                    placeholder="Ej. Aporte externo"
                                />
                                <InputError message={form.errors.concepto} />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="monto"
                                    value={`Monto (${form.data.moneda})`}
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

                            {form.data.moneda === 'VES' && (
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
                                    value="Referencia"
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
                                    placeholder="Número de referencia (opcional)"
                                />
                                <InputError
                                    message={form.errors.referencia}
                                />
                            </div>

                            <div className="col-12">
                                <InputLabel htmlFor="notas" value="Notas" />
                                <textarea
                                    id="notas"
                                    className="form-control mt-1"
                                    rows={3}
                                    value={form.data.notas}
                                    onChange={(event) =>
                                        form.setData(
                                            'notas',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Detalles adicionales"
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
