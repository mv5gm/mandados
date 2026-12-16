import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

const ESTATUS_BADGES = {
    pendiente: 'text-bg-warning',
    aprobado: 'text-bg-success',
    rechazado: 'text-bg-danger',
    suspendido: 'text-bg-secondary',
};

const ESTATUS_LABELS = {
    pendiente: 'Pendiente',
    aprobado: 'Aprobado',
    rechazado: 'Rechazado',
    suspendido: 'Suspendido',
};

const DOC_ESTADO_BADGES = {
    pendiente: 'text-bg-warning',
    aprobado: 'text-bg-success',
    rechazado: 'text-bg-danger',
};

function formatDate(value) {
    return value ? new Date(value).toLocaleDateString('es-ES') : '—';
}

function iniciales(name) {
    return (name ?? '')
        .split(' ')
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
}

export default function Index({
    conductores,
    stats,
    filters,
    estatusOpciones = [],
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [estatus, setEstatus] = useState(filters.estatus ?? '');
    const [detalle, setDetalle] = useState(null);
    const [rechazo, setRechazo] = useState(null);
    const rechazoForm = useForm({ motivo: '' });

    const statCards = [
        {
            key: 'pendientes',
            label: 'Por aprobar',
            value: stats.pendientes,
            icon: 'bi-hourglass-split',
            color: 'warning',
        },
        {
            key: 'aprobados',
            label: 'Aprobados',
            value: stats.aprobados,
            icon: 'bi-check-circle',
            color: 'success',
        },
        {
            key: 'rechazados',
            label: 'Rechazados',
            value: stats.rechazados,
            icon: 'bi-x-circle',
            color: 'danger',
        },
        {
            key: 'total',
            label: 'Total de conductores',
            value: stats.total,
            icon: 'bi-person-badge',
            color: 'primary',
        },
    ];

    const submitSearch = (event) => {
        event.preventDefault();

        router.get(
            route('conductores.index'),
            { search, estatus },
            { preserveState: true, replace: true },
        );
    };

    const cambiarEstatus = (value) => {
        setEstatus(value);
        router.get(
            route('conductores.index'),
            { search, estatus: value },
            { preserveState: true, replace: true },
        );
    };

    const aprobar = (conductor) => {
        if (
            !window.confirm(
                `¿Aprobar la cuenta de ${conductor.user?.name ?? 'este conductor'}? Podrá iniciar sesión y usar la app.`,
            )
        ) {
            return;
        }

        router.post(
            route('conductores.aprobar', conductor.id),
            {},
            {
                preserveScroll: true,
                onSuccess: () => setDetalle(null),
            },
        );
    };

    const abrirRechazo = (conductor) => {
        rechazoForm.reset();
        rechazoForm.clearErrors();
        setRechazo(conductor);
    };

    const enviarRechazo = (event) => {
        event.preventDefault();

        rechazoForm.post(route('conductores.rechazar', rechazo.id), {
            preserveScroll: true,
            onSuccess: () => {
                setRechazo(null);
                setDetalle(null);
            },
        });
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 className="mb-1">Conductores</h3>
                        <p className="text-secondary mb-0">
                            Revisa los documentos y aprueba las cuentas de los
                            conductores registrados desde la app.
                        </p>
                    </div>
                    <nav aria-label="breadcrumb">
                        <ol className="breadcrumb mb-0">
                            <li className="breadcrumb-item">Inicio</li>
                            <li className="breadcrumb-item active">
                                Conductores
                            </li>
                        </ol>
                    </nav>
                </div>
            }
        >
            <Head title="Conductores" />

            <div className="row g-3 mb-3">
                {statCards.map((card) => (
                    <div className="col-12 col-sm-6 col-xl-3" key={card.key}>
                        <div className="small-box bg-white border shadow-sm h-100">
                            <div className="inner">
                                <h3 className="fs-2">{card.value}</h3>
                                <p className="text-secondary mb-1">
                                    {card.label}
                                </p>
                            </div>
                            <div className={`small-box-icon text-${card.color}`}>
                                <i className={`bi ${card.icon}`}></i>
                            </div>
                        </div>
                    </div>
                ))}
            </div>

            <div className="card border-0 shadow-sm mb-3">
                <div className="card-body">
                    <form
                        onSubmit={submitSearch}
                        className="row g-2 align-items-end"
                    >
                        <div className="col-12 col-md-6">
                            <InputLabel value="Buscar" />
                            <TextInput
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Nombre, correo, cédula o placa"
                            />
                        </div>
                        <div className="col-12 col-md-4">
                            <InputLabel value="Estatus" />
                            <select
                                className="form-select"
                                value={estatus}
                                onChange={(event) =>
                                    cambiarEstatus(event.target.value)
                                }
                            >
                                <option value="">Todos</option>
                                {estatusOpciones.map((opcion) => (
                                    <option
                                        key={opcion.value}
                                        value={opcion.value}
                                    >
                                        {opcion.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="col-12 col-md-2 d-grid">
                            <PrimaryButton type="submit">
                                <i className="bi bi-search me-1"></i>
                                Buscar
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </div>

            <div className="card border-0 shadow-sm">
                <div className="card-header bg-white d-flex justify-content-between align-items-center">
                    <span className="fw-semibold">Solicitudes de conductores</span>
                    <span className="badge text-bg-warning">
                        {stats.pendientes} pendientes
                    </span>
                </div>
                <div className="table-responsive">
                    <table className="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Conductor</th>
                                <th>Contacto</th>
                                <th>Vehículo</th>
                                <th>Registro</th>
                                <th>Estatus</th>
                                <th className="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            {conductores.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="text-center text-secondary py-4"
                                    >
                                        No hay conductores que coincidan con la
                                        búsqueda.
                                    </td>
                                </tr>
                            ) : (
                                conductores.data.map((conductor) => (
                                    <tr key={conductor.id}>
                                        <td>
                                            <div className="d-flex align-items-center gap-2">
                                                {conductor.user
                                                    ?.foto_perfil_url ? (
                                                    <img
                                                        src={
                                                            conductor.user
                                                                .foto_perfil_url
                                                        }
                                                        alt={conductor.user.name}
                                                        className="rounded-circle"
                                                        style={{
                                                            width: 38,
                                                            height: 38,
                                                            objectFit: 'cover',
                                                        }}
                                                    />
                                                ) : (
                                                    <span
                                                        className="rounded-circle bg-secondary-subtle text-secondary d-inline-flex align-items-center justify-content-center fw-semibold"
                                                        style={{
                                                            width: 38,
                                                            height: 38,
                                                        }}
                                                    >
                                                        {iniciales(
                                                            conductor.user?.name,
                                                        )}
                                                    </span>
                                                )}
                                                <div>
                                                    <div className="fw-semibold">
                                                        {conductor.user?.name ??
                                                            'Sin usuario'}
                                                    </div>
                                                    <div className="small text-secondary">
                                                        {conductor.user?.email}
                                                    </div>
                                                    <div className="small text-secondary">
                                                        C.I.{' '}
                                                        {conductor.user?.cedula ??
                                                            '—'}
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div>{conductor.user?.phone ?? '—'}</div>
                                        </td>
                                        <td>
                                            <div className="fw-semibold">
                                                {conductor.vehiculo.placa}
                                            </div>
                                            <div className="small text-secondary">
                                                {conductor.vehiculo.marca}{' '}
                                                {conductor.vehiculo.modelo}
                                            </div>
                                            <div className="small text-secondary">
                                                {conductor.vehiculo.color} ·{' '}
                                                {conductor.vehiculo.peso_maximo_kg}{' '}
                                                kg
                                            </div>
                                        </td>
                                        <td>{formatDate(conductor.created_at)}</td>
                                        <td>
                                            <span
                                                className={`badge ${
                                                    ESTATUS_BADGES[
                                                        conductor.estatus
                                                    ] ?? 'text-bg-secondary'
                                                }`}
                                            >
                                                {ESTATUS_LABELS[
                                                    conductor.estatus
                                                ] ?? conductor.estatus}
                                            </span>
                                            {conductor.aprobado_por && (
                                                <div className="small text-secondary mt-1">
                                                    Por{' '}
                                                    {conductor.aprobado_por}
                                                </div>
                                            )}
                                        </td>
                                        <td className="text-end table-actions">
                                            <button
                                                type="button"
                                                className="btn btn-outline-secondary btn-sm me-1"
                                                onClick={() =>
                                                    setDetalle(conductor)
                                                }
                                            >
                                                <i className="bi bi-eye me-1"></i>
                                                Ver
                                            </button>
                                            {conductor.estatus !==
                                                'aprobado' && (
                                                <button
                                                    type="button"
                                                    className="btn btn-success btn-sm me-1"
                                                    onClick={() =>
                                                        aprobar(conductor)
                                                    }
                                                >
                                                    <i className="bi bi-check2-circle me-1"></i>
                                                    Aprobar
                                                </button>
                                            )}
                                            {conductor.estatus !==
                                                'rechazado' && (
                                                <button
                                                    type="button"
                                                    className="btn btn-outline-danger btn-sm"
                                                    onClick={() =>
                                                        abrirRechazo(conductor)
                                                    }
                                                >
                                                    <i className="bi bi-x-circle me-1"></i>
                                                    Rechazar
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
                <div className="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span className="small text-secondary">
                        {conductores.total} conductores
                    </span>
                    <Pagination links={conductores.links} />
                </div>
            </div>

            <Modal
                show={Boolean(detalle)}
                onClose={() => setDetalle(null)}
                maxWidth="xl"
            >
                {detalle && (
                    <>
                        <div className="modal-header">
                            <div>
                                <h5 className="modal-title mb-1">
                                    {detalle.user?.name ?? 'Conductor'}
                                </h5>
                                <div className="small text-secondary">
                                    {detalle.user?.email} · C.I.{' '}
                                    {detalle.user?.cedula ?? '—'}
                                </div>
                            </div>
                            <button
                                type="button"
                                className="btn-close"
                                aria-label="Cerrar"
                                onClick={() => setDetalle(null)}
                            ></button>
                        </div>
                        <div className="modal-body">
                            <div className="row g-3">
                                <div className="col-12 col-lg-5">
                                    <h6 className="text-uppercase text-secondary small fw-bold">
                                        Datos personales
                                    </h6>
                                    <div className="d-flex flex-wrap gap-3 mb-3">
                                        {detalle.user?.foto_perfil_url && (
                                            <a
                                                href={detalle.user.foto_perfil_url}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <img
                                                    src={
                                                        detalle.user
                                                            .foto_perfil_url
                                                    }
                                                    alt="Selfie de perfil"
                                                    className="rounded border"
                                                    style={{
                                                        width: 110,
                                                        height: 110,
                                                        objectFit: 'cover',
                                                    }}
                                                />
                                            </a>
                                        )}
                                        {detalle.user?.cedula_foto_url && (
                                            <a
                                                href={
                                                    detalle.user.cedula_foto_url
                                                }
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <img
                                                    src={
                                                        detalle.user
                                                            .cedula_foto_url
                                                    }
                                                    alt="Foto de la cédula"
                                                    className="rounded border"
                                                    style={{
                                                        width: 110,
                                                        height: 110,
                                                        objectFit: 'cover',
                                                    }}
                                                />
                                            </a>
                                        )}
                                        {detalle.user?.firma_url && (
                                            <a
                                                href={detalle.user.firma_url}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <img
                                                    src={detalle.user.firma_url}
                                                    alt="Firma digital"
                                                    className="rounded border bg-white"
                                                    style={{
                                                        width: 110,
                                                        height: 110,
                                                        objectFit: 'contain',
                                                    }}
                                                />
                                            </a>
                                        )}
                                    </div>
                                    <dl className="row mb-0 small">
                                        <dt className="col-5">Teléfono</dt>
                                        <dd className="col-7">
                                            {detalle.user?.phone ?? '—'}
                                        </dd>
                                        <dt className="col-5">Estatus</dt>
                                        <dd className="col-7">
                                            <span
                                                className={`badge ${
                                                    ESTATUS_BADGES[
                                                        detalle.estatus
                                                    ] ?? 'text-bg-secondary'
                                                }`}
                                            >
                                                {ESTATUS_LABELS[detalle.estatus] ??
                                                    detalle.estatus}
                                            </span>
                                        </dd>
                                        <dt className="col-5">Registro</dt>
                                        <dd className="col-7">
                                            {formatDate(detalle.created_at)}
                                        </dd>
                                        <dt className="col-5">Aprobado el</dt>
                                        <dd className="col-7">
                                            {formatDate(detalle.aprobado_el)}
                                        </dd>
                                        {detalle.motivo_rechazo && (
                                            <>
                                                <dt className="col-5">
                                                    Motivo del rechazo
                                                </dt>
                                                <dd className="col-7 text-danger">
                                                    {detalle.motivo_rechazo}
                                                </dd>
                                            </>
                                        )}
                                    </dl>
                                </div>

                                <div className="col-12 col-lg-7">
                                    <h6 className="text-uppercase text-secondary small fw-bold">
                                        Vehículo
                                    </h6>
                                    <div className="row g-2 mb-3 small">
                                        <div className="col-6">
                                            <span className="text-secondary">
                                                Placa:
                                            </span>{' '}
                                            {detalle.vehiculo.placa}
                                        </div>
                                        <div className="col-6">
                                            <span className="text-secondary">
                                                Peso máximo:
                                            </span>{' '}
                                            {detalle.vehiculo.peso_maximo_kg} kg
                                        </div>
                                        <div className="col-6">
                                            <span className="text-secondary">
                                                Marca:
                                            </span>{' '}
                                            {detalle.vehiculo.marca ?? '—'}
                                        </div>
                                        <div className="col-6">
                                            <span className="text-secondary">
                                                Modelo:
                                            </span>{' '}
                                            {detalle.vehiculo.modelo ?? '—'}
                                        </div>
                                        <div className="col-6">
                                            <span className="text-secondary">
                                                Año:
                                            </span>{' '}
                                            {detalle.vehiculo.anio ?? '—'}
                                        </div>
                                        <div className="col-6">
                                            <span className="text-secondary">
                                                Color:
                                            </span>{' '}
                                            {detalle.vehiculo.color ?? '—'}
                                        </div>
                                    </div>

                                    <h6 className="text-uppercase text-secondary small fw-bold">
                                        Documentos
                                    </h6>
                                    {detalle.documentos.length === 0 ? (
                                        <p className="text-secondary small mb-0">
                                            Este conductor no tiene documentos
                                            cargados.
                                        </p>
                                    ) : (
                                        <div className="row g-2">
                                            {detalle.documentos.map(
                                                (documento) => (
                                                    <div
                                                        className="col-12 col-sm-6"
                                                        key={documento.id}
                                                    >
                                                        <a
                                                            href={
                                                                documento.url ??
                                                                '#'
                                                            }
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="d-block text-decoration-none border rounded p-2 h-100"
                                                        >
                                                            {documento.url ? (
                                                                <img
                                                                    src={
                                                                        documento.url
                                                                    }
                                                                    alt={
                                                                        documento.label
                                                                    }
                                                                    className="rounded mb-2 w-100"
                                                                    style={{
                                                                        height: 100,
                                                                        objectFit:
                                                                            'cover',
                                                                    }}
                                                                />
                                                            ) : (
                                                                <div className="text-secondary small mb-2">
                                                                    Sin archivo
                                                                </div>
                                                            )}
                                                            <div className="d-flex justify-content-between align-items-center gap-2">
                                                                <span className="small fw-semibold text-body">
                                                                    {
                                                                        documento.label
                                                                    }
                                                                </span>
                                                                <span
                                                                    className={`badge ${
                                                                        DOC_ESTADO_BADGES[
                                                                            documento
                                                                                .estado
                                                                        ] ??
                                                                        'text-bg-secondary'
                                                                    }`}
                                                                >
                                                                    {
                                                                        documento.estado
                                                                    }
                                                                </span>
                                                            </div>
                                                        </a>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>
                        <div className="modal-footer justify-content-between">
                            <SecondaryButton onClick={() => setDetalle(null)}>
                                Cerrar
                            </SecondaryButton>
                            <div className="d-flex gap-2">
                                {detalle.estatus !== 'rechazado' && (
                                    <button
                                        type="button"
                                        className="btn btn-outline-danger"
                                        onClick={() => abrirRechazo(detalle)}
                                    >
                                        Rechazar
                                    </button>
                                )}
                                {detalle.estatus !== 'aprobado' && (
                                    <button
                                        type="button"
                                        className="btn btn-success"
                                        onClick={() => aprobar(detalle)}
                                    >
                                        Aprobar cuenta
                                    </button>
                                )}
                            </div>
                        </div>
                    </>
                )}
            </Modal>

            <Modal
                show={Boolean(rechazo)}
                onClose={() => setRechazo(null)}
                maxWidth="md"
            >
                <form onSubmit={enviarRechazo}>
                    <div className="modal-header">
                        <h5 className="modal-title">
                            Rechazar conductor
                        </h5>
                        <button
                            type="button"
                            className="btn-close"
                            aria-label="Cerrar"
                            onClick={() => setRechazo(null)}
                        ></button>
                    </div>
                    <div className="modal-body">
                        <p className="text-secondary">
                            La cuenta de{' '}
                            <strong>{rechazo?.user?.name}</strong> quedará
                            suspendida y no podrá usar la app. Indica el motivo
                            para dejar constancia.
                        </p>
                        <InputLabel value="Motivo del rechazo" />
                        <textarea
                            className="form-control"
                            rows={4}
                            value={rechazoForm.data.motivo}
                            onChange={(event) =>
                                rechazoForm.setData(
                                    'motivo',
                                    event.target.value,
                                )
                            }
                            placeholder="Ej.: la licencia no es legible o está vencida."
                        />
                        <InputError
                            className="mt-2"
                            message={rechazoForm.errors.motivo}
                        />
                    </div>
                    <div className="modal-footer">
                        <SecondaryButton
                            onClick={() => setRechazo(null)}
                            disabled={rechazoForm.processing}
                        >
                            Cancelar
                        </SecondaryButton>
                        <button
                            type="submit"
                            className="btn btn-danger"
                            disabled={rechazoForm.processing}
                        >
                            {rechazoForm.processing
                                ? 'Guardando…'
                                : 'Rechazar cuenta'}
                        </button>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
