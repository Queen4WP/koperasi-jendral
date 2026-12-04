<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\LoanDocument;
use App\Models\LoanInstallment;
use App\Models\LoanPayment;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Saving;
use App\Models\SavingsTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $role, string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'password' => Hash::make('StrongPass123!'),
            'role' => $role,
        ]);
    }

    private function createMemberForUser(User $user, string $status = 'active'): Member
    {
        return Member::create([
            'user_id' => $user->id,
            'nik' => (string) random_int(1000000000000000, 9999999999999999),
            'tanggal_lahir' => '1993-04-12',
            'alamat' => 'Jl. Jenderal Sudirman No. 10',
            'telepon' => '081234567890',
            'pekerjaan' => 'Wiraswasta',
            'perusahaan' => 'UD Maju',
            'status' => $status,
        ]);
    }

    public function test_admin_logged_in_via_admin_guard_can_perform_all_admin_actions_and_view_proofs(): void
    {
        Storage::fake('local');

        $admin = $this->createUserWithRole('admin', 'admin.prod@kopin.id');
        $memberUser = $this->createUserWithRole('member', 'member.prod@kopin.id');
        $member = $this->createMemberForUser($memberUser, 'pending');

        // Login via dedicated /admin/login
        $loginRes = $this->post('/admin/login', [
            'email' => 'admin.prod@kopin.id',
            'password' => 'StrongPass123!',
        ]);
        $loginRes->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');

        // 1. Approve membership via ReviewMembershipRequest + MembershipController
        $reviewRes = $this->post(route('admin.members.review.store', $member->id), [
            'action' => 'approve',
            'catatan' => 'Data valid',
        ]);
        $reviewRes->assertSessionHas('success');
        $this->assertEquals('active', $member->fresh()->status);

        // 2. Loan document viewing & verification
        $loan = Loan::create([
            'member_id' => $member->id,
            'nomor_pinjaman' => 'KPN-PROD-001',
            'jumlah_pinjaman' => 10000000,
            'tenor' => 12,
            'persen_jasa' => 7.0,
            'total_jasa' => 700000,
            'total_kewajiban' => 10700000,
            'angsuran_per_bulan' => 891667,
            'tujuan_pinjaman' => 'Pendidikan',
            'bank_name' => 'BCA',
            'bank_account_number' => '1234567890',
            'bank_account_owner' => 'Member Prod',
            'status' => 'under_review',
        ]);

        Storage::put("loan-documents/{$loan->id}/ktp.pdf", 'PDF_CONTENT');
        $docKtp = LoanDocument::create([
            'loan_id' => $loan->id,
            'jenis_dokumen' => 'ktp',
            'file_path' => "loan-documents/{$loan->id}/ktp.pdf",
            'status_verifikasi' => 'pending',
        ]);
        $docIncome = LoanDocument::create([
            'loan_id' => $loan->id,
            'jenis_dokumen' => 'bukti_penghasilan',
            'file_path' => "loan-documents/{$loan->id}/income.pdf",
            'status_verifikasi' => 'sesuai',
        ]);
        $docBank = LoanDocument::create([
            'loan_id' => $loan->id,
            'jenis_dokumen' => 'rekening_bank',
            'file_path' => "loan-documents/{$loan->id}/bank.pdf",
            'status_verifikasi' => 'sesuai',
        ]);

        $docViewRes = $this->get(route('member.loans.documents.show', [$loan->id, $docKtp->id]));
        $docViewRes->assertStatus(200);

        $verifyRes = $this->post(route('admin.loans.documents.verify', [$loan->id, $docKtp->id]));
        $verifyRes->assertSessionHas('success');
        $this->assertEquals('sesuai', $docKtp->fresh()->status_verifikasi);

        // 3. Approve & Disburse loan via admin guard
        $approveRes = $this->post(route('admin.loans.approve', $loan->id));
        $approveRes->assertSessionHas('success');
        $this->assertEquals('approved', $loan->fresh()->status);

        $disburseRes = $this->post(route('admin.loans.disburse.store', $loan->id), [
            'tanggal_pencairan' => '2026-12-05',
            'nomor_referensi' => 'TRF-PROD-001',
        ]);
        $disburseRes->assertSessionHas('success');
        $this->assertEquals('active', $loan->fresh()->status);

        // 4. View savings payment proof & approve payment
        $saving = Saving::create([
            'member_id' => $member->id,
            'jenis_simpanan' => 'pokok',
            'nominal' => 55000,
            'status' => 'unpaid',
        ]);
        Storage::put("payment-proofs/savings/{$saving->id}/proof.pdf", 'SAVING_PROOF');
        $trx = SavingsTransaction::create([
            'saving_id' => $saving->id,
            'nominal_bayar' => 55000,
            'metode_pembayaran' => 'online',
            'tanggal_bayar' => now(),
            'payment_reference' => 'SAV-PROD-001',
            'bukti_pembayaran' => "payment-proofs/savings/{$saving->id}/proof.pdf",
            'status' => 'pending',
        ]);

        $proofRes = $this->get(route('payments.savings.proof', $trx->id));
        $proofRes->assertStatus(200);

        $approvePayRes = $this->post(route('admin.payments.savings.approve', $trx->id));
        $approvePayRes->assertSessionHas('success');
        $this->assertEquals('success', $trx->fresh()->status);

        // 5. Mark notification as read via admin guard
        $notif = Notification::create([
            'user_id' => $admin->id,
            'type' => 'system',
            'title' => 'Test Admin Notif',
            'message' => 'Test',
            'is_read' => false,
        ]);
        $notifRes = $this->post(route('notifications.read', $notif->id));
        $notifRes->assertRedirect();
        $this->assertTrue((bool) $notif->fresh()->is_read);
    }

    public function test_demo_credentials_and_simulation_endpoints_are_removed(): void
    {
        // Portal login pages must not contain demo credentials or auto-fill buttons
        foreach (['/finance/login', '/karyawan/login', '/kasir/login'] as $url) {
            $res = $this->get($url);
            $res->assertStatus(200);
            $res->assertDontSee('Akun Demo');
            $res->assertDontSee('Isi Otomatis Kredensial Demo');
        }

        // Homepage modal must not leak demo credentials
        $homeRes = $this->get('/');
        $homeRes->assertStatus(200);
        $homeRes->assertDontSee('Akun Demo:');
        $homeRes->assertDontSee('password123');

        // Prototype static pages and helper must not exist
        $this->assertFileDoesNotExist(public_path('pages/dashboard.html'));
        $this->assertFileDoesNotExist(base_path('helper.html'));

        // Karyawan simulation route must not exist
        $karyawan = $this->createUserWithRole('karyawan', 'karyawan.prod@kopin.id');
        $this->actingAs($karyawan, 'karyawan');
        $simRes = $this->post('/karyawan/simulate-payroll-cut');
        $simRes->assertStatus(404);
    }

    public function test_login_endpoints_enforce_rate_limiting(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->post('/admin/login', [
                'email' => 'wrong@kopin.id',
                'password' => 'wrong',
            ]);
        }

        $throttled = $this->post('/admin/login', [
            'email' => 'wrong@kopin.id',
            'password' => 'wrong',
        ]);
        $throttled->assertStatus(429);
    }
}
