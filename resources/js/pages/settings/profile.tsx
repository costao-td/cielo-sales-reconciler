import { Head, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import { edit } from '@/routes/profile';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
};

const roleLabels: Record<Auth['user']['role'], string> = {
    faturamento: 'Faturamento',
    recepcao: 'Recepção',
    admin: 'Admin',
    user: 'Somente leitura',
};

/** Dados que vieram do AD no último login (R-62a). Não há o que editar aqui. */
export default function Profile() {
    const { auth } = usePage<PageProps>().props;
    const items = [
        { label: 'Nome', value: auth.user.name },
        { label: 'Usuário', value: auth.user.username ?? '—' },
        { label: 'E-mail', value: auth.user.email },
        { label: 'Perfil', value: roleLabels[auth.user.role] },
    ];

    return (
        <>
            <Head title="Perfil" />

            <h1 className="sr-only">Perfil</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Perfil"
                    description="Estes dados vêm do Active Directory a cada login. Para mudar algum, fale com a TI."
                />

                <dl className="grid gap-4">
                    {items.map((item) => (
                        <div key={item.label} className="grid gap-1">
                            <dt className="text-sm text-muted-foreground">
                                {item.label}
                            </dt>
                            <dd className="font-medium">{item.value}</dd>
                        </div>
                    ))}
                </dl>
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Perfil',
            href: edit(),
        },
    ],
};
