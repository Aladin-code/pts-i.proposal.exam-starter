<script setup lang="ts">
import type { ProposalStatus } from '../types';
import { statusLabels } from '../display';

defineProps<{ status: ProposalStatus }>();
</script>

<template>
    <span
        class="status-badge"
        :class="{
            'status-final': status === 'approved',
            'status-returned':
                status === 'returned-incomplete' || status === 'disapproved',
        }"
    >
        {{ statusLabels[status] }}
    </span>
</template>
