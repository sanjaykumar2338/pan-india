@props(['icon'=>'inbox'])
<div class="empty-state"><span><x-icon :name="$icon"/></span><p>{{ $slot }}</p></div>
