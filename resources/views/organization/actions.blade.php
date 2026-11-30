<x-management-actions>
    <a class="dropdown-item" href="{{ route($resource.'.edit', $record->uuid) }}">Edit</a>
    <form action="{{ route($resource.'.destroy', $record->uuid) }}" method="POST" data-confirm-delete>
        @csrf
        @method('DELETE')
        <button class="dropdown-item text-danger" type="submit" @disabled($record->{$childCount})>Hapus</button>
    </form>
</x-management-actions>
