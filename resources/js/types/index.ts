export interface AuthUser {
    id: number;
    uuid: string;
    name: string;
    email: string;
    timezone: string;
    mfa_enabled: boolean;
    roles: string[];
    permissions: string[];
    has_global_scope: boolean;
    allowed_legal_entity_ids: number[] | null;
}

export interface PageProps {
    [key: string]: unknown;
    auth: {
        user: AuthUser | null;
    };
    flash: {
        success: string | null;
        error: string | null;
    };
}
