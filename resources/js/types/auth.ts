export type User = {
    id: number;
    username: string | null; // login do AD (sAMAccountName)
    name: string;
    email: string;
    role: 'faturamento' | 'recepcao' | 'admin' | 'user';
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};
