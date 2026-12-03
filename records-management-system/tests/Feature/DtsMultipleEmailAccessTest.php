<?php

namespace Tests\Feature;

use App\Services\DtsEmailAccessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DtsMultipleEmailAccessTest extends TestCase
{
    use DatabaseTransactions;

    public function test_parse_emails_splits_deduplicates_and_detects_invalid(): void
    {
        $parsed = DtsEmailAccessService::parseEmails('Alice@CSPC.edu.ph, bob@gmail.com; alice@cspc.edu.ph not-an-email');

        $this->assertSame(['alice@cspc.edu.ph', 'bob@gmail.com'], $parsed['valid']);
        $this->assertSame(['not-an-email'], $parsed['invalid']);
    }

    public function test_sync_and_authorize_multiple_emails_for_transaction(): void
    {
        $this->assertTrue(Schema::hasTable('dts_transaction_email_access'));

        $txId = 'TXN-MULTI-EMAIL-TEST-' . uniqid();
        $primaryId = DtsEmailAccessService::syncEmailsForTransaction($txId, [
            'first.user@cspc.edu.ph',
            'second.user@gmail.com',
            'third.user@yahoo.com',
        ]);

        $this->assertNotNull($primaryId);

        $emails = DtsEmailAccessService::getEmailsForTransaction($txId, $primaryId);
        $this->assertCount(3, $emails);
        $this->assertContains('first.user@cspc.edu.ph', $emails);
        $this->assertContains('second.user@gmail.com', $emails);
        $this->assertContains('third.user@yahoo.com', $emails);

        // All 3 emails are authorized (case-insensitive), outsiders are rejected
        $this->assertTrue(DtsEmailAccessService::isEmailAuthorized($txId, 'FIRST.USER@CSPC.EDU.PH', $primaryId));
        $this->assertTrue(DtsEmailAccessService::isEmailAuthorized($txId, 'second.user@gmail.com', $primaryId));
        $this->assertTrue(DtsEmailAccessService::isEmailAuthorized($txId, 'third.user@yahoo.com', $primaryId));
        $this->assertFalse(DtsEmailAccessService::isEmailAuthorized($txId, 'intruder@example.com', $primaryId));

        // Removing an email revokes its access
        $newPrimaryId = DtsEmailAccessService::syncEmailsForTransaction($txId, [
            'second.user@gmail.com',
        ]);
        $this->assertFalse(DtsEmailAccessService::isEmailAuthorized($txId, 'first.user@cspc.edu.ph', $newPrimaryId));
        $this->assertTrue(DtsEmailAccessService::isEmailAuthorized($txId, 'second.user@gmail.com', $newPrimaryId));
    }

    public function test_legacy_single_email_fk_remains_authorized(): void
    {
        $legacyId = (int) DB::table('dts_email_access')->insertGetId([
            'email'        => 'legacy.only@cspc.edu.ph',
            'is_active'    => true,
            'date_created' => now(),
        ]);

        $txId = 'TXN-LEGACY-ONLY-' . uniqid();
        $this->assertTrue(DtsEmailAccessService::isEmailAuthorized($txId, 'legacy.only@cspc.edu.ph', $legacyId));
        $this->assertFalse(DtsEmailAccessService::isEmailAuthorized($txId, 'someone.else@cspc.edu.ph', $legacyId));
    }
}
