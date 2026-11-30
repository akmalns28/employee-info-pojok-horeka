<?php

$positionNames = [
    'STAFF' => 'Staff', 'MGR' => 'Manager', 'AST' => 'Asisten',
    'LEAD' => 'Leader', 'DIR' => 'Direktur', 'SPV' => 'Supervisor',
];
$departments = [
    'IT' => ['IT', ['IT Support']],
    'CM' => ['Creative Marketing', ['Social Media Specialist', 'Videographer & Editor', 'Creative Leader', 'Content Creator']],
    'HRD' => ['HRD', ['Human Resource', 'People Development', 'Personal Admin']],
    'ADM' => ['Administrasi', ['Sekretaris']],
    'KEU' => ['Keuangan', ['Collector', 'Admin Finance', 'Purchasing', 'Finance & Accounting', 'Admin Coordinator']],
    'OPS' => ['Operasional', ['Maintenance', 'Operasional', 'Resource and Development', 'GA Operasional', 'Teknisi', 'Sales Representative']],
    'LOG' => ['Logistik', ['Inventory']],
];
$positions = [];
foreach ($positionNames as $code => $name) {
    $positions[] = ['code' => $code, 'name' => $name];
}
$organization = [];
foreach ($departments as $code => [$name, $divisionNames]) {
    $divisions = [];
    foreach ($divisionNames as $index => $divisionName) {
        $divisions[] = ['code' => 'SEED-'.($index + 1), 'name' => $divisionName, 'positions' => $positions];
    }
    $organization[] = ['code' => $code, 'name' => $name, 'divisions' => $divisions];
}

return [
    'departments' => $organization,
    'employees' => [[
        'employee_number' => '000001',
        'first_name' => 'Contoh',
        'last_name' => 'Karyawan',
        'email' => 'employee@example.test',
        'phone' => '0000000001',
        'department_code' => 'IT',
        'division_code' => 'SEED-1',
        'position_code' => 'STAFF',
    ]],
];
