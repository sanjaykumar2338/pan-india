<div class="sm:col-span-2 grid gap-4 sm:grid-cols-2" x-data="weightCalculator(@js(old('weight_grams', $input['weight_grams'] ?? '')), @js(old('weight_unit', $input['weight_unit'] ?? 'gm')), @js(old('length_cm', $input['length_cm'] ?? '')), @js(old('width_cm', $input['width_cm'] ?? '')), @js(old('height_cm', $input['height_cm'] ?? '')))">
    <label>Package weight<input class="field" type="number" :min="unit === 'kg' ? '0.001' : '1'" :step="unit === 'kg' ? '0.001' : '1'" name="weight_grams" x-model="weight" required></label>
    <label>Weight unit<select class="field" name="weight_unit" x-model="unit"><option value="gm">Grams (gm)</option><option value="kg">Kilograms (kg)</option></select></label>
    @foreach(['length_cm'=>'Length','width_cm'=>'Breadth','height_cm'=>'Height'] as $name=>$label)
    <label>{{ $label }} (cm)<input class="field" type="number" min="1" max="200" step="1" name="{{ $name }}" x-model="{{ $name }}" required></label>
    @endforeach
    <p class="sm:col-span-2 text-sm text-slate-700">Actual: <strong x-text="actual + ' gm'"></strong> · Volumetric: <strong x-text="volumetric + ' gm'"></strong> · Chargeable: <strong x-text="chargeable + ' gm'"></strong></p>
</div>
