# سامانه بک‌اند نوبت‌دهی پزشکی (PHP خام + MySQL)

یک REST API کامل، امن و بدون فریم‌ورک با **PHP 8+ خام** و **MySQL (PDO + Prepared Statements)** برای مدیریت کلینیک‌ها، پزشکان، برنامه کاری، زمان‌های قابل رزرو و نوبت‌دهی بیماران.

## ساختار پوشه‌ها

```text
phpClinicApi/
├── config/
│   ├── app.php                 # تنظیمات عمومی و CORS
│   ├── database.php            # اتصال PDO به MySQL (Singleton)
│   └── env.php                 # بارگذاری فایل .env
├── controllers/
│   ├── AdminController.php
│   ├── AppointmentController.php
│   ├── AuthController.php
│   ├── ClinicController.php
│   ├── DoctorController.php
│   └── ScheduleController.php
├── database/
│   ├── schema.sql              # ساختار کامل جداول با FK، Index و Unique Constraint
│   ├── seed.sql                # داده‌های اولیه برای تست
│   └── setup.php               # اسکریپت CLI برای ساخت و seed دیتابیس
├── helpers/
│   ├── ApiException.php
│   ├── Logger.php
│   ├── Request.php
│   ├── Response.php
│   ├── Router.php
│   └── Validator.php
├── middleware/
│   ├── AuthMiddleware.php
│   ├── CorsMiddleware.php
│   └── RoleMiddleware.php
├── models/
│   ├── AppointmentModel.php
│   ├── ClinicModel.php
│   ├── DoctorModel.php
│   ├── PatientModel.php
│   ├── SlotModel.php
│   ├── TokenModel.php
│   ├── UserModel.php
│   └── WorkingHourModel.php
├── public/
│   ├── .htaccess
│   └── index.php               # Entry point
├── routes/
│   └── api.php                 # تعریف تمام مسیرها
├── services/
│   ├── AppointmentService.php  # رزرو اتمیک با Transaction + FOR UPDATE
│   ├── AuthService.php         # احراز هویت و مدیریت توکن‌های امن
│   └── ScheduleService.php     # مدیریت ساعات کاری و تولید اسلات‌ها
├── storage/
│   ├── logs/
│   └── uploads/
├── tests/
│   └── api_test.php            # اسکریپت تست سناریوهای اصلی API
├── .env.example
└── README.md
```

## راه‌اندازی

### ۱. پیش‌نیازها
- PHP 8.1+ (با افزونه‌های `pdo_mysql`, `json`, `mbstring`, `openssl`, `curl`)
- MySQL 8.0+

### ۲. تنظیم فایل محیطی
فایل `.env.example` را به `.env` کپی کرده و اطلاعات اتصال دیتابیس و آدرس فرانت‌اند را وارد کنید:

```ini
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=php_clinic_api
DB_USERNAME=root
DB_PASSWORD=YOUR_PASSWORD
FRONTEND_URL=http://localhost:3000,http://localhost:5173
```

### ۳. ساخت دیتابیس و داده‌های اولیه
از طریق CLI:

```bash
php database/setup.php --fresh --seed
```

یا به‌صورت دستی در MySQL:
1. اجرای `database/schema.sql`
2. اجرای `database/seed.sql`

### ۴. اجرای سرور داخلی PHP

```bash
php -S 127.0.0.1:8000 -t public
```

بررسی سلامت سرور: `GET http://127.0.0.1:8000/api/health`

### ۵. اجرای تست‌های API
پس از تنظیم `.env`، اجرای `setup.php --fresh --seed` و روشن بودن سرور:

```bash
php tests/api_test.php http://127.0.0.1:8000
```

## حساب‌های کاربری نمونه (`seed.sql`)

| نقش | موبایل | رمز عبور |
|---|---|---|
| Admin | `09120000001` | `Admin@123` |
| Doctor 1 (قلب و عروق - کلینیک مرکزی) | `09120000011` | `Doctor@123` |
| Doctor 2 (پوست و مو - کلینیک شمال) | `09120000012` | `Doctor@123` |
| Patient 1 | `09120000101` | `Patient@123` |
| Patient 2 | `09120000102` | `Patient@123` |

## قالب استاندارد پاسخ‌ها

موفق:
```json
{
  "success": true,
  "message": "OK",
  "data": {}
}
```

خطا:
```json
{
  "success": false,
  "message": "Validation failed.",
  "errors": {
    "mobile": "The mobile field must be a valid Iranian mobile number."
  }
}
```

## لیست Endpointها

### احراز هویت
- `POST /api/auth/register` — ثبت‌نام عمومی بیمار
- `POST /api/auth/login` — ورود (با `mobile` یا `email` یا `identifier` و `password`)
- `POST /api/auth/logout` — خروج و لغو توکن *(Auth)*
- `GET /api/auth/me` — دریافت اطلاعات کاربر جاری *(Auth)*

