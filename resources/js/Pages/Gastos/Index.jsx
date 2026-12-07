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
    categoria: 'operaciones',
    concepto: '',
    monto: '',
    moneda: 'USD',
    tasa: '',
    referencia: '',
    notas: '',
};

export default function Index({ gastos, stats, categorias, filters }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [categoria, setCategoria] = useState(filters.categoria ?? '');
    const [moneda, setMoneda] = useState(filters.moneda ?? '');
    const [desde, setDesde] = useState(filters.desde ?? '');
    const [hasta, setHasta] = useState(filters.hasta ?? '');
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingGasto, setEditingGasto] = useState(null);

    const form = useForm({ ...emptyForm });

    const openCreateModal = () => {
        setEditingGasto(null);
        form.setData({ ...emptyForm });
        form.clearErrors();
        setIsModalOpen(true);
    };

    const openEditModal = (gasto) => {
        setEditingGasto(gasto);
        form.setData({
            fecha: gasto.fecha ?? '',
            categoria: gasto.categoria ?? 'operaciones',
            concepto: gasto.concepto ?? '',
            monto: formatDecimal(gasto.monto),
            moneda: gasto.moneda ?? 'USD',
            tasa: formatDecimal(gasto.tasa),
            referencia: gasto.referencia ?? '',
            notas: gasto.notas ?? '',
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
            route('gastos.index'),
            { search, categoria, moneda, desde, hasta },
            { preserveState: true, replace: true },
        );
    };

    const clearFilters = () => {
        setSearch('');
        setCategoria('');
        setMoneda('');
        setDesde('');
        setHasta('');
        router.get(route('gastos.index'));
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

        if (editingGasto) {
            form.put(route('gastos.update', editingGasto.id), options);
        } else {
            form.post(route('gastos.store'), options);
        }
    };

    const deleteGasto = (gasto) => {
        if (
            window.confirm(
                `¿Eliminar el gasto "${gasto.concepto}"? Esta acción no se puede deshacer.`,
            )
        ) {
            router.delete(route('gastos.destroy', gasto.id), {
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
            label: 'Gastos totales',
            value: formatMoney(stats.total_usd),
            icon: 'bi-receipt-cutoff',
            color: 'danger',
        },
        {
            label: 'Registros',
            value: stats.cantidad,
            icon: 'bi-list-check',
            color: 'primary',
        },
        {
            label: 'Gastos del mes',
            value: formatMoney(stats.mes_usd),
            icon: 'bi-calendar-month',
            color: 'warning',
        },
        {
            label: 'Gastos de hoy',
            value: formatMoney(stats.hoy_usd),
            icon: 'bi-calendar-day',
            color: 'info',
        },
    ];

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Gastos</h3>
                        <p className="text-secondary mb-0">
                            Registra y controla los gastos de la operación.
                        </p>
                    </div>
                    <PrimaryButton type="button" onClick={openCreateModal}>
                        <i className="bi bi-plus-lg me-2"></i>
                        Nuevo gasto
                    </PrimaryButton>
                </div>
            }
        >
            <Head title="Gastos" />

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
                        <div className="col-12 col-lg-4">
                            <InputLabel htmlFor="search" value="Buscar gasto" />
                            <TextInput
                                id="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                className="mt-1 w-100"
                                placeholder="Concepto, categoría, referencia..."
                            />
                        </div>
                        <div className="col-6 col-lg-2">
                            <InputLabel
                                htmlFor="categoria"
                                value="Categoría"
                            />
                            <select
                                id="categoria"
                                className="form-select mt-1"
                                value={categoria}
                                onChange={(event) =>
                                    setCategoria(event.target.value)
                                }
                            >
                                <option value="">Todas</option>
                                {categorias.map((opcion) => (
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
                                    <th>Categoría</th>
                                    <th className="text-end">Monto</th>
                                    <th className="text-end">Monto USD</th>
                                    <th>Registrado por</th>
                                    <th className="text-end pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                {gastos.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="text-center text-secondary py-4"
                                        >
                                            No hay gastos registrados.
                                        </td>
                                    </tr>
                                )}

                                {gastos.data.map((gasto) => (
                                    <tr key={gasto.id}>
                                        <td className="ps-3 text-nowrap">
                                            {formatDate(gasto.fecha)}
                                        </td>
                                        <td>
                                            <div className="fw-semibold">
                                                {gasto.concepto}
                                            </div>
                                            {gasto.referencia && (
                                                <div className="small text-secondary font-monospace">
                                                    Ref. {gasto.referencia}
                                                </div>
                                            )}
                                        </td>
                                        <td>
                                            <span className="badge text-bg-secondary-subtle text-secondary-emphasis">
                                                {gasto.categoria_label}
                                            </span>
                                        </td>
                                        <td className="text-end text-nowrap">
                                            {formatMoney(
                                                gasto.monto,
                                                gasto.moneda,
                                            )}
                                        </td>
                                        <td className="text-end text-nowrap fw-semibold">
                                            {formatMoney(gasto.monto_usd)}
                                        </td>
                                        <td className="text-secondary">
                                            {gasto.creado_por ?? '—'}
                                        </td>
                                        <td>
                                            <div className="d-flex justify-content-end gap-2 table-actions">
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-outline-primary"
                                                    onClick={() =>
                                                        openEditModal(gasto)
                                                    }
                                                    title="Editar"
                                                >
                                                    <i className="bi bi-pencil-square"></i>
                                                </button>
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-outline-danger"
                                                    onClick={() =>
                                                        deleteGasto(gasto)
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
                        Mostrando {gastos.from ?? 0} a {gastos.to ?? 0} de{' '}
                        {gastos.total} gastos
                    </span>
                    <Pagination links={gastos.links} />
                </div>
            </div>

            <Modal show={isModalOpen} onClose={closeModal} maxWidth="lg">
                <form onSubmit={submit}>
                    <div className="modal-header">
                        <h5 className="modal-title">
                            {editingGasto ? 'Editar gasto' : 'Nuevo gasto'}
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
                                <InputLabel
                                    htmlFor="categoria"
                                    value="Categoría"
                                />
                                <select
                                    id="categoria"
                                    className="form-select mt-1"
                                    value={form.data.categoria}
                                    onChange={(event) =>
                                        form.setData(
                                            'categoria',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {categorias.map((opcion) => (
                                        <option
                                            key={opcion.value}
                                            value={opcion.value}
                                        >
                                            {opcion.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.categoria} />
                            </div>

                            <div className="col-12 col-md-4">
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
                                    placeholder="Ej. Compra de combustible"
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
                                    placeholder="Número de factura u operación"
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
                                    placeholder="Detalles adicionales del gasto"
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
                            {editingGasto
                                ? 'Guardar cambios'
                                : 'Registrar gasto'}
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
