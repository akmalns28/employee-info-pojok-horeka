<div class="page-header d-print-none" aria-label="Page header">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">
                    {{ config('app.name') }}
                    @hasSection('sub header')
                        &middot; @yield('sub header')
                    @endif
                </div>
                <h2 class="page-title">@yield('header')</h2>
            </div>

            @hasSection('header actions')
                <div class="col-auto ms-auto d-print-none">
                    <div class="btn-list">@yield('header actions')</div>
                </div>
            @endif
        </div>
    </div>
</div>