### کلینیک‌ها
- `GET /api/clinics` — لیست کلینیک‌های فعال *(ادمین می‌تواند `?include_inactive=1` بفرستد)*
- `GET /api/clinics/{id}` — جزئیات کلینیک و پزشکان فعال آن
- `POST /api/clinics` — ایجاد کلینیک *(Admin)*
- `PUT /api/clinics/{id}` — ویرایش کلینیک *(Admin)*
- `PATCH /api/clinics/{id}/status` — فعال/غیرفعال کردن کلینیک *(Admin)*

### پزشکان
- `GET /api/doctors` — لیست پزشکان فعال (فیلتر: `clinic_id`, `specialty`, `search`)
- `GET /api/doctors/{id}` — جزئیات پزشک
- `POST /api/doctors` — ایجاد پزشک *(Admin؛ کد نظام پزشکی یکتا، یک کلینیک به ازای هر پزشک)*
- `PUT /api/doctors/{id}` — ویرایش پزشک *(Admin)*
- `PATCH /api/doctors/{id}/status` — فعال/غیرفعال کردن پزشک و لغو توکن‌های او *(Admin)*

### پنل اختصاصی پزشک
- `GET /api/doctor/profile` — پروفایل و برنامه کاری پزشک لاگین‌شده *(Doctor)*
- `GET /api/doctor/working-hours` — ساعات کاری خودش *(Doctor)*
- `GET /api/doctor/appointments` — نوبت‌های خودش به همراه اطلاعات بیمار *(Doctor)*
- `GET /api/doctor/patients` — بیماران مرتبط با نوبت‌های خودش *(Doctor)*

### ساعات کاری و اسلات‌های زمانی
- `GET /api/doctors/{id}/working-hours` — مشاهده برنامه کاری *(Admin یا خود پزشک)*
- `POST /api/doctors/{id}/working-hours` — ثبت ساعت کاری *(Admin)*
- `PUT /api/working-hours/{id}` — ویرایش ساعت کاری *(Admin)*
- `PATCH /api/working-hours/{id}/status` — فعال/غیرفعال کردن ساعت کاری *(Admin)*
- `DELETE /api/working-hours/{id}` — حذف ساعت کاری *(Admin)*
- `POST /api/doctors/{id}/slots/generate` — تولید زمان‌های قابل رزرو برای یک تاریخ یا بازه تاریخ *(Admin)*
- `GET /api/doctors/{id}/slots` — مشاهده همه اسلات‌ها *(Admin یا خود پزشک)*
- `GET /api/doctors/{id}/available-slots` — مشاهده زمان‌های آزاد و آینده *(عمومی؛ فیلتر: `date`, `from`, `to`)*
- `PATCH /api/slots/{id}/block` — مسدود کردن یک اسلات *(Admin)*
- `PATCH /api/slots/{id}/unblock` — آزاد کردن یک اسلات مسدود *(Admin)*
- `PATCH /api/doctors/{id}/days/block` — مسدود کردن کل یک روز یا بازه زمانی در یک روز *(Admin)*

### نوبت‌دهی
- `GET /api/appointments` — لیست نوبت‌ها بر اساس نقش (ادمین: همه، پزشک: نوبت‌های خودش، بیمار: نوبت‌های خودش) *(Auth)*
- `GET /api/appointments/{id}` — جزئیات نوبت *(Auth + کنترل مالکیت)*
- `POST /api/appointments` — رزرو نوبت با تراکنش و `SELECT ... FOR UPDATE` *(Patient یا Admin با `patient_id`)*
- `PATCH /api/appointments/{id}/cancel` — لغو نرم نوبت (`status='Cancelled'`) و آزادسازی اسلات آینده *(Patient برای نوبت خودش یا Admin)*
- `PATCH /api/appointments/{id}/status` — تغییر وضعیت به `Pending`/`Confirmed`/`Cancelled`/`Completed` *(Admin)*

### مدیریت (Admin)
- `GET /api/admin/patients` — لیست بیماران *(Admin)*
- `GET /api/admin/dashboard` — آمار کلی سامانه *(Admin)*

## نکات امنیتی کلیدی
- رمز عبور با `password_hash(..., PASSWORD_DEFAULT)` ذخیره و با `password_verify()` بررسی می‌شود.
- توکن‌های API به‌صورت تصادفی امن (`bin2hex(random_bytes(32))`) تولید و فقط هش SHA-256 آن‌ها در جدول `personal_access_tokens` نگهداری می‌شود.
- جلوگیری از رزرو هم‌زمان در دو لایه انجام می‌شود:
  1. تراکنش دیتابیس همراه با `SELECT ... FROM appointment_slots WHERE id = :id FOR UPDATE`
  2. ستون محاسبه‌شده `active_slot_id` با `UNIQUE KEY` روی جدول `appointments` که برای نوبت‌های `Cancelled` مقدار `NULL` می‌گیرد.
- لغو نوبت رکورد را حذف نمی‌کند و فقط `status` را به `Cancelled` تغییر می‌دهد.
- CORS از طریق `FRONTEND_URL` در `.env` کنترل می‌شود.
