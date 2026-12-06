export default function UserAvatar({
    user,
    large = false,
    className = 'bg-primary text-white',
}) {
    const classes = [
        'avatar-circle',
        large ? 'avatar-circle-lg' : '',
        className,
    ]
        .filter(Boolean)
        .join(' ');

    if (user?.foto_perfil_url) {
        return (
            <img
                src={user.foto_perfil_url}
                alt={`Foto de perfil de ${user.name ?? 'usuario'}`}
                className={classes}
            />
        );
    }

    return (
        <span className={classes}>
            {(user?.name ?? '?').charAt(0).toUpperCase()}
        </span>
    );
}
