<x-management-actions>
    <button type="button" class="dropdown-item edit-button">Edit</button>
    @if (!$user->hasAnyRole(['admin', 'super admin']))
        <button type="button" class="dropdown-item text-danger delete-button">Hapus</button>
    @endif
</x-management-actions>
