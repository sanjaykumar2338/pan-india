<div class="mt-3 overflow-x-auto">
    <table class="w-full text-left text-sm">
        <thead><tr><th class="p-2">Detail</th><th class="p-2">Previous registered details</th><th class="p-2">Proposed details</th></tr></thead>
        <tbody>@foreach(['address' => 'Address', 'phone' => 'Shop phone', 'pincode' => 'Pincode'] as $field => $label)
            <tr class="border-t"><th class="p-2">{{ $label }}</th><td class="p-2">{{ $change->previous_details[$field] }}</td><td class="p-2">{{ $change->proposed_details[$field] }}</td></tr>
        @endforeach</tbody>
    </table>
</div>
<p class="mt-2 text-sm">Submitted {{ $change->created_at->format('d M Y H:i') }} · Status: <strong>{{ str_replace('_', ' ', $change->status) }}</strong></p>
@if($change->reviewed_at)<p class="text-sm">Reviewed {{ $change->reviewed_at->format('d M Y H:i') }}@if(isset($showReviewer) && $showReviewer) by {{ $change->reviewer?->name }}@endif</p>@endif
@if($change->completed_at)<p class="text-sm">Completed {{ $change->completed_at->format('d M Y H:i') }}</p>@endif
@if($change->review_note)<p class="mt-2 text-sm">Review / reconciliation note: {{ $change->review_note }}</p>@endif
@if($change->last_error)<p role="alert" class="mt-3 rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ $change->last_error }}</p>@endif
