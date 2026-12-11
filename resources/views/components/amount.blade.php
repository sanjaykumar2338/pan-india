@props(['name','label','value'=>null,'unit'=>'₹','min'=>'0','max'=>null,'optional'=>false])
<label class="amount-field"><span class="label">{{ $label }}</span>
    <span class="amount-wrap"><span>{{ $unit }}</span><input class="field" type="number" name="{{ $name }}" inputmode="decimal" step="0.01" min="{{ $min }}"
        @if($max !== null) max="{{ $max }}" @endif value="{{ old($name,\App\Http\Support\DisplayAmount::format($value)) }}" @required(!$optional)></span>
</label>
