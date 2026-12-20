import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Pagination from '@/Components/Pagination';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

export default function Trash({ metodos, filters }) {
    const [search, setSearch] = useState(filters.search ?? '');

    const submitSearch = (event) => {
        event.preventDefault();
        router.get(
            route('metodos-pago.trash'),
            { search },
            { preserveState: true, replace: true },
        );
    };

    const restoreMetodo = (metodo) => {
        if (window.confirm(`¿Restaurar el método de pago "${metodo.nombre}"?`)) {
            router.post(route('metodos-pago.restore', metodo.id), {}, { preserveScroll: true });
        }
    };

    const forceDeleteMetodo = (metodo) => {
        if (
            window.confirm(
                `¿Eliminar permanentemente el método de pago "${metodo.nombre}"? Esta acción no se puede deshacer.`,
            )
        ) {
            router.delete(route('metodos-pago.force-destroy', metodo.id), {
                preserveScroll: true,
            });
        }
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Papelera de métodos de pago</h3>
                        <p className="text-secondary mb-0">
                            Restaura métodos borrados o elimínalos permanentemente.
                        </p>
                    </div>
                    <Link href={route('metodos-pago.index')} className="btn btn-outline-secondary">
                        <i className="bi bi-arrow-left me-2"></i>
                        Volver a métodos de pago
                    </Link>
                </div>
            }
        >
            <Head title="Papelera de métodos de pago" />

            <div className="card shadow-sm">
                <div className="card-header bg-white border-bottom-0 pb-0">
                    <form onSubmit={submitSearch} className="row g-2 align-items-end mb-3">
                        <div className="col-12 col-md-8">
                            <label htmlFor="search" className="form-label">
                                Buscar en papelera
                            </label>
                            <TextInput
                                id="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                className="w-100"
                                placeholder="Nombre, tipo, banco, titular..."
                            />
                        </div>
                        <div className="col-12 col-md-4 d-grid">
                            <button type="submit" className="btn btn-primary">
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
                                    <th className="ps-3">Nombre</th>
                                    <th>Ámbito</th>
                                    <th>Moneda</th>
                                    <th>Eliminado</th>
                                    <th className="text-end pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                {metodos.data.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="text-center text-secondary py-5">
                                            <i className="bi bi-trash3 fs-3 d-block mb-2"></i>
                                            La papelera está vacía.
                                        </td>
                                    </tr>
                                )}

                                {metodos.data.map((metodo) => (
                                    <tr key={metodo.id}>
                                        <td className="ps-3">
                                            <div className="fw-semibold">{metodo.nombre}</div>
                                            <div className="small text-secondary font-monospace">
                                                {metodo.tipo}
                                            </div>
                                        </td>
                                        <td>
                                            {metodo.es_empresa ? (
                                                <span className="badge text-bg-primary-subtle text-primary-emphasis">
                                                    Empresa
                                                </span>
                                            ) : (
                                                <span className="badge text-bg-info-subtle text-info-emphasis">
                                                    {metodo.conductor?.nombre ?? 'Conductor'}
                                                </span>
                                            )}
                                        </td>
                                        <td>{metodo.moneda}</td>
                                        <td className="text-secondary small">
                                            {metodo.deleted_at
                                                ? new Date(metodo.deleted_at).toLocaleString('es-ES')
                                                : '—'}
                                        </td>
                                        <td>
                                            <div className="d-flex justify-content-end gap-2">
                                                <SecondaryButton
                                                    type="button"
                                                    onClick={() => restoreMetodo(metodo)}
                                                >
                                                    <i className="bi bi-arrow-counterclockwise me-1"></i>
                                                    Restaurar
                                                </SecondaryButton>
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-outline-danger"
                                                    onClick={() => forceDeleteMetodo(metodo)}
                                                >
                                                    <i className="bi bi-x-octagon me-1"></i>
                                                    Eliminar permanentemente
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
                        Mostrando {metodos.from ?? 0} a {metodos.to ?? 0} de {metodos.total} métodos
                    </span>
                    <Pagination links={metodos.links} />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
