<?php

declare(strict_types=1);

final class AdminController
{
    private PatientModel $patients;
    private AppointmentModel $appointments;

    public function __construct(PDO $pdo)
    {
        $this->patients = new PatientModel($pdo);
        $this->appointments = new AppointmentModel($pdo);
    }

    public function patients(Request $request): void
    {
        $search = $request->query('search');
        $list = $this->patients->all(is_string($search) ? $search : null);
        Response::success($list, 'Patients retrieved.');
    }

    public function dashboard(Request $request): void
    {
        Response::success($this->appointments->dashboardStats(), 'Dashboard statistics retrieved.');
    }
}
