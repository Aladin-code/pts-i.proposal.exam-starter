import type {
    Activity,
    Assignee,
    FieldErrors,
    LoginResponse,
    PaginatedProposals,
    Proposal,
    ProposalFilters,
    ProposalInput,
    TransitionInput,
    User,
} from './types';

const baseUrl = (
    import.meta.env.VITE_API_BASE_URL || 'http://127.0.0.1:8000/api/v1'
).replace(/\/+$/, '');
const tokenKey = 'proposal-review-token';

export function getToken(): string | null {
    return sessionStorage.getItem(tokenKey);
}

export function setToken(token: string | null): void {
    if (token) sessionStorage.setItem(tokenKey, token);
    else sessionStorage.removeItem(tokenKey);
}

export class ApiError extends Error {
    constructor(
        public status: number,
        message: string,
        public errors: FieldErrors = {},
    ) {
        super(message);
        this.name = 'ApiError';
    }
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
    const headers = new Headers(options.headers);
    headers.set('Accept', 'application/json');
    if (options.body) headers.set('Content-Type', 'application/json');
    const token = getToken();
    if (token) headers.set('Authorization', `Bearer ${token}`);

    const response = await fetch(`${baseUrl}${path}`, { ...options, headers });
    if (response.status === 204) return undefined as T;
    const data = await response.json().catch((error: unknown) => {
        if (wasAborted(error)) throw error;
        return null;
    });

    if (!response.ok) {
        if (response.status === 401 && token && token === getToken()) {
            setToken(null);
            window.dispatchEvent(new Event('session-expired'));
        }
        const messages: Record<number, string> = {
            403: 'You do not have permission to perform this action.',
            404: 'The requested item could not be found or is outside your access.',
        };
        let message =
            messages[response.status] ||
            data?.message ||
            'The request could not be completed.';
        if (response.status >= 500)
            message =
                'The server could not complete the request. Please try again.';
        throw new ApiError(response.status, message, data?.errors || {});
    }
    if (data === null)
        throw new ApiError(
            response.status,
            'The server returned an unreadable response.',
        );
    return data as T;
}

export function errorMessage(error: unknown): string {
    return error instanceof ApiError
        ? error.message
        : 'Unable to reach the server. Please try again.';
}

export function fieldErrors(error: unknown): FieldErrors {
    return error instanceof ApiError ? error.errors : {};
}

export function wasAborted(error: unknown): boolean {
    return error instanceof DOMException && error.name === 'AbortError';
}

export const api = {
    login(email: string, password: string): Promise<LoginResponse> {
        return request('/auth/login', {
            method: 'POST',
            body: JSON.stringify({ email, password }),
        });
    },
    me(): Promise<User> {
        return request('/auth/me');
    },
    logout(): Promise<void> {
        return request('/auth/logout', { method: 'POST' });
    },
    proposals(
        filters: ProposalFilters,
        signal?: AbortSignal,
    ): Promise<PaginatedProposals> {
        const query = new URLSearchParams();
        for (const [key, value] of Object.entries(filters)) {
            if (value !== undefined && value !== '')
                query.set(key, String(value));
        }
        return request(`/proposals?${query}`, { signal });
    },
    proposal(id: string | number, signal?: AbortSignal): Promise<Proposal> {
        return request(`/proposals/${encodeURIComponent(id)}`, { signal });
    },
    createProposal(input: ProposalInput): Promise<Proposal> {
        return request('/proposals', {
            method: 'POST',
            body: JSON.stringify(input),
        });
    },
    updateProposal(id: number, input: ProposalInput): Promise<Proposal> {
        return request(`/proposals/${id}`, {
            method: 'PATCH',
            body: JSON.stringify(input),
        });
    },
    deleteProposal(id: number): Promise<void> {
        return request(`/proposals/${id}`, { method: 'DELETE' });
    },
    transition(id: number, input: TransitionInput): Promise<Proposal> {
        return request(`/proposals/${id}/transitions`, {
            method: 'POST',
            body: JSON.stringify(input),
        });
    },
    assignees(signal?: AbortSignal): Promise<{ data: Assignee[] }> {
        return request('/assignees', { signal });
    },
    activities(
        id: string | number,
        signal?: AbortSignal,
    ): Promise<{ data: Activity[] }> {
        return request(`/proposals/${encodeURIComponent(id)}/activities`, {
            signal,
        });
    },
};
