@php
    $selection = $choices->firstWhere('id', $selectedId);
    if (!$selection && !$manualOrigin) { $selection = $choices->first(); }
    $pickupOptions = $choices->map(fn ($item) => ['id' => $item->id, 'address' => $item->address, 'city' => $item->city, 'state' => $item->state, 'pincode' => $item->pincode])->values();
@endphp
<div class="sm:col-span-2" x-data="{ selected: @js((string) ($selection?->id ?? '')), locations: @js($pickupOptions), get pickup() { return this.locations.find(item => String(item.id) === this.selected); } }">
<label>Pickup location<select class="field" name="pickup_location_id" x-model="selected" @if(!$manualOrigin) required @endif @change="if (pickup) { const origin = $el.form.querySelector('[name=origin]'); if (origin) origin.value = pickup.pincode; }">
@if($manualOrigin)<option value="">Enter origin pincode manually</option>@elseif($choices->isEmpty())<option value="">No registered pickup available for booking</option>@endif
@foreach($choices as $item)<option value="{{ $item->id }}" @selected($selection?->id === $item->id)>{{ $item->display_name }} &middot; {{ $item->pincode }} &middot; {{ $item->registration_label }}</option>@endforeach
</select></label>
<p class="mt-2 text-sm text-slate-600" x-show="pickup" x-text="pickup ? 'Pickup address: ' + [pickup.address, pickup.city, pickup.state].filter(Boolean).join(', ') + ' | Origin pincode: ' + pickup.pincode : ''">@if($selection)Pickup address: {{ $selection->address }}, {{ $selection->city }}, {{ $selection->state }} &middot; Origin pincode: {{ $selection->pincode }}@endif</p>
@error('pickup_location_id')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
</div>
