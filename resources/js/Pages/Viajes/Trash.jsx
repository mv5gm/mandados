import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Pagination from '@/Components/Pagination';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { Head, Link, router, usePage } from '@inertiajs/react';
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

export default function Trash({ viajes, filters }) {
    const { auth } = usePage().props;
    const can = (permission) => auth.permissions.includes(permission);
    const [search, setSearch] = useState(filters.search ?? '');

    const submitSearch = (event) => {
        event.preventDefault();
        router.get(route('viajes.trash'), { search }, { preserveState: true, replace: true });
    };

    const restoreViaje = (viaje) => {
        if (window.confirm(`¿Restaurar el viaje ${viaje.code}?`)) {
            router.post(route('viajes.restore', viaje.id), {}, { preserveScroll: true });
        }
    };

    const forceDeleteViaje = (viaje) => {
        if (
            window.confirm(
                `¿Eliminar permanentemente el viaje ${viaje.code}? Esta acción no se puede deshacer.`,
            )
        ) {
            router.delete(route('viajes.force-destroy', viaje.id), { preserveScroll: true });
        }
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Papelera de viajes</h3>
                        <p className="text-secondary mb-0">
                            Restaura viajes borrados o elimínalos permanentemente.
                        </p>
                    </div>
                    <Link href={route('viajes.index')} className="btn btn-outline-secondary">
                        <i className="bi bi-arrow-left me-2"></i>
                        Volver a viajes
                    </Link>
                </div>
            }
        >
            <Head title="Papelera de viajes" />

            <div className="card shadow-sm">
                <div className="card-header bg-white border-bottom-0 pb-0">
                    <form onSubmit={submitSearch} className="row g-2 align-items-end mb-3">
                        <div className="col-12 col-md-8">
                            <label htmlFor="search" className="form-label">Buscar en papelera</label>
                            <TextInput
                                id="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                className="w-100"
                                placeholder="Código, conductor o placa..."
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
                                    <th className="ps-3">Código</th>
                                    <th>Conductor</th>
                                    <th>Servicio</th>
                                    <th>Estado</th>
                                    <th className="text-end">Pedidos</th>
                                    <th>Eliminado</th>
                                    <th className="text-end pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                {viajes.data.length === 0 && (
                                    <tr>
                                        <td colSpan={7} className="text-center text-secondary py-5">
                                            <i className="bi bi-trash3 fs-3 d-block mb-2"></i>
                                            La papelera está vacía.
                                        </td>
                                    </tr>
                                )}

                                {viajes.data.map((viaje) => (
                                    <tr key={viaje.id}>
                                        <td className="ps-3 fw-semibold">{viaje.code}</td>
                                        <td>
                                            {viaje.conductor?.name ?? 'Sin conductor'}
                                            {viaje.conductor?.placa ? (
                                                <div className="small text-secondary">{viaje.conductor.placa}</div>
                                            ) : null}
                                        </td>
                                        <td>{SERVICE_TYPES[viaje.tipo_servicio] ?? viaje.tipo_servicio}</td>
                                        <td>{VIAJE_STATUSES[viaje.estado] ?? viaje.estado}</td>
                                        <td className="text-end">{viaje.pedidos_count ?? 0}</td>
                                        <td className="text-secondary small">
                                            {viaje.deleted_at ? new Date(viaje.deleted_at).toLocaleString('es-ES') : '—'}
                                        </td>
                                        <td>
                                            <div className="d-flex justify-content-end gap-2">
                                                {can('viajes.editar') && (
                                                    <SecondaryButton type="button" onClick={() => restoreViaje(viaje)}>
                                                        <i className="bi bi-arrow-counterclockwise me-1"></i>
                                                        Restaurar
                                                    </SecondaryButton>
                                                )}
                                                {can('viajes.eliminar') && (
                                                    <button type="button" className="btn btn-sm btn-outline-danger" onClick={() => forceDeleteViaje(viaje)}>
                                                        <i className="bi bi-x-octagon me-1"></i>
                                                        Eliminar permanentemente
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

                <div className="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span className="text-secondary small">
                        Mostrando {viajes.from ?? 0} a {viajes.to ?? 0} de {viajes.total} viajes
                    </span>
                    <Pagination links={viajes.links} />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
