<header class="page-header app-page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <nav aria-label="Breadcrumb">
                    <ol class="breadcrumb mb-1">
                        @if (Route::is('dashboard'))
                            <li class="breadcrumb-item active" aria-current="page">Beranda</li>
                        @else
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Beranda</a></li>
                        @endif
                        @hasSection('sub header')
                            @unless (Route::is('dashboard'))
                                <li class="breadcrumb-item active" aria-current="location">@yield('sub header')</li>
                            @endunless
                        @endif
                    </ol>
                </nav>
                <h2 class="page-title">@yield('header')</h2>
            </div>
            @hasSection('header actions')
                <div class="col-auto ms-auto"><div class="btn-list">@yield('header actions')</div></div>
            @endif
        </div>
    </div>
</header>
