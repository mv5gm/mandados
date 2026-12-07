import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, usePage } from '@inertiajs/react';

export default function Dashboard({ finanzas, roles, permissionsCount }) {
    const { auth } = usePage().props;

    const formatMoney = (value) => {
        if (value === null || value === undefined || value === '') {
            return '—';
        }

        return `$${Number(value).toLocaleString('es-VE', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })}`;
    };

    const formatDate = (value) =>
        value ? new Date(`${value}T00:00:00`).toLocaleDateString('es-ES') : '—';

    const totales = finanzas?.totales;

    const statCards = totales
        ? [
              {
                  key: 'ingresos',
                  label: 'Ingresos por pedidos',
                  value: formatMoney(totales.ingresos),
                  icon: 'bi-cash-stack',
                  color: 'success',
                  detail: `Hoy ${formatMoney(totales.ingresos_hoy)} · Mes ${formatMoney(totales.ingresos_mes)}`,
              },
              {
                  key: 'gastos',
                  label: 'Gastos totales',
                  value: formatMoney(totales.gastos),
                  icon: 'bi-receipt-cutoff',
                  color: 'danger',
                  detail: `Hoy ${formatMoney(totales.gastos_hoy)} · Mes ${formatMoney(totales.gastos_mes)}`,
              },
              {
                  key: 'ganancia',
                  label: 'Ganancia (ingresos - gastos)',
                  value: formatMoney(totales.ganancia),
                  icon: 'bi-graph-up-arrow',
                  color: totales.ganancia >= 0 ? 'success' : 'danger',
                  detail: `Hoy ${formatMoney(totales.ganancia_hoy)} · Mes ${formatMoney(totales.ganancia_mes)}`,
              },
              {
                  key: 'otros_ingresos',
                  label: 'Otros ingresos (aparte)',
                  value: formatMoney(totales.otros_ingresos),
                  icon: 'bi-wallet2',
                  color: 'info',
                  detail: `Hoy ${formatMoney(totales.otros_ingresos_hoy)} · Mes ${formatMoney(totales.otros_ingresos_mes)}`,
              },
          ]
        : [];

    const profitClass = (value) =>
        Number(value) >= 0 ? 'text-success' : 'text-danger';

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Dashboard</h3>
                        <p className="text-secondary mb-0">
                            Ingresos, gastos y ganancias del negocio.
                        </p>
                    </div>
                    <nav aria-label="breadcrumb">
                        <ol className="breadcrumb mb-0">
                            <li className="breadcrumb-item active">
                                Inicio
                            </li>
                        </ol>
                    </nav>
                </div>
            }
        >
            <Head title="Dashboard" />

            <div className="row g-3 mb-3">
                <div className="col-12">
                    <div className="card border-0 text-bg-primary overflow-hidden">
                        <div className="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div>
                                <h4 className="mb-1 fw-semibold">
                                    ¡Hola, {auth.user.name}!
                                </h4>
                                <p className="mb-0 opacity-75">
                                    {finanzas
                                        ? 'Este es el resumen financiero de tu operación.'
                                        : 'Has iniciado sesión correctamente en el panel de administración.'}
                                </p>
                            </div>
                            <div className="d-flex flex-wrap gap-2">
                                {roles.length === 0 ? (
                                    <span className="badge text-bg-light">
                                        Sin rol asignado
                                    </span>
                                ) : (
                                    roles.map((role) => (
                                        <span
                                            key={role}
                                            className="badge text-bg-light text-capitalize"
                                        >
                                            {role}
                                        </span>
                                    ))
                                )}
                                <span className="badge text-bg-light">
                                    {permissionsCount} permisos
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {finanzas ? (
                <>
                    <div className="alert alert-light border mb-3" role="alert">
                        <strong>Nota:</strong> “Otros ingresos” no se incluyen en la ganancia; se muestran por separado.
                    </div>

                    <div className="row g-3 mb-3">
                        {statCards.map((card) => (
                            <div
                                className="col-12 col-md-6 col-xl-3"
                                key={card.key}
                            >
                                <div className="small-box bg-white border shadow-sm h-100">
                                    <div className="inner">
                                        <h3 className="fs-2">{card.value}</h3>
                                        <p className="text-secondary mb-1">
                                            {card.label}
                                        </p>
                                        <div className="small text-secondary">
                                            {card.detail}
                                        </div>
                                    </div>
                                    <div className={`icon text-${card.color}`}>
                                        <i
                                            className={`bi bi-${card.icon}`}
                                        ></i>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>

                    <div className="row g-3 mb-3">
                        <div className="col-12 col-lg-7">
                            <div className="card h-100 shadow-sm">
                                <div className="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <h5 className="card-title mb-0">
                                        Resumen por mes
                                    </h5>
                                    <span className="badge text-bg-light border">
                                        Últimos 12 meses
                                    </span>
                                </div>
                                <div className="table-responsive">
                                    <table className="table table-hover align-middle mb-0">
                                        <thead className="table-light">
                                            <tr>
                                                <th className="ps-3">Mes</th>
                                                <th className="text-end">
                                                    Ingresos
                                                </th>
                                                <th className="text-end">
                                                    Gastos
                                                </th>
                                                <th className="text-end pe-3">
                                                    Ganancia
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {[...finanzas.meses]
                                                .reverse()
                                                .map((mes) => (
                                                    <tr key={mes.clave}>
                                                        <td className="ps-3">
                                                            {mes.label}
                                                        </td>
                                                        <td className="text-end text-success text-nowrap">
                                                            {formatMoney(
                                                                mes.ingresos,
                                                            )}
                                                        </td>
                                                        <td className="text-end text-danger text-nowrap">
                                                            {formatMoney(
                                                                mes.gastos,
                                                            )}
                                                        </td>
                                                        <td
                                                            className={`text-end pe-3 fw-semibold text-nowrap ${profitClass(
                                                                mes.ganancia,
                                                            )}`}
                                                        >
                                                            {formatMoney(
                                                                mes.ganancia,
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div className="col-12 col-lg-5">
                            <div className="card h-100 shadow-sm">
                                <div className="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <h5 className="card-title mb-0">
                                        Resumen por día
                                    </h5>
                                    <span className="badge text-bg-light border">
                                        Últimos 30 días
                                    </span>
                                </div>
                                <div
                                    className="table-responsive"
                                    style={{
                                        maxHeight: '420px',
                                        overflowY: 'auto',
                                    }}
                                >
                                    <table className="table table-sm table-hover align-middle mb-0">
                                        <thead className="table-light sticky-top">
                                            <tr>
                                                <th className="ps-3">Día</th>
                                                <th className="text-end">
                                                    Ingresos
                                                </th>
                                                <th className="text-end">
                                                    Gastos
                                                </th>
                                                <th className="text-end pe-3">
                                                    Ganancia
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {[...finanzas.dias]
                                                .reverse()
                                                .map((dia) => (
                                                    <tr key={dia.fecha}>
                                                        <td className="ps-3 text-nowrap">
                                                            {formatDate(
                                                                dia.fecha,
                                                            )}
                                                        </td>
                                                        <td className="text-end text-success text-nowrap">
                                                            {formatMoney(
                                                                dia.ingresos,
                                                            )}
                                                        </td>
                                                        <td className="text-end text-danger text-nowrap">
                                                            {formatMoney(
                                                                dia.gastos,
                                                            )}
                                                        </td>
                                                        <td
                                                            className={`text-end pe-3 fw-semibold text-nowrap ${profitClass(
                                                                dia.ganancia,
                                                            )}`}
                                                        >
                                                            {formatMoney(
                                                                dia.ganancia,
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div className="card shadow-sm">
                        <div className="card-header bg-white">
                            <h5 className="card-title mb-0">
                                Accesos rápidos
                            </h5>
                        </div>
                        <div className="card-body d-flex flex-wrap gap-2">
                            <Link
                                href={route('ingresos.index')}
                                className="btn btn-outline-success"
                            >
                                <i className="bi bi-cash-coin me-2"></i>
                                Ingresos de pedidos
                            </Link>
                            <Link
                                href={route('otros-ingresos.index')}
                                className="btn btn-outline-info"
                            >
                                <i className="bi bi-wallet2 me-2"></i>
                                Otros ingresos
                            </Link>
                            <Link
                                href={route('gastos.index')}
                                className="btn btn-outline-danger"
                            >
                                <i className="bi bi-receipt me-2"></i>
                                Gestionar gastos
                            </Link>
                            <Link
                                href={route('orders.index')}
                                className="btn btn-outline-primary"
                            >
                                <i className="bi bi-box-seam me-2"></i>
                                Pedidos
                            </Link>
                            <Link
                                href={route('viajes.index')}
                                className="btn btn-outline-secondary"
                            >
                                <i className="bi bi-truck me-2"></i>
                                Viajes
                            </Link>
                        </div>
                    </div>
                </>
            ) : (
                <div className="card shadow-sm">
                    <div className="card-body">
                        <h5 className="card-title">Tu cuenta</h5>
                        <p className="text-secondary mb-3">
                            El resumen financiero está disponible para el rol
                            administrador.
                        </p>
                        <dl className="row mb-0">
                            <dt className="col-sm-3">Nombre</dt>
                            <dd className="col-sm-9">{auth.user.name}</dd>
                            <dt className="col-sm-3">Correo</dt>
                            <dd className="col-sm-9">{auth.user.email}</dd>
                            <dt className="col-sm-3">Roles</dt>
                            <dd className="col-sm-9 text-capitalize">
                                {roles.length > 0
                                    ? roles.join(', ')
                                    : 'Sin rol'}
                            </dd>
                        </dl>
                    </div>
                </div>
            )}
        </AuthenticatedLayout>
    );
}
