@props(['value'])
@php
    $tone = match($value) {
        'active','registered','scheduled','completed','booked','delivered','connected','read_only_verified','collected','handed_over','resolved' => 'green',
        'pending','reserved','needs_reconciliation','cancellation_pending','disputed','not_registered','open' => 'amber',
        'in_progress','reattempt_requested' => 'blue',
        'failed','rejected','suspended','cancelled','returned' => 'red',
        default => 'slate',
    };
@endphp
<span class="status-badge {{ $tone }}">{{ ucfirst(str_replace('_',' ',$value ?? 'Unknown')) }}</span>
