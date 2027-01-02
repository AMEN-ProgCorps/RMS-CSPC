<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BackupService;
use App\Services\DcsCopyRequestService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class DcsCopyRequestTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('dcs_copy_requests')) {
            $this->artisan('migrate', [
                '--path' => 'database/migrations/2027_01_02_000001_create_dcs_copy_requests_tables.php',
                '--force' => true,
            ]);
        }
    }

    public function test_client_suggested_password_and_random_password_formats(): void
    {
        $pwd = DcsCopyRequestService::clientSuggestedPassword(
            'nibermundo@my.cspc.edu.ph',
            'CCS',
            '2027-01-02 18:30:00'
        );
        $this->assertSame('nibermuCCS20270102', $pwd);

        $rand = DcsCopyRequestService::randomStrongPassword();
        $this->assertMatchesRegularExpression('/^CSPC-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $rand);
    }

    public function test_backup_service_covers_copy_request_tables(): void
    {
        $this->assertTrue(Schema::hasTable('dcs_copy_requests'));
        $this->assertTrue(Schema::hasTable('dcs_copy_request_logs'));

        $ref = new \ReflectionClass(BackupService::class);
        $src = file_get_contents($ref->getFileName());
        $this->assertStringContainsString("'dcs_copy_requests'", (string) $src);
        $this->assertStringContainsString("'dcs_copy_request_logs'", (string) $src);
    }

    public function test_soft_copy_aes256_encryption_covert_fingerprint_and_forensic_trace(): void
    {
        $user = User::query()->first();
        $this->assertNotNull($user, 'Expected at least one user in database for test.');
        $this->actingAs($user);

        // Create a real sample PDF in local storage
        $sampleRelPath = 'dcs-test-scans/sample_' . uniqid() . '.pdf';
        $pdf = new Fpdi();
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 14);
        $pdf->Cell(0, 10, 'CSPC Controlled Document Sample', 0, 1);
        Storage::disk('local')->put($sampleRelPath, $pdf->Output('S'));

        $refNo = 'CCR-TEST-' . random_int(10000, 99999);
        $reqId = (int) DB::table('dcs_copy_requests')->insertGetId([
            'reference_no' => $refNo,
            'registration_id' => 999999,
            'document_no' => 'CSPC-TEST-001',
            'document_title' => 'Sample Controlled Policy',
            'revision_no' => '0',
            'document_type_label' => 'Internal',
            'scanned_path_snapshot' => $sampleRelPath,
            'office_id' => (int) ($user->details?->office_id ?? 1),
            'office_code' => 'CCS',
            'office_name' => 'College of Computer Studies',
            'requested_by_user_id' => (int) $user->id,
            'requested_by_name' => 'Test Requester',
            'requested_by_email' => 'nibermundo@my.cspc.edu.ph',
            'reason' => DcsCopyRequestService::REASON_LOST,
            'incident_details' => 'Lost physical copy during office transfer.',
            'copy_format' => DcsCopyRequestService::FORMAT_SOFT,
            'status' => DcsCopyRequestService::STATUS_PENDING,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tmpVerifyPdf = storage_path('app/private/tmp_verify_' . $reqId . '.pdf');

        try {
            // 1. Admin approves soft copy (default client password format)
            DcsCopyRequestService::approveSoftCopy($reqId, [
                'access_scope' => DcsCopyRequestService::SCOPE_REQUESTER_ONLY,
                'expiry_days' => 14,
                'max_downloads' => 3,
                'allow_print' => true,
            ]);

            $row = DB::table('dcs_copy_requests')->where('id', $reqId)->first();
            $this->assertSame(DcsCopyRequestService::STATUS_RELEASED, $row->status);
            $this->assertNotEmpty($row->password_encrypted);
            $expectedPwd = DcsCopyRequestService::clientSuggestedPassword(
                'nibermundo@my.cspc.edu.ph',
                'CCS',
                (string) $row->created_at
            );
            $this->assertNotSame($expectedPwd, $row->password_encrypted);
            $this->assertSame($expectedPwd, Crypt::decryptString($row->password_encrypted));

            // 2. Requester reveals password (logged)
            $revealed = DcsCopyRequestService::revealPassword($reqId);
            $this->assertSame($expectedPwd, $revealed);

            // 3. Requester downloads AES-256 protected + covertly fingerprinted PDF
            $download = DcsCopyRequestService::buildProtectedPdfDownload($reqId);
            $this->assertStringStartsWith('%PDF-', $download['bytes']);
            $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/', $download['fingerprint_code']);

            file_put_contents($tmpVerifyPdf, $download['bytes']);

            // Verify pdfinfo rejects opening without password (proves real PDF encryption!)
            $noPwdProc = new Process(['pdfinfo', $tmpVerifyPdf]);
            $noPwdProc->run();
            $this->assertFalse($noPwdProc->isSuccessful(), 'Encrypted PDF should require password in pdfinfo.');

            // Verify pdfinfo succeeds with the issued password
            $withPwdProc = new Process(['pdfinfo', '-upw', $expectedPwd, $tmpVerifyPdf]);
            $withPwdProc->run();
            $this->assertTrue($withPwdProc->isSuccessful(), 'Encrypted PDF should unlock with issued password.');
            $this->assertStringContainsString('Encrypted:       yes', $withPwdProc->getOutput());

            // 4. Forensic Trace by uploaded PDF metadata
            $traceByPdf = DcsCopyRequestService::traceLeakedPdf($tmpVerifyPdf, null, $expectedPwd);
            $this->assertNotNull($traceByPdf);
            $this->assertTrue($traceByPdf['found']);
            $this->assertSame($download['fingerprint_code'], $traceByPdf['fingerprint_code']);
            $this->assertSame($refNo, $traceByPdf['request']['reference_no']);

            // 5. Forensic Trace by 8-char corner micro-code (simulating printed/scanned copy)
            $traceByCode = DcsCopyRequestService::traceLeakedPdf(null, $download['fingerprint_code']);
            $this->assertNotNull($traceByCode);
            $this->assertTrue($traceByCode['found']);
            $this->assertSame($refNo, $traceByCode['request']['reference_no']);

            // 6. Revocation immediately blocks access
            DcsCopyRequestService::revokeSoftCopy($reqId, 'Superseded by newer revision.');
            $revokedRow = DB::table('dcs_copy_requests')->where('id', $reqId)->first();
            $this->assertSame(DcsCopyRequestService::STATUS_REVOKED, $revokedRow->status);
            $this->assertFalse(DcsCopyRequestService::canUserAccessSoftCopy($revokedRow, $user));
        } finally {
            @unlink($tmpVerifyPdf);
            Storage::disk('local')->delete($sampleRelPath);
            DB::table('dcs_copy_request_logs')->where('copy_request_id', $reqId)->delete();
            DB::table('dcs_copy_requests')->where('id', $reqId)->delete();
        }
    }
}
