import type { ProposalStatus, Role } from './types';

export const statusLabels: Record<ProposalStatus, string> = {
    draft: 'Draft',
    'division-review': 'Division review',
    'senior-officer-review': 'Senior officer review',
    assigned: 'Assigned',
    'in-house-review': 'In-house review',
    'returned-incomplete': 'Returned incomplete',
    resubmitted: 'Resubmitted',
    'recommended-for-approval': 'Recommended for approval',
    approved: 'Approved',
    disapproved: 'Disapproved',
};

export const roleLabels: Record<Role, string> = {
    proponent: 'Proponent',
    division_chief: 'Division Chief',
    senior_officer: 'Senior Officer',
    project_manager: 'Project Manager',
};

export function transitionLabel(
    from: ProposalStatus,
    to: ProposalStatus,
): string {
    if (to === 'division-review')
        return from === 'draft' ? 'Submit proposal' : 'Return to chief';
    if (to === 'in-house-review')
        return from === 'resubmitted' ? 'Resume review' : 'Start review';
    const labels: Partial<Record<ProposalStatus, string>> = {
        'senior-officer-review': 'Endorse proposal',
        assigned: 'Assign project manager',
        'returned-incomplete': 'Return incomplete',
        resubmitted: 'Resubmit proposal',
        'recommended-for-approval': 'Recommend approval',
        approved: 'Approve proposal',
        disapproved: 'Disapprove proposal',
    };
    return labels[to] || statusLabels[to];
}

export function formatDate(value: string | null): string {
    if (!value) return 'Not submitted';
    return new Intl.DateTimeFormat('en-PH', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}
