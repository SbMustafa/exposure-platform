@props(['removal', 'action', 'label'])
<form method="POST" action="{{ route('removal.transition', $removal) }}">
    @csrf
    <input type="hidden" name="action" value="{{ $action }}">
    <button class="btn-secondary">{{ $label }}</button>
</form>
