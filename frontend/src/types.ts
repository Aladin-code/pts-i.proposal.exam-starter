export const statuses = [
    'draft',
    'division-review',
    'senior-officer-review',
    'assigned',
    'in-house-review',
    'returned-incomplete',
    'resubmitted',
    'recommended-for-approval',
    'approved',
    'disapproved',
] as const;

export type ProposalStatus = (typeof statuses)[number];
export const grantTypes = [
    'policy',
    'ips',
    'iptm',
    'rdmd',
    'philhealth',
] as const;
export type GrantType = (typeof grantTypes)[number];
export type Role =
    'proponent' | 'division_chief' | 'senior_officer' | 'project_manager';
export type Division = 'RICUD' | 'RDMD';
export type FieldErrors = Record<string, string[]>;

export interface User {
    id: number;
    name: string;
    email: string;
    role: Role;
    division: Division;
}

export interface Proposal {
    id: number;
    title: string;
    description: string;
    grant_type: GrantType;
    division: Division;
    status: ProposalStatus;
    proponent_id: number;
    assigned_senior_officer_id: number | null;
    assigned_project_manager_id: number | null;
    submitted_at: string | null;
    created_at: string;
    updated_at: string;
    allowed_transitions: ProposalStatus[];
}

export interface ProposalInput {
    title: string;
    description: string;
    grant_type: GrantType;
}

export interface ProposalFilters {
    status?: ProposalStatus;
    grant_type?: GrantType;
    q?: string;
    page: number;
    per_page: number;
}

export interface PaginatedProposals {
    data: Proposal[];
    links: {
        first: string;
        last: string;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
}

export interface Assignee {
    id: number;
    name: string;
    role: Role;
    division: Division;
}

export interface Activity {
    id: number;
    actor: Pick<User, 'id' | 'name' | 'role'>;
    from_status: ProposalStatus;
    to_status: ProposalStatus;
    comment: string | null;
    created_at: string;
}

export interface TransitionInput {
    to: ProposalStatus;
    comment?: string;
    senior_officer_id?: number;
    project_manager_id?: number;
}

export interface LoginResponse {
    token: string;
    token_type: string;
    user: User;
}
