@props(['name'=>'password', 'label'=>'Password', 'new'=>false, 'minlength'=>12, 'id'=>null])
<div x-data="{visible:false}">
    <label class="label" for="{{ $id ?? $name }}">{{ $label }}</label>
    <div class="password-field"><input id="{{ $id ?? $name }}" class="field" type="password" :type="visible?'text':'password'" name="{{ $name }}" autocomplete="{{ $new?'new-password':'current-password' }}" @if($new) minlength="{{ $minlength }}" @endif required>
        <button type="button" @click="visible=!visible" :aria-label="visible?'Hide {{ strtolower($label) }}':'Show {{ strtolower($label) }}'" :aria-pressed="visible"><span x-show="!visible"><x-icon name="eye"/></span><span x-cloak x-show="visible"><x-icon name="eye-off"/></span></button>
    </div>
</div>
