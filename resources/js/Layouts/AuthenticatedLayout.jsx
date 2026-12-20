import UserAvatar from '@/Components/UserAvatar';
import { initialize as initializeAdminLte } from '../../../vendor/almasaeed2010/adminlte/dist/js/adminlte.esm.js';
import { Link, usePage } from '@inertiajs/react';
import { useEffect } from 'react';

export default function AuthenticatedLayout({ header, children }) {
    const { auth, flash } = usePage().props;
    const user = auth.user;
    const can = (permission) => auth.permissions.includes(permission);
    const isAdmin = () => auth.roles.includes('admin');
    const isActive = (pattern) => route().current(pattern);

    useEffect(() => {
        initializeAdminLte();
    }, []);

    return (
        <div className="app-wrapper">
            <nav className="app-header navbar navbar-expand bg-body">
                <div className="container-fluid">
                    <ul className="navbar-nav">
                        <li className="nav-item">
                            <a
                                className="nav-link"
                                data-lte-toggle="sidebar"
                                href="#"
                                role="button"
                                aria-label="Alternar menú lateral"
                            >
                                <i className="bi bi-list fs-4"></i>
                            </a>
                        </li>
                        <li className="nav-item d-none d-md-block">
                            <span className="nav-link text-secondary">
                                Panel de administración
                            </span>
                        </li>
                    </ul>

                    <ul className="navbar-nav ms-auto">
                        <li className="nav-item dropdown">
                            <a
                                className="nav-link dropdown-toggle d-flex align-items-center gap-2"
                                href="#"
                                role="button"
                                data-bs-toggle="dropdown"
                                aria-expanded="false"
                            >
                                <UserAvatar user={user} />
                                <span className="d-none d-lg-inline fw-medium">
                                    {user.name}
                                </span>
                            </a>
                            <ul className="dropdown-menu dropdown-menu-end shadow">
                                <li className="px-3 py-2">
                                    <div className="fw-semibold">
                                        {user.name}
                                    </div>
                                    <div className="small text-secondary">
                                        {user.email}
                                    </div>
                                    <div className="small text-secondary text-capitalize">
                                        {auth.roles.length > 0
                                            ? auth.roles.join(', ')
                                            : 'Sin rol'}
                                    </div>
                                </li>
                                <li>
                                    <hr className="dropdown-divider" />
                                </li>
                                <li>
                                    <Link
                                        href={route('profile.edit')}
                                        className="dropdown-item"
                                    >
                                        <i className="bi bi-person me-2"></i>
                                        Mi perfil
                                    </Link>
                                </li>
                                <li>
                                    <Link
                                        href={route('logout')}
                                        method="post"
                                        as="button"
                                        className="dropdown-item text-danger"
                                    >
                                        <i className="bi bi-box-arrow-right me-2"></i>
                                        Cerrar sesión
                                    </Link>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </div>
            </nav>

            <aside
                className="app-sidebar bg-body-secondary shadow"
                data-bs-theme="dark"
            >
                <div className="sidebar-brand">
                    <Link
                        href={route('dashboard')}
                        className="brand-link text-decoration-none"
                    >
                        <span className="brand-logo-chip">
                            <img
                                src="/img/logo/logo-pequenio.png"
                                alt="Mandados Paria"
                            />
                        </span>
                        <span className="brand-text fw-light">Mandados</span>
                    </Link>
                </div>

                <div className="sidebar-wrapper">
                    <nav className="mt-2" aria-label="Navegación principal">
                        <ul
                            className="nav sidebar-menu flex-column"
                            data-lte-toggle="treeview"
                            data-accordion="false"
                            id="navigation"
                        >
                            <li className="nav-header">PRINCIPAL</li>

                            <li className="nav-item">
                                <Link
                                    href={route('dashboard')}
                                    className={`nav-link ${
                                        isActive('dashboard') ? 'active' : ''
                                    }`}
                                >
                                    <i className="nav-icon bi bi-speedometer2"></i>
                                    <p>Dashboard</p>
                                </Link>
                            </li>

                            {can('pedidos.ver') && (
                                <li className="nav-item">
                                    <Link
                                        href={route('orders.index')}
                                        className={`nav-link ${
                                            isActive('orders.*') ? 'active' : ''
                                        }`}
                                    >
                                        <i className="nav-icon bi bi-box-seam"></i>
                                        <p>Pedidos</p>
                                    </Link>
                                </li>
                            )}

                            {can('viajes.ver') && (
                                <li className="nav-item">
                                    <Link
                                        href={route('viajes.index')}
                                        className={`nav-link ${
                                            isActive('viajes.*') ? 'active' : ''
                                        }`}
                                    >
                                        <i className="nav-icon bi bi-truck"></i>
                                        <p>Viajes</p>
                                    </Link>
                                </li>
                            )}

                            {can('ingresos.ver') && (
                                <li className="nav-item">
                                    <Link
                                        href={route('ingresos.index')}
                                        className={`nav-link ${
                                            isActive('ingresos.*')
                                                ? 'active'
                                                : ''
                                        }`}
                                    >
                                        <i className="nav-icon bi bi-cash-coin"></i>
                                        <p>Ingresos</p>
                                    </Link>
                                </li>
                            )}

                            {can('otros_ingresos.ver') && (
                                <li className="nav-item">
                                    <Link
                                        href={route('otros-ingresos.index')}
                                        className={`nav-link ${
                                            isActive('otros-ingresos.*')
                                                ? 'active'
                                                : ''
                                        }`}
                                    >
                                        <i className="nav-icon bi bi-wallet2"></i>
                                        <p>Otros ingresos</p>
                                    </Link>
                                </li>
                            )}

                            {can('gastos.ver') && (
                                <li className="nav-item">
                                    <Link
                                        href={route('gastos.index')}
                                        className={`nav-link ${
                                            isActive('gastos.*') ? 'active' : ''
                                        }`}
                                    >
                                        <i className="nav-icon bi bi-receipt"></i>
                                        <p>Gastos</p>
                                    </Link>
                                </li>
                            )}

                            {can('conductores.ver') && (
                                <li className="nav-item">
                                    <Link
                                        href={route('conductores.index')}
                                        className={`nav-link ${
                                            isActive('conductores.*')
                                                ? 'active'
                                                : ''
                                        }`}
                                    >
                                        <i className="nav-icon bi bi-person-badge"></i>
                                        <p>Conductores</p>
                                    </Link>
                                </li>
                            )}

                            {can('usuarios.ver') && (
                                <li className="nav-item">
                                    <Link
                                        href={route('users.index')}
                                        className={`nav-link ${
                                            isActive('users.*') ? 'active' : ''
                                        }`}
                                    >
                                        <i className="nav-icon bi bi-people"></i>
                                        <p>Usuarios</p>
                                    </Link>
                                </li>
                            )}

                            {(can('roles.ver') ||
                                can('tasas_cambio.ver') ||
                                isAdmin()) && (
                                <li
                                    className={`nav-item ${
                                        isActive('roles.*') ||
                                        isActive('tasas-cambio.*') ||
                                        isActive('metodos-pago.*')
                                            ? 'menu-open'
                                            : ''
                                    }`}
                                >
                                    <a
                                        href="#"
                                        className={`nav-link ${
                                            isActive('roles.*') ||
                                            isActive('tasas-cambio.*') ||
                                            isActive('metodos-pago.*')
                                                ? 'active'
                                                : ''
                                        }`}
                                    >
                                        <i className="nav-icon bi bi-gear"></i>
                                        <p>
                                            Configuración
                                            <i className="nav-arrow bi bi-chevron-right"></i>
                                        </p>
                                    </a>
                                    <ul className="nav nav-treeview">
                                        {(can('roles.ver') || isAdmin()) && (
                                            <li className="nav-item">
                                                <Link
                                                    href={route('roles.index')}
                                                    className={`nav-link ${
                                                        isActive('roles.*')
                                                            ? 'active'
                                                            : ''
                                                    }`}
                                                >
                                                    <i className="nav-icon bi bi-shield-check"></i>
                                                    <p>Roles y permisos</p>
                                                </Link>
                                            </li>
                                        )}
                                        {(can('tasas_cambio.ver') ||
                                            isAdmin()) && (
                                            <li className="nav-item">
                                                <Link
                                                    href={route(
                                                        'tasas-cambio.index',
                                                    )}
                                                    className={`nav-link ${
                                                        isActive(
                                                            'tasas-cambio.*',
                                                        )
                                                            ? 'active'
                                                            : ''
                                                    }`}
                                                >
                                                    <i className="nav-icon bi bi-currency-exchange"></i>
                                                    <p>Tasas de cambio</p>
                                                </Link>
                                            </li>
                                        )}
                                        {isAdmin() && (
                                            <li className="nav-item">
                                                <Link
                                                    href={route(
                                                        'metodos-pago.index',
                                                    )}
                                                    className={`nav-link ${
                                                        isActive(
                                                            'metodos-pago.*',
                                                        )
                                                            ? 'active'
                                                            : ''
                                                    }`}
                                                >
                                                    <i className="nav-icon bi bi-credit-card-2-front"></i>
                                                    <p>Métodos de pago</p>
                                                </Link>
                                            </li>
                                        )}
                                    </ul>
                                </li>
                            )}

                        </ul>
                    </nav>
                </div>
            </aside>

            <main className="app-main">
                {header && (
                    <div className="app-content-header">
                        <div className="container-fluid">{header}</div>
                    </div>
                )}

                <div className="app-content">
                    <div className="container-fluid">
                        {flash?.success && (
                            <div
                                className="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2"
                                role="alert"
                            >
                                <i className="bi bi-check-circle-fill"></i>
                                <span>{flash.success}</span>
                            </div>
                        )}

                        {children}
                    </div>
                </div>
            </main>

            <footer className="app-footer">
                <div className="float-end d-none d-sm-inline">
                    Laravel 13 + React
                </div>
                <strong>
                    © {new Date().getFullYear()} Mandados.
                </strong>{' '}
                Todos los derechos reservados.
            </footer>
        </div>
    );
}
