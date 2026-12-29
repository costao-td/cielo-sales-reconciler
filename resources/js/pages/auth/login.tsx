import { Form, Head, Link } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';
import { Button } from '@/components/costao/button';
import { FormField, PasswordField, TextInput } from '@/components/costao/field';
import { InlineAlert } from '@/components/costao/panel';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    return (
        <>
            <Head title="Entrar" />

            {status && <InlineAlert tone="ok">{status}</InlineAlert>}

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        {errors.email && (
                            <InlineAlert tone="danger">
                                <AlertCircle />
                                <span>{errors.email}</span>
                            </InlineAlert>
                        )}

                        <FormField label="E-mail" htmlFor="email">
                            <TextInput
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoFocus
                                autoComplete="username"
                            />
                        </FormField>

                        <FormField
                            label="Senha"
                            htmlFor="password"
                            error={errors.password}
                            aside={
                                canResetPassword && (
                                    <Link
                                        href={request()}
                                        className="text-[13px] font-semibold text-brand hover:underline"
                                    >
                                        Esqueceu a senha?
                                    </Link>
                                )
                            }
                        >
                            <PasswordField
                                id="password"
                                name="password"
                                required
                                autoComplete="current-password"
                            />
                        </FormField>

                        <label className="inline-flex cursor-pointer items-center gap-2.5 text-sm font-medium select-none">
                            <input
                                type="checkbox"
                                name="remember"
                                className="size-4.5 cursor-pointer accent-brand"
                            />
                            Manter conectado
                        </label>

                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            Entrar
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

Login.layout = {
    title: 'Entrar',
};
