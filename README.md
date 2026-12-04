# KOPIN — KSP Core Enterprise System

> **Platform Manajemen Koperasi Simpan Pinjam (KSP) Berbasis Web Multi-Role**  
> Dirancang dengan standar tata kelola keuangan koperasi modern: pemisahan wewenang (*Segregation of Duties*), isolasi sesi 5 portal (*Multi-Guard Auth*), pengawasan likuiditas (*Prudential 10% Pocket Reserve*), pembukuan ganda (*Dual Ledger*), dan rekam jejak audit permanen (*Immutable Audit Trail*).

![Laravel](https://img.shields.io/badge/Laravel-12.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL%20%2F%20MariaDB-8.0%2B-4479A1?style=for-the-badge&logo=mysql&logoColor=white)
![Status](https://img.shields.io/badge/Environment-Production%20Ready-059669?style=for-the-badge)

---

## Daftar Isi

1. [Ringkasan Sistem & Keunggulan Arsitektur](#-ringkasan-sistem--keunggulan-arsitektur)
2. [Pratinjau Antarmuka (Screenshots)](#-pratinjau-antarmuka-screenshots)
3. [Arsitektur Multi-Guard & Keamanan](#-arsitektur-multi-guard--keamanan-mermaid)
4. [Alur Bisnis & Decision Tree Operasional](#-alur-bisnis--decision-tree-operasional)
5. [Siklus Hidup Pinjaman & Skema Database](#-siklus-hidup-pinjaman--skema-database)
6. [Matriks 5 Role & Hak Akses](#-matriks-5-role--hak-akses)
7. [Aturan Finansial & Formula Perhitungan](#-aturan-finansial--formula-perhitungan)
8. [Akun Demo & Panduan Skenario Demo](#-akun-demo--panduan-skenario-demo)
9. [Instalasi Lokal (XAMPP) & Checklist Hosting](#-instalasi-lokal-xampp--checklist-hosting)
10. [Struktur Proyek & Dokumentasi Terkait](#-struktur-proyek--dokumentasi-terkait)

---

## Ringkasan Sistem & Keunggulan Arsitektur

**KOPIN** menghubungkan anggota koperasi (masyarakat umum & karyawan internal) dengan tim operasional kantor (Kasir, Finance, dan Administrator) dalam satu ekosistem transaksi yang teraudit dan konsisten.

| Pilar Arsitektur | Implementasi di KOPIN |
| :--- | :--- |
| **Multi-Guard Session Isolation** | Pemisahan 5 guard autentikasi (`web`, `karyawan`, `kasir`, `finance`, `admin`) sehingga sesi antar portal tidak saling menimpa dan setiap portal memiliki middleware serta halaman login tersendiri. |
| **Segregation of Duties** | **Admin** mengelola KYC & master data (tanpa memegang kas fisik), **Finance** mengendalikan likuiditas & persetujuan pinjaman, dan **Kasir** melayani transaksi tunai di loket serta pencairan BKK/BKM. |
| **Prudential 10% Pocket Reserve** | Finance memvalidasi kecukupan kas likuid koperasi agar cadangan kas tidak pernah turun di bawah **10% dari total Simpanan Wajib** yang terkumpul. |
| **Dual Ledger Protection** | Pembukuan **Buku Tabungan** (aset anggota) dipisahkan secara tegas dari **Kartu Pinjaman Modal** (kewajiban angsuran) sehingga pencairan pinjaman tidak pernah mendebet simpanan menjadi minus. |
| **Cicilan Parsial Simpanan Wajib** | Mendukung setoran bertahap (`status: partial`) untuk Simpanan Wajib Rp 100.000/bulan dilengkapi command pengingat tanggal 15 & 20 (`savings:send-reminders`). |
| **Single Active Loan Hard-Block** | Anggota yang masih memiliki pinjaman aktif dikunci secara UI dan backend agar tidak terjadi penumpukan utang (*overleveraging*). |
| **Daily Zero-Cash Closing (16:00)** | Kasir wajib menyerahkan seluruh selisih kas fisik harian ke Finance setiap sore hingga diverifikasi (`verified`), menghilangkan risiko penyimpanan uang tunai di loket semalaman. |
| **Server-Side Authoritative Math** | Bunga, angsuran, nominal pencairan, denda keterlambatan, dan penyesuaian pembulatan angsuran terakhir dihitung penuh di *Service Layer* menggunakan transaksi database atomik (`DB::transaction` + `lockForUpdate`). |

---

## Pratinjau Antarmuka (Screenshots)

Seluruh tangkapan layar berikut diambil langsung dari aplikasi KOPIN yang berjalan dengan data demo aktual:

### 1. Halaman Publik & Portal Anggota / Karyawan

| Halaman Publik (Landing Page) | Portal Anggota (`Dual Ledger`) |
| :---: | :---: |
| ![Halaman Publik KOPIN](docs/screenshots/01-landing-page.png) | ![Dashboard Anggota KOPIN](docs/screenshots/02-portal-anggota.png) |
| *Informasi produk simpanan, pinjaman, simulasi angsuran, dan modal pemilih 5 portal.* | *Pemisahan Buku Tabungan vs Kartu Pinjaman, status KYC, dan jadwal angsuran terdekat.* |

### 2. Portal Karyawan & Loket Kasir

| Portal Karyawan (Payroll Deduction) | Portal Loket Kasir (Frontliner) |
| :---: | :---: |
| ![Dashboard Karyawan KOPIN](docs/screenshots/03-portal-karyawan.png) | ![Dashboard Loket Kasir KOPIN](docs/screenshots/04-portal-kasir.png) |
| *Pengaturan potong gaji Simpanan Sukarela otomatis dan proyeksi settlement saat resign.* | *Posisi kas fisik harian, antrean pencairan tunai (BKK), transaksi BKM, dan closing jam 16:00.* |

### 3. Portal Finance & Administrator

| Portal Finance & Treasury (`10% Reserve`) | Portal Administrator (Backoffice & Audit) |
| :---: | :---: |
| ![Dashboard Finance KOPIN](docs/screenshots/05-portal-finance.png) | ![Dashboard Admin KOPIN](docs/screenshots/06-portal-admin.png) |
| *Indikator likuiditas 10% Pocket Reserve, antrean persetujuan pinjaman, dan verifikasi closing kasir.* | *Task list verifikasi KYC anggota baru, verifikasi bukti transfer online, review pinjaman, dan audit log.* |

---

## Arsitektur Multi-Guard & Keamanan (Mermaid)

KOPIN memisahkan rute, guard sesi, dan otorisasi per peran, dilengkapi rate limiting login (`throttle:15,1`), validasi ownership/policy lintas guard, dan sanitasi metadata sensitif pada `ActivityLogService`.

```mermaid
flowchart LR
    Client["Browser / Pengguna"] --> Public["Rute Publik (/)"]
    Client --> AuthGate{"Portal Login (Rate Limited)"}

    AuthGate -->|"/login"| GWeb["Guard: web (Member)"]
    AuthGate -->|"/karyawan/login"| GKry["Guard: karyawan"]
    AuthGate -->|"/kasir/login"| GKsr["Guard: kasir"]
    AuthGate -->|"/finance/login"| GFin["Guard: finance"]
    AuthGate -->|"/admin/login"| GAdm["Guard: admin"]

    GWeb --> PortalMember["Portal Anggota (/dashboard, /savings, /loans)"]
    GKry --> PortalKaryawan["Portal Karyawan (/karyawan/*)"]
    GKsr --> PortalKasir["Loket Kasir (/kasir/*)"]
    GFin --> PortalFinance["Treasury Finance (/finance/*)"]
    GAdm --> PortalAdmin["Backoffice Admin (/admin/*)"]

    GWeb & GAdm --> SharedDocs["Dokumen & Bukti Bayar (auth:web,admin)"]
    GWeb & GKry & GKsr & GFin & GAdm --> SharedNotif["Notifikasi Terpadu"]

    PortalMember & PortalKaryawan & PortalKasir & PortalFinance & PortalAdmin --> Services["Service Layer (Atomic DB Transactions)"]
    Services --> DB[("MySQL / MariaDB")]
    Services --> Storage[("Private Storage (storage/app/private)")]
```

---

## Alur Bisnis & Decision Tree Operasional

Diagram alur end-to-end mulai dari setoran simpanan, pengajuan pinjaman, evaluasi cadangan kas 10% oleh Finance, pencairan tunai di Kasir, pembayaran angsuran, hingga serah terima kas harian jam 16:00:

```mermaid
flowchart TD
    Start(["Mulai Transaksi KOPIN"]) --> RoleChoice{"Pilih Portal Aktor"}

    RoleChoice -->|"Anggota Eksternal"| MemberAct{"Jenis Layanan"}
    RoleChoice -->|"Karyawan Internal"| KryFlow["Potong Gaji Payroll Otomatis (Simpanan Sukarela & Angsuran)"]

    MemberAct -->|"Setor Simpanan Wajib"| PayMode{"Nominal >= Rp 100.000?"}
    PayMode -->|"Penuh"| SavPaid["Status: PAID (Lunas)"]
    PayMode -->|"Sebagian"| SavPartial["Status: PARTIAL (Cicilan Simpanan Wajib)"]
    SavPartial --> CronRemind["Reminder Otomatis Tgl 15 & 20"]

    MemberAct -->|"Ajukan Pinjaman"| ActiveCheck{"Punya Pinjaman Aktif?"}
    ActiveCheck -->|"Ya"| HardBlock["HARD-BLOCK: Form Terkunci"]
    ActiveCheck -->|"Tidak"| SubmitLoan["Status: SUBMITTED / UNDER_REVIEW"]

    SubmitLoan --> FinCheck{"Finance: Cek 10% Pocket Reserve"}
    FinCheck -->|"Kas Pasca Cair < 10% Simpanan Wajib"| RejectLoan["Status: REJECTED (Alasan Transparan)"]
    FinCheck -->|"Kas Pasca Cair >= 10% Simpanan Wajib"| ApproveLoan["Status: APPROVED + Catatan Finance"]

    ApproveLoan --> KasirNotif["Notifikasi Siapkan Kas ke Kasir"]
    KasirNotif --> KasirCair["Kasir Serahkan Tunai & Cetak BKK"]
    KasirCair --> ActiveLoan["Status: ACTIVE (Jadwal Angsuran Terbit)"]

    ActiveLoan --> PayInst["Bayar Angsuran (Transfer Online / Loket Kasir)"]
    PayInst --> DendaCheck{"Terlambat > 6 Hari?"}
    DendaCheck -->|"Ya"| WithDenda["Tambah Denda Rp 10.000 / 7 Hari"]
    DendaCheck -->|"Tidak"| NoDenda["Denda Rp 0 (Grace Period)"]
    WithDenda & NoDenda --> ReceiptBKM["Terbit Kuitansi BKM & Update Sisa Pinjaman"]

    ReceiptBKM --> Closing16["Closing Loket Jam 16:00"]
    Closing16 --> SubmitClose["Kasir Hitung Fisik & Submit Closing (PENDING)"]
    SubmitClose --> FinVerify["Finance Verifikasi Fisik Uang (VERIFIED)"]
    FinVerify --> ZeroCash["Laci Kasir Rp 0 Semalaman"]
```

---

## Siklus Hidup Pinjaman & Skema Database

### State Transition Pinjaman

```mermaid
stateDiagram-v2
    [*] --> submitted : Anggota ajukan pinjaman
    submitted --> under_review : Admin / Finance mulai tinjauan
    submitted --> approved : Finance setujui (lolos 10% reserve)
    under_review --> approved : Dokumen valid & lolos 10% reserve
    submitted --> rejected : Ditolak Finance / Admin
    under_review --> rejected : Dokumen invalid / defisit likuiditas
    approved --> disbursed : Kasir serahkan tunai (BKK)
    disbursed --> active : Jadwal angsuran terbentuk
    active --> paid_off : Seluruh angsuran lunas
    rejected --> [*]
    paid_off --> [*]
```

### Entity-Relationship Diagram (ERD Inti)

```mermaid
erDiagram
    USERS ||--o| MEMBERS : "memiliki profil"
    USERS ||--o| EMPLOYEE_PAYROLL_SETTINGS : "pengaturan payroll"
    USERS ||--o{ ACTIVITY_LOGS : "mencatat aksi"
    USERS ||--o{ NOTIFICATIONS : "menerima"

    MEMBERS ||--o{ MEMBERSHIP_VERIFICATIONS : "riwayat KYC"
    MEMBERS ||--o{ SAVINGS : "memiliki simpanan"
    MEMBERS ||--o{ SAVINGS_WITHDRAWALS : "penarikan tunai"
    MEMBERS ||--o{ LOANS : "mengajukan"

    SAVINGS ||--o{ SAVINGS_TRANSACTIONS : "riwayat setoran"
    LOANS ||--o{ LOAN_DOCUMENTS : "lampiran KYC"
    LOANS ||--o| DISBURSEMENTS : "bukti pencairan"
    LOANS ||--o{ LOAN_INSTALLMENTS : "jadwal cicilan"
    LOAN_INSTALLMENTS ||--o{ LOAN_PAYMENTS : "pembayaran angsuran"

    USERS ||--o{ CASHIER_CLOSINGS : "closing harian kasir"
```

---

## Matriks 5 Role & Hak Akses

| Role | Portal Login | Guard | Tugas & Kewenangan Utama | Pembatasan Keamanan |
| :--- | :--- | :--- | :--- | :--- |
| **Anggota** | `/login` | `web` | Registrasi KYC, setor simpanan pokok/wajib (transfer atau kantor), ajukan pinjaman, pantau buku tabungan & kartu pinjaman, bayar angsuran. | Tidak bisa mengakses data anggota lain (*IDOR protection*) & diblokir mengajukan pinjaman ganda. |
| **Karyawan** | `/karyawan/login` | `karyawan` | Pengaturan nominal potong gaji Simpanan Sukarela bulanan, pengajuan pinjaman karyawan, dan proyeksi settlement saat *resign*. | Dikecualikan dari Simpanan Pokok & Wajib; eksekusi potong gaji hanya via scheduler/sistem terotorisasi. |
| **Kasir** | `/kasir/login` | `kasir` | Penerimaan setoran tunai (BKM), penarikan tunai tabungan (BKK), pencairan tunai pinjaman disetujui Finance, pembayaran angsuran tunai, dan closing kas 16:00. | Penarikan otomatis terkunci jika anggota menunggak angsuran pinjaman aktif. |
| **Finance** | `/finance/login` | `finance` | Pengawasan rasio likuiditas *10% Pocket Reserve*, persetujuan/penolakan pinjaman, verifikasi serah terima kas harian kasir, dan pengaturan plafon pinjaman dinamis (`SystemSetting`). | Diblokir menyetujui pinjaman jika proyeksi kas pasca pencairan di bawah batas cadangan 10%. |
| **Admin** | `/admin/login` | `admin` | Verifikasi pendaftaran anggota baru (KYC), verifikasi bukti transfer online, verifikasi dokumen pinjaman, pencairan admin, dan pemantauan Audit Log. | Tidak memegang uang fisik kasir dan seluruh aksinya tercatat permanen di `activity_logs`. |

---

## Aturan Finansial & Formula Perhitungan

* **Simpanan Anggota Umum:**
  * **Simpanan Pokok:** Rp 55.000 (1 kali saat bergabung).
  * **Simpanan Wajib:** Rp 100.000 / bulan (mendukung cicilan parsial hingga akumulasi lunas).
  * **Simpanan Sukarela:** Fleksibel (tunai di loket atau potong gaji karyawan).
* **Matriks Tenor & Jasa Pinjaman (`KoperasiService::RATE_MATRIX`):**

| Tenor | Persentase Jasa Flat | Rumus Total Kewajiban | Penyesuaian Pembulatan |
| :---: | :---: | :--- | :--- |
| **6 Bulan** | `5.0%` | $\text{Pokok} + (\text{Pokok} \times 5.0\%)$ | Angsuran terakhir menampung selisih pembulatan (*zero rounding discrepancy*) |
| **12 Bulan** | `7.0%` | $\text{Pokok} + (\text{Pokok} \times 7.0\%)$ | Sama di atas |
| **18 Bulan** | `8.5%` | $\text{Pokok} + (\text{Pokok} \times 8.5\%)$ | Sama di atas |
| **24 Bulan** | `10.0%` | $\text{Pokok} + (\text{Pokok} \times 10.0\%)$ | Sama di atas |

* **Denda Keterlambatan:** Masa tenggang (*grace period*) hari ke-1 sampai ke-6 (`Rp 0`). Hari ke-7 dan seterusnya dikenakan denda `Rp 10.000` per kelipatan 7 hari keterlambatan.
* **Cadangan Likuiditas Finance (10% Pocket Reserve):**
  $$\text{Minimum Reserve} = 10\% \times \sum \text{Simpanan Wajib Lunas}$$
  $$\text{Max Lendable} = \max(0,\ \text{Current Pocket Kas} - \text{Minimum Reserve})$$

---

## Akun Demo & Panduan Skenario Demo

Database lokal `koperasi_jendral` sudah terisi data demo ringkas dan terhubung antar 5 portal. Gunakan akun berikut saat presentasi/demo:

| Role | Portal Login | Email | Password | Skenario Demo Siap Pakai |
| :--- | :--- | :--- | :--- | :--- |
| **Admin** | `/admin/login` | `admin@kopin.id` | `KopinAdmin#2026!` | Verifikasi calon anggota `Siti Aminah` (`pending`), verifikasi pembayaran transfer `SAV-ONL-PEND01`, cek Audit Log. |
| **Finance** | `/finance/login` | `finance@kopin.id` | `KopinFinance#2026!` | Review & setujui pinjaman `KPN-KRY-001` (`under_review`), cek indikator 10% Reserve, verifikasi `CashierClosing` (`pending`). |
| **Kasir** | `/kasir/login` | `kasir@kopin.id` | `KopinKasir#2026!` | Cairkan pinjaman `KPN-DEMO-002` (`approved`) & cetak BKK, terima angsuran/setoran tunai (BKM), submit closing kas. |
| **Karyawan** | `/karyawan/login` | `karyawan@kopin.id` | `KopinKaryawan#2026!` | Ubah nominal potong gaji Simpanan Sukarela, lihat proyeksi settlement resign, cek pinjaman `KPN-KRY-001`. |
| **Anggota** | `/login` | `anggota@kopin.id` | `KopinAnggota#2026!` | Lihat Buku Tabungan (`Rp 555.000`), Kartu Pinjaman `KPN-DEMO-001`, dan daftar jadwal angsuran ke-2 s.d. ke-6. |

> **Peringatan Keamanan Produksi:** Seluruh kredensial di atas hanya ditujukan untuk lingkungan demo/lokal. Sebelum memublikasikan ke server hosting publik, ganti seluruh password akun staf, nonaktifkan debug (`APP_DEBUG=false`), dan pastikan tidak menjalankan seeder demo di database produksi.

---

## Instalasi Lokal (XAMPP) & Checklist Hosting

### 1. Menjalankan di Lokal (XAMPP)

```powershell
# 1. Masuk ke direktori proyek
cd c:\xampp\htdocs\koperasi-jendral

# 2. Pasang dependensi PHP
composer install

# 3. Salin konfigurasi environment dan buat APP_KEY
copy .env.example .env
php artisan key:generate

# 4. Buat database MySQL `koperasi_jendral`, lalu migrasi & tautkan storage
php artisan migrate
php artisan storage:link

# 5. Jalankan server lokal
php artisan serve
```

Akses melalui `http://127.0.0.1:8000` (atau melalui Apache XAMPP di `http://localhost/koperasi-jendral/public`).

### 2. Pengujian Otomatis & Scheduler

```powershell
# Menjalankan verifikasi kesiapan produksi & unit test finansial
php artisan test tests/Feature/ProductionReadinessTest.php tests/Unit/

# Menjalankan scheduler Laravel (tambahkan sebagai cron job setiap menit di hosting)
php artisan schedule:run
```

### 3. Checklist Sebelum Upload ke Hosting (Shared Hosting / VPS)

* Setel variabel `.env` produksi:
  * `APP_ENV=production`
  * `APP_DEBUG=false`
  * `APP_URL=https://domain-anda.com`
  * `APP_TIMEZONE=Asia/Jakarta`
  * Kredensial database MySQL/MariaDB produksi (`DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).
  * Konfigurasi SMTP (`MAIL_MAILER=smtp`, dll.) jika mengaktifkan pengiriman email notifikasi.
* Jalankan optimasi Laravel di server:
  ```bash
  composer install --no-dev --optimize-autoloader
  php artisan migrate --force
  php artisan storage:link
  php artisan optimize
  ```
* Arahkan **Document Root** web server/domain ke folder `public/` (bukan root proyek) agar `.env`, `storage/`, dan kode sumber tidak dapat diakses publik.
* Daftarkan cron job server untuk scheduler (`* * * * * cd /path-to-project && php artisan schedule:run >> /dev/null 2>&1`) agar pengingat Simpanan Wajib (`savings:send-reminders`) dan payroll bulanan (`payroll:process-monthly`) berjalan otomatis.

---

## Struktur Proyek & Dokumentasi Terkait

```text
koperasi-jendral/
├── app/
│   ├── Constants/          # Tipe notifikasi terstandar (NotificationType)
│   ├── Http/
│   │   ├── Controllers/    # Controller Anggota, Admin, Finance, Kasir, Karyawan
│   │   ├── Middleware/     # Isolasi peran per guard
│   │   └── Requests/       # Validasi input & upload dokumen privat
│   ├── Models/             # Model Eloquent (Dual Ledger, Loan, Saving, Closing, Audit)
│   ├── Policies/           # Kebijakan akses dokumen & notifikasi
│   └── Services/           # Logika bisnis atomik & perhitungan finansial otoritatif
├── config/                 # Konfigurasi guard auth, database, timezone WIB, filesystems
├── database/
│   ├── migrations/         # Skema 21 migrasi tabel koperasi
│   └── seeders/            # Seeder struktur peran
├── docs/
│   └── screenshots/        # Screenshot UI aplikasi untuk dokumentasi
├── PRD/
│   ├── PRD.MD              # Product Requirement Document
│   └── UIUX.MD             # Panduan Desain & UI/UX
├── routes/
│   ├── web.php             # Rute publik, 5 portal guard, & rate limiting
│   └── console.php         # Command Artisan & jadwal Schedule otomatis
└── tests/
    ├── Feature/            # ProductionReadinessTest & pengujian alur fitur
    └── Unit/               # FinancialIntegrityTest & KoperasiServiceTest
```

### Dokumen Pendukung
* [Product Requirement Document (PRD)](PRD/PRD.MD)
* [Panduan UI/UX](PRD/UIUX.MD)
* [Audit Workflow Admin](docs/PHASE_9_ADMIN_WALKIN_WORKFLOW_AUDIT.md)

---

Hak Cipta © 2026 **KOPIN Enterprise System**.
