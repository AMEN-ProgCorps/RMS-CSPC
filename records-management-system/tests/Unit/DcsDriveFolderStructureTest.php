<?php

namespace Tests\Unit;

use App\Services\DocumentStorageService;
use Tests\TestCase;

class DcsDriveFolderStructureTest extends TestCase
{
    public function test_drf_dcn_and_distribution_route_to_year_and_lifecycle_folders(): void
    {
        $this->assertSame(
            'DCS/DCC_ECOPY/DCC_DRF_ECOPY/2025_DRF_ECOPY/2025-06-01_DRF_INT_Policy_Rev0.pdf',
            DocumentStorageService::buildDccRelativePath('drf', '2025-06-01_DRF_INT_Policy_Rev0.pdf', ['date' => '2025-06-01', 'lifecycle' => 'latest'])
        );

        $this->assertSame(
            'DCS/DCC_ECOPY/DCC_DCN_ECOPY/2025_DCN_ECOPY/SUPERSEDED/2025-06-01_DCN_INT_Policy_Rev1.pdf',
            DocumentStorageService::buildDccRelativePath('dcn', '2025-06-01_DCN_INT_Policy_Rev1.pdf', ['date' => 'Jun 1, 2025', 'lifecycle' => 'superseded'])
        );

        $this->assertSame(
            'DCS/DCC_ECOPY/DCC_D&R_ECOPY/2024_D&R_ECOPY/OBSOLETE/2024-03-10_D&R_Policy_Rev0.pdf',
            DocumentStorageService::buildDccRelativePath('distribution', '2024-03-10_D&R_Policy_Rev0.pdf', ['date' => '03/10/2024', 'lifecycle' => 'obsolete'])
        );
    }

    public function test_docinfo_internal_external_and_internal_forms_have_no_year_folder(): void
    {
        $this->assertSame(
            'DCS/DCC_ECOPY/DCC_DOCINFO_ECOPY/INTERNAL_DOCINFO_ECOPY/LATEST_INTERNAL_DOCINFO_ECOPY/doc.pdf',
            DocumentStorageService::buildDccRelativePath('masterlist', 'doc.pdf', ['group' => 'internal_docs', 'date' => '2025-01-15', 'lifecycle' => 'latest'])
        );

        $this->assertSame(
            'DCS/DCC_ECOPY/DCC_DOCINFO_ECOPY/INTERNALFORMS_DOCINFO_ECOPY/OBSOLETE_INTERNALFORMS_DOCINFO_ECOPY/doc.pdf',
            DocumentStorageService::buildDccRelativePath('masterlist', 'doc.pdf', ['group' => 'internal_forms', 'lifecycle' => 'obsolete'])
        );

        $this->assertSame(
            'DCS/DCC_ECOPY/DCC_DOCINFO_ECOPY/EXTERNAL_DOCINFO_ECOPY/SUPERSEDED_EXTERNAL_DOCINFO_ECOPY/doc.pdf',
            DocumentStorageService::buildDccRelativePath('masterlist', 'doc.pdf', ['group' => 'external_docs', 'lifecycle' => 'superseded'])
        );
    }

    public function test_forms_and_logbooks_route_by_cluster_then_office(): void
    {
        $this->assertSame(
            'DCS/DCC_ECOPY/DCC_DOCINFO_ECOPY/FORMS_DOCINFO_ECOPY/ADMINISTRATIVE CLUSTER/RECORDS AND FREEDOM OF INFORMATION/LATEST_FORMS_DOCINFO_ECOPY/form.pdf',
            DocumentStorageService::buildDccRelativePath('masterlist', 'form.pdf', [
                'group' => 'forms',
                'lifecycle' => 'latest',
                'cluster' => 'ADMINISTRATIVE CLUSTER',
                'office_name' => 'RECORDS AND FREEDOM OF INFORMATION',
            ])
        );

        $this->assertSame(
            'DCS/DCC_ECOPY/DCC_DOCINFO_ECOPY/LOGBOOKS_DOCINFO_ECOPY/ACADEMIC CLUSTER/COLLEGE OF COMPUTER STUDIES/OBSOLETE_LOGBOOKS_DOCINFO_ECOPY/lb.pdf',
            DocumentStorageService::buildDccRelativePath('masterlist', 'lb.pdf', [
                'group' => 'logbooks',
                'lifecycle' => 'obsolete',
                'cluster' => 'ACADEMIC CLUSTER',
                'office_name' => 'COLLEGE OF COMPUTER STUDIES',
            ])
        );
    }

    public function test_masterlist_reports_route_by_type_and_year_and_other_reports_stay_in_generated_reports(): void
    {
        $this->assertSame(
            'DCS/DCC_MASTERLIST/INTERNAL_MASTERLIST/2025_INTERNAL_MASTERLIST/report.pdf',
            DocumentStorageService::buildDccRelativePath('generated_reports', 'report.pdf', [
                'masterlist_group' => 'internal',
                'date' => 'Dec 31, 2025',
            ])
        );

        $this->assertSame(
            'DCS/DCC_MASTERLIST/FORMS_MASTERLIST/2026_FORMS_MASTERLIST/report.pdf',
            DocumentStorageService::buildDccRelativePath('generated_reports', 'report.pdf', [
                'masterlist_group' => 'forms',
                'date' => '2026-06-01',
            ])
        );

        $this->assertSame(
            'DCS/DCC_GENERATED_REPORTS/opcr.pdf',
            DocumentStorageService::buildDccRelativePath('generated_reports', 'opcr.pdf', ['date' => '2026-06-01'])
        );

        $this->assertSame(
            'DCS/DCC_STAMPED_DOCUMENTS/stamped.pdf',
            DocumentStorageService::buildDccRelativePath('masterlist', 'stamped.pdf', ['kind' => 'stamped'])
        );
    }

    public function test_generated_report_and_masterlist_filename_conventions(): void
    {
        $this->assertSame(
            '2026-12-06_MASTERLIST_INT_Document_Masterlist_Internal.pdf',
            DocumentStorageService::buildGeneratedReportFilename([
                'category' => 'masterlist',
                'sub_category' => 'internal',
                'title' => 'Document Masterlist — Internal',
                'date_to' => '2026-12-06',
            ], 'pdf')
        );

        $this->assertSame(
            '2026-12-06_MASTERLIST_F_Document_Masterlist_Forms.csv',
            DocumentStorageService::buildGeneratedReportFilename([
                'category' => 'masterlist',
                'sub_category' => 'forms',
                'title' => 'Document Masterlist — Forms',
                'date_to' => '2026-12-06',
            ], 'csv')
        );

        $this->assertSame(
            '2026-12-06_RPT_MONITORING_Monitoring_Reports_Internal_Documents.pdf',
            DocumentStorageService::buildGeneratedReportFilename([
                'category' => 'monitoring',
                'title' => 'Monitoring Reports — Internal Documents',
                'date_to' => '2026-12-06',
            ], 'pdf')
        );

        $this->assertSame(
            '2026-12-06_RPT_OPCR_Opcr_Updating_Of_Masterlist.pdf',
            DocumentStorageService::buildGeneratedReportFilename([
                'category' => 'opcr',
                'title' => 'OPCR — Updating of Masterlist',
                'date_to' => '2026-12-06',
            ], 'pdf')
        );
    }
}
