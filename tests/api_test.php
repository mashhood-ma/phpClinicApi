<?php

declare(strict_types=1);

/**
 * End-to-end API integration test script.
 *
 * Prerequisites:
 *   1. Database configured in .env and initialized via: php database/setup.php --fresh --seed
 *   2. Server running via: php -S localhost:8000 -t public
 *
 * Run:
 *   php tests/api_test.php [http://localhost:8000]
 */

$baseUrl = rtrim($argv[1] ?? 'http://localhost:8000', '/');
$passed = 0;
$failed = 0;

function apiRequest(string $method, string $url, ?array $body = null, ?string $token = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    }
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 10,
    ]);

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        throw new RuntimeException("cURL error for {$method} {$url}: {$error}");
    }

    $json = json_decode($raw, true);
    return [
        'status' => $status,
        'body' => is_array($json) ? $json : ['raw' => $raw],
    ];
}

function assertTest(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

$suffix = (string) random_int(1000, 9999);

// 1. Health check
$res = apiRequest('GET', "{$baseUrl}/api/health");
assertTest('Health check returns 200', $res['status'] === 200 && ($res['body']['success'] ?? false) === true);

// 2. Patient registration
$patient1Mobile = '0919' . random_int(1000000, 9999999);
$res = apiRequest('POST', "{$baseUrl}/api/auth/register", [
    'name' => 'Test Patient 1',
    'mobile' => $patient1Mobile,
    'password' => 'Secret@123',
]);
$patient1Token = $res['body']['data']['token'] ?? null;
assertTest('Patient registration succeeds (201)', $res['status'] === 201 && is_string($patient1Token), json_encode($res));

// 3. Patient 2 registration
$patient2Mobile = '0918' . random_int(1000000, 9999999);
$res = apiRequest('POST', "{$baseUrl}/api/auth/register", [
    'name' => 'Test Patient 2',
    'mobile' => $patient2Mobile,
    'password' => 'Secret@123',
]);
$patient2Token = $res['body']['data']['token'] ?? null;
assertTest('Second patient registration succeeds (201)', $res['status'] === 201 && is_string($patient2Token));

// 4. Admin login
$res = apiRequest('POST', "{$baseUrl}/api/auth/login", [
    'mobile' => '09120000001',
    'password' => 'Admin@123',
]);
$adminToken = $res['body']['data']['token'] ?? null;
assertTest('Admin login succeeds (200)', $res['status'] === 200 && is_string($adminToken));

// 5. Patient blocked from admin endpoints
$res = apiRequest('POST', "{$baseUrl}/api/clinics", [
    'name' => 'Unauthorized Clinic',
    'address' => 'Should fail',
], $patient1Token);
assertTest('Patient blocked from creating clinic (403)', $res['status'] === 403);

$res = apiRequest('GET', "{$baseUrl}/api/admin/dashboard", null, $patient1Token);
assertTest('Patient blocked from admin dashboard (403)', $res['status'] === 403);

// 6. Admin creates clinic
$clinicName = "Test Clinic {$suffix}";
$res = apiRequest('POST', "{$baseUrl}/api/clinics", [
    'name' => $clinicName,
    'address' => 'Tehran, Test Street 10',
    'phone' => '02188889999',
], $adminToken);
$clinicId = $res['body']['data']['id'] ?? null;
assertTest('Admin creates clinic (201)', $res['status'] === 201 && is_int($clinicId), json_encode($res));

// 7. Admin creates doctor connected to clinic
$doctorMobile = '0917' . random_int(1000000, 9999999);
$license = "MD-TEST-{$suffix}";
$res = apiRequest('POST', "{$baseUrl}/api/doctors", [
    'name' => 'Dr. Test One',
    'mobile' => $doctorMobile,
    'password' => 'Doctor@123',
    'clinic_id' => $clinicId,
    'specialty' => 'Internal Medicine',
    'medical_license_number' => $license,
    'biography' => 'Experienced test physician.',
], $adminToken);
$doctorId = $res['body']['data']['id'] ?? null;
assertTest('Admin creates doctor attached to clinic (201)', $res['status'] === 201 && is_int($doctorId), json_encode($res));

// 8. Prevent duplicate medical license number
$res = apiRequest('POST', "{$baseUrl}/api/doctors", [
    'name' => 'Dr. Duplicate License',
    'mobile' => '0916' . random_int(1000000, 9999999),
    'password' => 'Doctor@123',
    'clinic_id' => $clinicId,
    'specialty' => 'Cardiology',
    'medical_license_number' => $license,
], $adminToken);
assertTest('Duplicate medical license number rejected (409)', $res['status'] === 409);

// 9. Doctor login & isolation check
$res = apiRequest('POST', "{$baseUrl}/api/auth/login", [
    'mobile' => $doctorMobile,
    'password' => 'Doctor@123',
]);
$doctorToken = $res['body']['data']['token'] ?? null;
assertTest('New doctor login succeeds (200)', $res['status'] === 200 && is_string($doctorToken));

// Prevent doctor from accessing another doctor's working hours / slots (doctor ID 1 from seed)
$res = apiRequest('GET', "{$baseUrl}/api/doctors/1/working-hours", null, $doctorToken);
assertTest('Doctor blocked from viewing another doctor working hours (403)', $res['status'] === 403);

$res = apiRequest('GET', "{$baseUrl}/api/doctors/1/slots", null, $doctorToken);
assertTest('Doctor blocked from viewing another doctor slots (403)', $res['status'] === 403);

// 10. Define working hours for tomorrow
$tomorrow = new DateTimeImmutable('+1 day');
$tomorrowDate = $tomorrow->format('Y-m-d');
$tomorrowDow = (int) $tomorrow->format('w');

$res = apiRequest('POST', "{$baseUrl}/api/doctors/{$doctorId}/working-hours", [
    'day_of_week' => $tomorrowDow,
    'start_time' => '09:00',
    'end_time' => '11:00',
    'slot_duration_minutes' => 30,
], $adminToken);
assertTest('Admin creates working hours (201)', $res['status'] === 201, json_encode($res));

// 11. Generate slots for tomorrow
$res = apiRequest('POST', "{$baseUrl}/api/doctors/{$doctorId}/slots/generate", [
    'date' => $tomorrowDate,
], $adminToken);
assertTest('Admin generates 4 slots for tomorrow (201)', $res['status'] === 201 && ($res['body']['data']['created_count'] ?? 0) === 4, json_encode($res));

// Fetch available slots
$res = apiRequest('GET', "{$baseUrl}/api/doctors/{$doctorId}/available-slots?date={$tomorrowDate}");
$slots = $res['body']['data']['slots'] ?? [];
$slotId = $slots[0]['id'] ?? null;
assertTest('Public available-slots returns generated future slots', $res['status'] === 200 && count($slots) === 4 && is_int($slotId));

// 12. Patient 1 books slot
$res = apiRequest('POST', "{$baseUrl}/api/appointments", [
    'slot_id' => $slotId,
    'notes' => 'First visit',
], $patient1Token);
$appointmentId = $res['body']['data']['id'] ?? null;
assertTest('Patient 1 books available slot (201)', $res['status'] === 201 && is_int($appointmentId), json_encode($res));

// 13. Patient 2 tries to book the same slot -> 409 Conflict
$res = apiRequest('POST', "{$baseUrl}/api/appointments", [
    'slot_id' => $slotId,
], $patient2Token);
assertTest('Double booking same slot rejected (409)', $res['status'] === 409);

// Patient 2 cannot cancel Patient 1's appointment
$res = apiRequest('PATCH', "{$baseUrl}/api/appointments/{$appointmentId}/cancel", [
    'reason' => 'Not mine',
], $patient2Token);
assertTest('Patient 2 blocked from cancelling Patient 1 appointment (403)', $res['status'] === 403);

// 14. Patient 1 cancels own appointment (soft cancel)
$res = apiRequest('PATCH', "{$baseUrl}/api/appointments/{$appointmentId}/cancel", [
    'reason' => 'Schedule change',
], $patient1Token);
assertTest(
    'Patient 1 cancels own appointment (status=Cancelled)',
    $res['status'] === 200 && ($res['body']['data']['status'] ?? '') === 'Cancelled',
    json_encode($res)
);

// 15. Logout revokes token
$res = apiRequest('POST', "{$baseUrl}/api/auth/logout", null, $patient1Token);
assertTest('Logout succeeds (200)', $res['status'] === 200);

$res = apiRequest('GET', "{$baseUrl}/api/auth/me", null, $patient1Token);
assertTest('Revoked token rejected on /api/auth/me (401)', $res['status'] === 401);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
