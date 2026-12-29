import { Form, Head } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';
import { Button } from '@/components/costao/button';
import { FormField, PasswordField, TextInput } from '@/components/costao/field';
import { InlineAlert } from '@/components/costao/panel';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';

/** Login com o usuário e a senha do AD, os mesmos do computador (R-60). */
export default function Login() {
    return (
        <>
            <Head title="Entrar" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        {errors.username && (
                            <InlineAlert tone="danger">
                                <AlertCircle />
                                <span>{errors.username}</span>
                            </InlineAlert>
                        )}

                        <FormField label="Usuário" htmlFor="username">
                            <TextInput
                                id="username"
                                name="username"
                                required
                                autoFocus
                                autoComplete="username"
                                autoCapitalize="none"
                                spellCheck={false}
                            />
                        </FormField>

                        <FormField
                            label="Senha"
                            htmlFor="password"
                            error={errors.password}
                        >
                            <PasswordField
                                id="password"
                                name="password"
                                required
                                autoComplete="current-password"
                            />
                        </FormField>

                        <p className="text-[13px] text-ink-muted">
                            Use o mesmo usuário e senha do computador.
                        </p>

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
