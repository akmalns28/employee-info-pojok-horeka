@php
    $fields = [
        'department' => ['Departemen', 'building'],
        'division' => ['Divisi', 'sitemap'],
    ];

    if (isset($card['nip'])) {
        $fields += [
            'email' => ['Email', 'mail'],
            'phone' => ['No HP', 'phone'],
            'gender' => ['Jenis Kelamin', 'user'],
            'birthplace' => ['Tempat Lahir', 'map-pin'],
            'birthdate' => ['Tanggal Lahir', 'calendar'],
            'address' => ['Alamat', 'home'],
        ];
    }

    $fields['active'] = ['Status Karyawan', 'check'];
@endphp

<article id="print-area" class="card employee-id-card"
    @isset($pdfFilename) data-pdf-filename="{{ $pdfFilename }}" @endisset>
    <div class="employee-id-card-profile">
        <div class="employee-id-card-photo" style="background-image: url('{{ $card['photo'] }}')"
            role="img" aria-label="Foto {{ $card['name'] }}"></div>
        @isset($card['nip'])
            <div class="badge employee-id-card-number mb-2">NIP {{ $card['nip'] }}</div>
        @endisset
        <h1 class="employee-id-card-name">{{ $card['name'] }}</h1>
        <div class="d-flex align-items-center justify-content-center gap-2 employee-id-card-label">
            @include('karyawan.id-card-icon', ['icon' => 'briefcase'])
            <span>{{ $card['position'] ?: '—' }}</span>
        </div>
        @isset($card['qr'])
            <img class="employee-id-card-qr" data-card-qr src="{{ $card['qr'] }}"
                width="132" height="132" alt="QR ID Card {{ $card['name'] }}">
        @endisset
    </div>

    <dl class="employee-id-card-information mb-0">
        @foreach ($fields as $field => [$label, $icon])
            <div class="employee-id-card-field">
                <div class="employee-id-card-icon rounded-circle" aria-hidden="true">
                    @include('karyawan.id-card-icon', ['icon' => $icon])
                </div>
                <div class="employee-id-card-value">
                    <dt class="small employee-id-card-label">{{ $label }}</dt>
                    <dd class="fw-semibold mb-0">
                        @if ($field === 'active')
                            <span @class(['badge', 'employee-id-card-status', 'employee-id-card-inactive' => ! $card['active']])>
                                {{ $card['active'] ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        @else
                            {{ filled($card[$field]) ? $card[$field] : '—' }}
                        @endif
                    </dd>
                </div>
            </div>
        @endforeach
    </dl>
</article>
