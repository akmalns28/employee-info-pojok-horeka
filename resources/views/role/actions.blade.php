<x-management-actions>
    <a class="dropdown-item" href="{{ route('role.edit', $role) }}">{{ $protected ? 'Lihat' : 'Edit' }}</a>
    @unless ($protected)
        <form action="{{ route('role.destroy', $role) }}" method="POST" data-confirm-delete>
            @csrf
            @method('DELETE')
            <button class="dropdown-item text-danger" type="submit">Hapus</button>
        </form>
    @endunless
</x-management-actions>
