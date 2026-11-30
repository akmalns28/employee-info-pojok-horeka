@foreach (['success', 'error', 'warning'] as $notice)
    @if (session($notice))
        <div class="alert alert-{{ $notice === 'error' ? 'danger' : $notice }}" role="alert">{{ session($notice) }}</div>
    @endif
@endforeach

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
