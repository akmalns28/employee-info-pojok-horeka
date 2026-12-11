<svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24" viewBox="0 0 24 24"
    fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($icon)
        @case('briefcase')
            <rect x="3" y="7" width="18" height="13" rx="2"/>
            <path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 13h18m-11 0v2h4v-2"/>
            @break
        @case('building')
            <path d="M3 21h18M5 21V5h10v16m0-12h4v12M9 9h2m-2 4h2m-2 4h2"/>
            @break
        @case('sitemap')
            <rect x="9" y="3" width="6" height="5" rx="1"/>
            <rect x="3" y="16" width="6" height="5" rx="1"/>
            <rect x="15" y="16" width="6" height="5" rx="1"/>
            <path d="M12 8v4m-6 4v-4h12v4"/>
            @break
        @case('mail')
            <rect x="3" y="5" width="18" height="14" rx="2"/>
            <path d="m3 7 9 6 9-6"/>
            @break
        @case('phone')
            <path d="m7 3 3 4-2 3a14 14 0 0 0 6 6l3-2 4 3v2a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2z"/>
            @break
        @case('user')
            <circle cx="12" cy="7" r="4"/>
            <path d="M4 21v-2a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v2"/>
            @break
        @case('map-pin')
            <path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0z"/>
            <circle cx="12" cy="10" r="2.5"/>
            @break
        @case('calendar')
            <rect x="3" y="5" width="18" height="16" rx="2"/>
            <path d="M8 3v4m8-4v4M3 10h18m-13 5h2m4 0h2"/>
            @break
        @case('home')
            <path d="m3 10 9-7 9 7m-16-1v12h5v-7h4v7h5V9"/>
            @break
        @case('check')
            <circle cx="12" cy="12" r="9"/>
            <path d="m8 12 3 3 5-6"/>
            @break
    @endswitch
</svg>
