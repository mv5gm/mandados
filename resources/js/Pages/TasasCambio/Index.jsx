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

const ORIGENES = {
    bcv: 'BCV',
    manual: 'Manual',
};

const emptyForm = {
    moneda: 'USD',
    tasa: '',
    origen: 'bcv',
    fecha_efectiva: new Date().toISOString().slice(0, 10),
    activo: true,
};

export default function Index({ tasas, stats, filters }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [activo, setActivo] = useState(filters.activo ?? '');
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingTasa, setEditingTasa] = useState(null);

    const form = useForm({ ...emptyForm });

    const openCreateModal = () => {
        setEditingTasa(null);
        form.setData({ ...emptyForm });
        form.clearErrors();
        setIsModalOpen(true);
    };

    const openEditModal = (tasa) => {
        setEditingTasa(tasa);
        form.setData({
            moneda: tasa.moneda ?? 'USD',
            tasa: formatDecimal(tasa.tasa),
            origen: tasa.origen ?? 'bcv',
            fecha_efectiva: tasa.fecha_efectiva ?? '',
            activo: Boolean(tasa.activo),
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
            route('tasas-cambio.index'),
            { search, activo },
            { preserveState: true, replace: true },
        );
    };

    const submit = (event) => {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            tasa: normalizeDecimal(data.tasa),
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        };

        if (editingTasa) {
            form.put(route('tasas-cambio.update', editingTasa.id), options);
        } else {
            form.post(route('tasas-cambio.store'), options);
        }
    };

    const deleteTasa = (tasa) => {
        if (
            window.confirm(
                `¿Eliminar la tasa ${tasa.moneda} con fecha ${tasa.fecha_efectiva}?`,
            )
        ) {
            router.delete(route('tasas-cambio.destroy', tasa.id), {
                preserveScroll: true,
            });
        }
    };

    const formatTasa = (value) =>
        Number(value).toLocaleString('es-VE', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });

    const formatFecha = (value) =>
        value ? new Date(`${value}T00:00:00`).toLocaleDateString('es-ES') : '—';

    const statCards = [
        {
            label: 'Total',
            value: stats.total,
            icon: 'bi-currency-exchange',
            color: 'primary',
        },
        {
            label: 'Activas',
            value: stats.activas,
            icon: 'bi-check2-circle',
            color: 'success',
        },
        {
            label: 'Inactivas',
            value: stats.inactivas,
            icon: 'bi-x-circle',
            color: 'secondary',
        },
    ];

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Tasas de cambio</h3>
                        <p className="text-secondary mb-0">
                            Administra las tasas de cambio disponibles en el
                            sistema.
                        </p>
                    </div>
                    <PrimaryButton type="button" onClick={openCreateModal}>
                        <i className="bi bi-plus-lg me-2"></i>
                        Nueva tasa
                    </PrimaryButton>
                </div>
            }
        >
            <Head title="Tasas de cambio" />

            <div className="row g-3 mb-3">
                {statCards.map((card) => (
                    <div className="col-12 col-md-4" key={card.label}>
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
                        <div className="col-12 col-md-8">
                            <InputLabel
                                htmlFor="search"
                                value="Buscar tasa"
                            />
                            <TextInput
                                id="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                className="mt-1 w-100"
                                placeholder="Moneda, origen o valor"
                            />
                        </div>
                        <div className="col-12 col-md-2">
                            <InputLabel htmlFor="activo" value="Estado" />
                            <select
                                id="activo"
                                className="form-select mt-1"
                                value={activo}
                                onChange={(event) =>
                                    setActivo(event.target.value)
                                }
                            >
                                <option value="">Todas</option>
                                <option value="activo">Activas</option>
                                <option value="inactivo">Inactivas</option>
                            </select>
                        </div>
                        <div className="col-12 col-md-2 d-grid">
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
                                    <th className="ps-3">Moneda</th>
                                    <th>Tasa</th>
                                    <th>Origen</th>
                                    <th>Fecha efectiva</th>
                                    <th>Estado</th>
                                    <th>Creado por</th>
                                    <th className="text-end pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                {tasas.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="text-center text-secondary py-4"
                                        >
                                            No hay tasas de cambio registradas.
                                        </td>
                                    </tr>
                                )}

                                {tasas.data.map((tasa) => (
                                    <tr key={tasa.id}>
                                        <td className="ps-3 fw-semibold">
                                            {tasa.moneda}
                                        </td>
                                        <td className="font-monospace">
                                            {formatTasa(tasa.tasa)}
                                        </td>
                                        <td>
                                            {ORIGENES[tasa.origen] ??
                                                tasa.origen}
                                        </td>
                                        <td>{formatFecha(tasa.fecha_efectiva)}</td>
                                        <td>
                                            <span
                                                className={`badge ${
                                                    tasa.activo
                                                        ? 'text-bg-success'
                                                        : 'text-bg-secondary'
                                                }`}
                                            >
                                                {tasa.activo
                                                    ? 'Activa'
                                                    : 'Inactiva'}
                                            </span>
                                        </td>
                                        <td>{tasa.creado_por ?? '—'}</td>
                                        <td>
                                            <div className="d-flex justify-content-end gap-2 table-actions">
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-outline-primary"
                                                    onClick={() =>
                                                        openEditModal(tasa)
                                                    }
                                                    title="Editar"
                                                >
                                                    <i className="bi bi-pencil-square"></i>
                                                </button>
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-outline-danger"
                                                    onClick={() =>
                                                        deleteTasa(tasa)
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
                        Mostrando {tasas.from ?? 0} a {tasas.to ?? 0} de{' '}
                        {tasas.total} tasas
                    </span>
                    <Pagination links={tasas.links} />
                </div>
            </div>

            <Modal show={isModalOpen} onClose={closeModal} maxWidth="md">
                <form onSubmit={submit}>
                    <div className="modal-header">
                        <h5 className="modal-title">
                            {editingTasa
                                ? 'Editar tasa de cambio'
                                : 'Nueva tasa de cambio'}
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
                            <div className="col-12 col-md-6">
                                <InputLabel htmlFor="moneda" value="Moneda" />
                                <TextInput
                                    id="moneda"
                                    value={form.data.moneda}
                                    onChange={(event) =>
                                        form.setData(
                                            'moneda',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                    maxLength="3"
                                    placeholder="USD"
                                />
                                <InputError message={form.errors.moneda} />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel htmlFor="tasa" value="Tasa" />
                                <NumericInput
                                    id="tasa"
                                    value={form.data.tasa}
                                    onChange={(event) =>
                                        form.setData('tasa', event.target.value)
                                    }
                                    className="mt-1"
                                    placeholder="41,00"
                                />
                                <InputError message={form.errors.tasa} />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel htmlFor="origen" value="Origen" />
                                <select
                                    id="origen"
                                    className="form-select mt-1"
                                    value={form.data.origen}
                                    onChange={(event) =>
                                        form.setData(
                                            'origen',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {Object.entries(ORIGENES).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <InputError message={form.errors.origen} />
                            </div>

                            <div className="col-12 col-md-6">
                                <InputLabel
                                    htmlFor="fecha_efectiva"
                                    value="Fecha efectiva"
                                />
                                <TextInput
                                    id="fecha_efectiva"
                                    type="date"
                                    value={form.data.fecha_efectiva}
                                    onChange={(event) =>
                                        form.setData(
                                            'fecha_efectiva',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1"
                                />
                                <InputError
                                    message={form.errors.fecha_efectiva}
                                />
                            </div>

                            <div className="col-12">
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
                                        value="Tasa activa"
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
                            {editingTasa
                                ? 'Guardar cambios'
                                : 'Crear tasa'}
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
