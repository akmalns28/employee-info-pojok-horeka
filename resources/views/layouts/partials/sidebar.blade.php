<aside class="navbar navbar-vertical navbar-expand-lg app-sidebar" aria-label="Navigasi utama">
    <div class="container-fluid">
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#sidebar-menu"
            aria-controls="sidebar-menu" aria-expanded="false" aria-label="Buka navigasi">
            <span class="navbar-toggler-icon"></span>
        </button>
        <a class="navbar-brand navbar-brand-autodark app-brand" href="{{ route('home') }}">
            <img src="{{ asset('assets/static/icon/favicon.png') }}" alt="" width="28" height="28" class="rounded" aria-hidden="true">
            <span>{{ config('app.name') }}</span>
        </a>
        <div class="collapse navbar-collapse" id="sidebar-menu">
            <ul class="navbar-nav app-navigation">
                @can('dashboard.view')
                    <li @class(['nav-item', 'active' => Route::is('dashboard')])>
                        <a class="nav-link" href="{{ route('dashboard') }}" @if (Route::is('dashboard')) aria-current="page" @endif>
                            <svg class="icon me-2" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4m1.45-3.45 2.05-2.05M6.4 20a9 9 0 1 1 11.2 0z"/>
                            </svg>
                            Dashboard
                        </a>
                    </li>
                @endcan
                @can('karyawan.view')
                    <li @class(['nav-item', 'active' => Route::is('karyawan.*')])>
                        <a class="nav-link" href="{{ route('karyawan.index') }}" @if (Route::is('karyawan.*')) aria-current="page" @endif>
                            <svg class="icon me-2" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 13a3 3 0 1 0 0-6 3 3 0 0 0 0 6m0-10c7.2 0 9 1.8 9 9s-1.8 9-9 9-9-1.8-9-9 1.8-9 9-9m-6 17.05V20a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v.05"/>
                            </svg>
                            Karyawan
                        </a>
                    </li>
                @endcan
                @hasanyrole(['super admin', 'admin'])
                    <li class="app-navigation-heading text-secondary">Data Master</li>
                    @foreach ([
                        ['departemen.index', 'Departemen & Divisi', 'departemen.view', ['departemen.*', 'divisi.*']],
                        ['posisi.index', 'Posisi', 'posisi.view', ['posisi.*']],
                        ['user.index', 'User', 'user.view', ['user.*']],
                        ['role.index', 'Role & Permission', 'role.view', ['role.*', 'permissions.*']],
                    ] as [$destination, $label, $ability, $routes])
                        @can($ability)
                            <li @class(['nav-item', 'active' => Route::is(...$routes)])>
                                <a class="nav-link" href="{{ route($destination) }}" @if (Route::is(...$routes)) aria-current="page" @endif>
                                    {{ $label }}
                                </a>
                            </li>
                        @endcan
                    @endforeach
                @endhasanyrole
                <li class="nav-item app-navigation-exit">
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="nav-link btn btn-link text-danger w-100">
                            <svg class="icon me-2" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M14 8V6a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h5a2 2 0 0 0 2-2v-2m-5-4h12l-3-3m0 6 3-3"/>
                            </svg>
                            Keluar
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</aside>
