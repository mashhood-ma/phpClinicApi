<?php

declare(strict_types=1);

return static function (Router $router, PDO $pdo): void {
    $auth = AuthMiddleware::requireAuth($pdo);
    $optionalAuth = AuthMiddleware::optionalAuth($pdo);
    $adminOnly = RoleMiddleware::allow('admin');
    $doctorOnly = RoleMiddleware::allow('doctor');
    $patientOrAdmin = RoleMiddleware::allow('patient', 'admin');
    $doctorOrAdmin = RoleMiddleware::allow('doctor', 'admin');

    $authController = new AuthController($pdo);
    $clinicController = new ClinicController($pdo);
    $doctorController = new DoctorController($pdo);
    $scheduleController = new ScheduleController($pdo);
    $appointmentController = new AppointmentController($pdo);
    $adminController = new AdminController($pdo);

    // Health Check
    $router->get('/api/health', static function () use ($pdo): void {
        $pdo->query('SELECT 1');
        Response::success([
            'status' => 'ok',
            'timestamp' => date('c'),
        ], 'API is healthy.');
    });

    // ------------------------------------------------------------------------
    // Authentication
    // ------------------------------------------------------------------------
    $router->post('/api/auth/register', [$authController, 'register']);
    $router->post('/api/auth/register-doctor', [$authController, 'registerDoctor']);
    $router->post('/api/auth/login', [$authController, 'login']);
    $router->post('/api/auth/logout', [$authController, 'logout'], [$auth]);
    $router->get('/api/auth/me', [$authController, 'me'], [$auth]);
    $router->put('/api/auth/me', [$authController, 'updateMe'], [$auth]);
    $router->put('/api/auth/password', [$authController, 'changePassword'], [$auth]);

    // ------------------------------------------------------------------------
    // Clinics
    // ------------------------------------------------------------------------
    $router->get('/api/clinics', [$clinicController, 'index'], [$optionalAuth]);
    $router->get('/api/clinics/{id}', [$clinicController, 'show'], [$optionalAuth]);
    $router->post('/api/clinics', [$clinicController, 'store'], [$auth, $adminOnly]);
    $router->put('/api/clinics/{id}', [$clinicController, 'update'], [$auth, $adminOnly]);
    $router->patch('/api/clinics/{id}/status', [$clinicController, 'updateStatus'], [$auth, $adminOnly]);

    // ------------------------------------------------------------------------
    // Doctor Self-Service
    // ------------------------------------------------------------------------
    $router->get('/api/doctor/profile', [$doctorController, 'myProfile'], [$auth, $doctorOnly]);
    $router->put('/api/doctor/profile', [$doctorController, 'updateMyProfile'], [$auth, $doctorOnly]);
    $router->get('/api/doctor/working-hours', [$doctorController, 'myWorkingHours'], [$auth, $doctorOnly]);
    $router->get('/api/doctor/appointments', [$doctorController, 'myAppointments'], [$auth, $doctorOnly]);
    $router->get('/api/doctor/patients', [$doctorController, 'myPatients'], [$auth, $doctorOnly]);

    // ------------------------------------------------------------------------
    // Doctors
    // ------------------------------------------------------------------------
    $router->get('/api/doctors', [$doctorController, 'index'], [$optionalAuth]);
    $router->get('/api/doctors/{id}', [$doctorController, 'show'], [$optionalAuth]);
    $router->post('/api/doctors', [$doctorController, 'store'], [$auth, $adminOnly]);
    $router->put('/api/doctors/{id}', [$doctorController, 'update'], [$auth, $adminOnly]);
    $router->patch('/api/doctors/{id}/status', [$doctorController, 'updateStatus'], [$auth, $adminOnly]);

    // ------------------------------------------------------------------------
    // Working Hours & Appointment Slots
    // ------------------------------------------------------------------------
    $router->get('/api/doctors/{id}/working-hours', [$scheduleController, 'listWorkingHours'], [$auth]);
    $router->post('/api/doctors/{id}/working-hours', [$scheduleController, 'storeWorkingHour'], [$auth, $doctorOrAdmin]);
    $router->put('/api/working-hours/{id}', [$scheduleController, 'updateWorkingHour'], [$auth, $doctorOrAdmin]);
    $router->patch('/api/working-hours/{id}/status', [$scheduleController, 'toggleWorkingHourStatus'], [$auth, $doctorOrAdmin]);
    $router->delete('/api/working-hours/{id}', [$scheduleController, 'deleteWorkingHour'], [$auth, $doctorOrAdmin]);

    $router->post('/api/doctors/{id}/slots/generate', [$scheduleController, 'generateSlots'], [$auth, $doctorOrAdmin]);
    $router->get('/api/doctors/{id}/slots', [$scheduleController, 'listAllSlots'], [$auth]);
    $router->get('/api/doctors/{id}/available-slots', [$scheduleController, 'availableSlots']);
    $router->patch('/api/doctors/{id}/days/block', [$scheduleController, 'blockDayOrRange'], [$auth, $doctorOrAdmin]);
    $router->patch('/api/slots/{id}/block', [$scheduleController, 'blockSlot'], [$auth, $doctorOrAdmin]);
    $router->patch('/api/slots/{id}/unblock', [$scheduleController, 'unblockSlot'], [$auth, $doctorOrAdmin]);

    // ------------------------------------------------------------------------
    // Appointments
    // ------------------------------------------------------------------------
    $router->get('/api/appointments', [$appointmentController, 'index'], [$auth]);
    $router->get('/api/appointments/{id}', [$appointmentController, 'show'], [$auth]);
    $router->post('/api/appointments', [$appointmentController, 'store'], [$auth, $patientOrAdmin]);
    $router->patch('/api/appointments/{id}/cancel', [$appointmentController, 'cancel'], [$auth]);
    $router->patch('/api/appointments/{id}/status', [$appointmentController, 'updateStatus'], [$auth, $doctorOrAdmin]);

    // ------------------------------------------------------------------------
    // Admin Management
    // ------------------------------------------------------------------------
    $router->get('/api/admin/patients', [$adminController, 'patients'], [$auth, $adminOnly]);
    $router->get('/api/admin/dashboard', [$adminController, 'dashboard'], [$auth, $adminOnly]);
};
