export type User = {
    id: number;
    name: string;
    email: string;
    nik?: string | null;
    jabatan?: string | null;
    departemen?: string | null;
    site?: string | null;
    is_admin?: boolean;
    /** Admin permission keys, e.g. safety.laporan-bahaya.manage (see config/admin-features.php). */
    permissions?: string[];
    avatar?: string;
    avatar_url?: string | null;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};

/* @chisel-passkeys */
export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};
/* @end-chisel-passkeys */

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
