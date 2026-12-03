@props([
    'status' => null,
    'kind' => 'order',
])

@php
    $value = is_object($status) ? $status->value : (string) $status;
    $tone = match ($kind) {
        'payment' => match ($value) {
            'awaiting_confirmation', 'pending', 'partial' => 'warning',
            'confirmed', 'paid', 'completed' => 'success',
            'rejected', 'reversed', 'overdue', 'cancelled' => 'danger',
            default => 'neutral',
        },
        'balance' => (float) $value > 0 ? 'danger' : 'neutral',
        default => match ($value) {
            'new_request', 'under_review', 'accepted' => 'neutral',
            'confirmed' => 'success',
            'production', 'in_production', 'design_proof', 'design_and_proof' => 'brown',
            'needs_information', 'awaiting_approval', 'awaiting_customer', 'on_hold' => 'warning',
            'ready_for_collection', 'completed' => 'success',
            'cancelled' => 'danger',
            default => 'neutral',
        },
    };
@endphp

<span {{ $attributes->class(['crm-status-badge', "crm-status-badge--{$tone}"]) }}>{{ $slot->isEmpty() ? (is_object($status) && method_exists($status, 'label') ? $status->label() : ucfirst(str_replace('_', ' ', $value))) : $slot }}</span>
