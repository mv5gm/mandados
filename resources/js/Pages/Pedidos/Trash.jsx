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

export default function Trash({ orders, filters }) {
    const { auth } = usePage().props;
    const can = (permission) => auth.permissions.includes(permission);
    const [search, setSearch] = useState(filters.search ?? '');

    const submitSearch = (event) => {
        event.preventDefault();
        router.get(
            route('orders.trash'),
            { search },
            { preserveState: true, replace: true },
        );
    };

    const restoreOrder = (order) => {
        if (window.confirm(`¿Restaurar el pedido ${order.code}?`)) {
            router.post(route('orders.restore', order.id), {}, { preserveScroll: true });
        }
    };

    const forceDeleteOrder = (order) => {
        if (
            window.confirm(
                `¿Eliminar permanentemente el pedido ${order.code}? Esta acción no se puede deshacer.`,
            )
        ) {
            router.delete(route('orders.force-destroy', order.id), {
                preserveScroll: true,
            });
        }
    };

    const formatMoney = (value) =>
        Number(value ?? 0).toLocaleString('es-VE', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Papelera de pedidos</h3>
                        <p className="text-secondary mb-0">
                            Restaura pedidos borrados o elimínalos permanentemente.
                        </p>
                    </div>
                    <Link href={route('orders.index')} className="btn btn-outline-secondary">
                        <i className="bi bi-arrow-left me-2"></i>
                        Volver a pedidos
                    </Link>
                </div>
            }
        >
            <Head title="Papelera de pedidos" />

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
                                placeholder="Código, tracking, remitente..."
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
                                    <th>Cliente</th>
                                    <th>Servicio</th>
                                    <th>Estado</th>
                                    <th className="text-end">Total USD</th>
                                    <th>Eliminado</th>
                                    <th className="text-end pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                {orders.data.length === 0 && (
                                    <tr>
                                        <td colSpan={7} className="text-center text-secondary py-5">
                                            <i className="bi bi-trash3 fs-3 d-block mb-2"></i>
                                            La papelera está vacía.
                                        </td>
                                    </tr>
                                )}

                                {orders.data.map((order) => (
                                    <tr key={order.id}>
                                        <td className="ps-3">
                                            <div className="fw-semibold">{order.code}</div>
                                            <div className="small text-secondary">
                                                {order.tracking_mrw ?? 'Sin tracking'}
                                            </div>
                                        </td>
                                        <td>{order.cliente?.name ?? 'Sin cliente'}</td>
                                        <td>{SERVICE_TYPES[order.tipo_servicio] ?? order.tipo_servicio}</td>
                                        <td>{STATUSES[order.estado] ?? order.estado}</td>
                                        <td className="text-end">{formatMoney(order.total_usd)}</td>
                                        <td className="text-secondary small">
                                            {order.deleted_at
                                                ? new Date(order.deleted_at).toLocaleString('es-ES')
                                                : '—'}
                                        </td>
                                        <td>
                                            <div className="d-flex justify-content-end gap-2">
                                                {can('pedidos.editar') && (
                                                    <SecondaryButton
                                                        type="button"
                                                        onClick={() => restoreOrder(order)}
                                                        title="Restaurar"
                                                    >
                                                        <i className="bi bi-arrow-counterclockwise me-1"></i>
                                                        Restaurar
                                                    </SecondaryButton>
                                                )}
                                                {can('pedidos.eliminar') && (
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-danger"
                                                        onClick={() => forceDeleteOrder(order)}
                                                    >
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
                        Mostrando {orders.from ?? 0} a {orders.to ?? 0} de {orders.total} pedidos
                    </span>
                    <Pagination links={orders.links} />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
