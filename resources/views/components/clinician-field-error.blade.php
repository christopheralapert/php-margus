@props(['field', 'id' => null])

@error($field)
    <p id="{{ $id ?? str_replace('.', '-', $field).'-error' }}" class="mt-1 text-sm text-red-800">{{ $message }}</p>
@enderror
