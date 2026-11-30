<x-management-actions>
    <a class="dropdown-item" href="{{ route('permissions.edit', $permission) }}">Edit</a>
    @if (!$permission->roles_count && !$permission->users_count)
        <form action="{{ route('permissions.destroy', $permission) }}" method="POST" data-confirm-delete>
            @csrf
            @method('DELETE')
            <button class="dropdown-item text-danger" type="submit">Hapus</button>
        </form>
    @endif
</x-management-actions>
