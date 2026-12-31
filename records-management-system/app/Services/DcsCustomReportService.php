<?php

namespace App\Services;

use App\Helpers\RegisterPersistHelper;
use App\Helpers\RegisterQueryHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shared 40-column Custom Report builder & exporter (Preview, Excel, PDF)
 * used by Generate Report → Others (/dcs/reports/others).
 */
class DcsCustomReportService
{
    /**
     * @return array{headers: list<string>, groups: array<string, list<int>>}
     */
    public static function catalog(): array
    {
        return [
            'headers' => [
                'Item No.',
                'Category',
                'Document No.',
                'Rev.',
                'Document Title',
                'Effectivity Date',
                'Originator',
                'Pages',
                'Status',
                'PDF File',
                'Source Unit',
                'Related Docs',
                'Courses',
                'Approval No.',
                'Approval Date',
                'Deadline Date',
                'Day Diff',
                'ML Receipt Date',
                'ML Receipt Time',
                'ML Registered Date',
                'ML Registered Time',
                'Time Spent (mins)',
                'DCN No.',
                'DCN Date',
                'DCN Receipt Date',
                'DCN Receipt Time',
                'Purpose of Revision',
                'Scanned DCN',
                'DRF No.',
                'DRF Date',
                'DRF Receipt Date',
                'DRF Receipt Time',
                'Scanned DRF',
                'Dist. On File Date',
                'Dist. On File Time',
                'Dist. Actual Date',
                'Dist. Actual Time',
                'Receiving Office(s)',
                'Scanned Dist.',
                'Retrieved Office(s)',
            ],
            'groups' => [
                'Document Information' => [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
                'Masterlist & Approval' => [13, 14, 15, 16, 17, 18, 19, 20, 21],
                'DCN Details' => [22, 23, 24, 25, 26, 27],
                'DRF Details' => [28, 29, 30, 31, 32],
                'Distribution & Retrieval' => [33, 34, 35, 36, 37, 38, 39],
            ],
        ];
    }

    /**
     * Build preview / export payload using the active Generate Report → Others filters.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $config
     * @return array{error?: string, title?: string, generatedAt?: string, filterSummary?: string, headers?: list<string>, rows?: list<array{is_child: bool, cells: list<string>}>, totalRows?: int}
     */
    public static function buildPayload(array $filters, array $config, ?int $limitRows = null): array
    {
        $catalog = self::catalog();
        $allHeaders = $catalog['headers'];
        $maxIdx = count($allHeaders) - 1;
        $rawCols = is_array($config['columns'] ?? null) ? $config['columns'] : [0, 2, 3, 4, 5, 6, 8, 10];
        $selected = array_values(array_unique(array_filter(
            array_map('intval', $rawCols),
            fn (int $idx) => $idx >= 0 && $idx <= $maxIdx
        )));
        sort($selected);

        if ($selected === []) {
            return ['error' => 'Select at least one column to generate the report.'];
        }

        $includeRevisions = (bool) ($config['includeRevisions'] ?? true);
        $revFilter = strtolower(trim((string) ($filters['revisionStatus'] ?? 'all')));
        $dateFrom = trim((string) ($filters['dateFrom'] ?? ''));
        $dateTo = trim((string) ($filters['dateTo'] ?? ''));
        $originator = trim((string) ($filters['originator'] ?? ''));
        $sourceUnit = trim((string) ($filters['sourceUnit'] ?? ''));
        $revNo = trim((string) ($filters['revNo'] ?? ''));
        $subTypeIds = array_values(array_filter(array_map('intval', (array) ($filters['subTypeIds'] ?? []))));
        $docTypeSlugs = array_values(array_filter(array_map(
            fn ($s) => strtolower(trim((string) $s)),
            (array) ($config['docTypes'] ?? [])
        )));

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id');

        RegisterQueryHelper::applyNotDeleted($query, 'dr');
        RegisterQueryHelper::applyExcludeDrafts($query, 'dr');

        if ($docTypeSlugs !== []) {
            $parentMap = RegisterQueryHelper::parentTypeIdMap();
            $typeIds = [];
            foreach ($docTypeSlugs as $slug) {
                if (! empty($parentMap[$slug])) {
                    $typeIds[] = (int) $parentMap[$slug];
                }
            }
            $typeIds = array_values(array_unique(array_filter($typeIds)));
            if ($typeIds !== []) {
                $query->whereIn('dr.doc_type_id', $typeIds);
            }
        }

        if ($subTypeIds !== []) {
            $query->where(function ($q) use ($subTypeIds) {
                $q->whereIn('dr.sub_type_id', $subTypeIds)
                    ->orWhereIn('dr.doc_type_id', $subTypeIds);
            });
        }

        if ($revFilter !== '' && $revFilter !== 'all' && RegisterQueryHelper::supportsRevisionStatus()) {
            $query->whereRaw('LOWER(COALESCE(ml.revision_status, ?)) = ?', ['latest', $revFilter]);
        } elseif (! $includeRevisions && RegisterQueryHelper::supportsRevisionStatus()) {
            $query->where(function ($q) {
                $q->whereNull('ml.revision_status')
                    ->orWhere('ml.revision_status', '')
                    ->orWhereRaw('LOWER(ml.revision_status) = ?', ['latest']);
            });
        }

        if ($revNo !== '' && is_numeric($revNo)) {
            $query->where('ml.revise_no', (int) $revNo);
        }

        if ($dateFrom !== '') {
            $query->whereDate('ml.effectivity_date', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $query->whereDate('ml.effectivity_date', '<=', $dateTo);
        }

        if ($originator !== '') {
            $like = '%' . $originator . '%';
            $query->where(function ($q) use ($like) {
                RegisterQueryHelper::applyMasterlistOriginatorFilter($q, 'ml', $like, false, false);
            });
        }

        if ($sourceUnit !== '' && ctype_digit($sourceUnit) && Schema::hasTable('dcs_masterlist_source_offices')) {
            $officeId = (int) $sourceUnit;
            $query->whereExists(function ($q) use ($officeId) {
                $q->select(DB::raw(1))
                    ->from('dcs_masterlist_source_offices as so')
                    ->whereColumn('so.masterlist_id', 'ml.id')
                    ->where('so.office_id', $officeId);
            });
        }

        $mlRows = $query
            ->orderBy('dt.doc_type_name')
            ->orderBy('ml.doc_no')
            ->orderByDesc('ml.revise_no')
            ->select('ml.*', 'ml.id as ml_id', 'dt.doc_type_name')
            ->get();

        $totalRows = $mlRows->count();
        $slice = $limitRows !== null ? $mlRows->take($limitRows) : $mlRows;

        $mlIds = $slice->pluck('ml_id')->map(fn ($v) => (int) $v)->all();
        $reqIds = $slice->pluck('request_id')->map(fn ($v) => (int) $v)->all();

        $officeTbl = Schema::hasTable('sys_office') ? 'sys_office' : 'office';

        // Originators (pivot table + direct originator_id fallback)
        $origMap = [];
        if ($mlIds !== [] && Schema::hasTable('dcs_originators')) {
            if (Schema::hasTable('dcs_masterlist_originators')) {
                $moRows = DB::table('dcs_masterlist_originators as mo')
                    ->join('dcs_originators as o', 'o.id', '=', 'mo.originator_id')
                    ->whereIn('mo.masterlist_id', $mlIds)
                    ->orderBy('mo.id')
                    ->select('mo.masterlist_id', 'o.originator_name')
                    ->get();
                foreach ($moRows as $mor) {
                    $nm = trim((string) ($mor->originator_name ?? ''));
                    if ($nm !== '') {
                        $origMap[(int) $mor->masterlist_id][] = $nm;
                    }
                }
            }
            $directOrigIds = $slice->pluck('originator_id')->filter()->map(fn ($v) => (int) $v)->unique()->values()->all();
            if ($directOrigIds !== []) {
                $directNames = DB::table('dcs_originators')
                    ->whereIn('id', $directOrigIds)
                    ->pluck('originator_name', 'id');
                foreach ($slice as $ml) {
                    $mid = (int) $ml->ml_id;
                    $oid = (int) ($ml->originator_id ?? 0);
                    if (empty($origMap[$mid]) && $oid > 0 && isset($directNames[$oid])) {
                        $nm = trim((string) $directNames[$oid]);
                        if ($nm !== '') {
                            $origMap[$mid][] = $nm;
                        }
                    }
                }
            }
        }

        // Source units
        $sourceMap = [];
        if ($mlIds !== [] && Schema::hasTable('dcs_masterlist_source_offices')) {
            $srcRows = DB::table('dcs_masterlist_source_offices as so')
                ->join($officeTbl . ' as o', 'o.id', '=', 'so.office_id')
                ->whereIn('so.masterlist_id', $mlIds)
                ->select('so.masterlist_id', 'o.office_name')
                ->get();
            foreach ($srcRows as $sr) {
                $sourceMap[(int) $sr->masterlist_id][] = trim((string) $sr->office_name);
            }
        }

        // Related docs
        $relatedMap = [];
        if ($mlIds !== [] && Schema::hasTable('dcs_masterlist_related_docs')) {
            $relRows = DB::table('dcs_masterlist_related_docs as rd')
                ->join('dcs_masterlist_registration as rml', 'rml.id', '=', 'rd.related_doc_id')
                ->whereIn('rd.masterlist_id', $mlIds)
                ->select('rd.masterlist_id', 'rml.doc_title', 'rml.doc_no')
                ->get();
            foreach ($relRows as $rr) {
                $lbl = trim((string) ($rr->doc_title ?: $rr->doc_no));
                if ($lbl !== '') {
                    $relatedMap[(int) $rr->masterlist_id][] = $lbl;
                }
            }
        }

        // Approval
        $approvalMap = [];
        if ($reqIds !== [] && Schema::hasTable('dcs_approval_records')) {
            $appRows = DB::table('dcs_approval_records')->whereIn('request_id', $reqIds)->get();
            foreach ($appRows as $ar) {
                $approvalMap[(int) $ar->request_id] = $ar;
            }
        }

        // DCN
        $dcnMap = [];
        $dcnPurposeMap = [];
        if ($reqIds !== [] && Schema::hasTable('dcs_document_change_notice')) {
            $dcnRows = DB::table('dcs_document_change_notice')->whereIn('request_id', $reqIds)->get();
            foreach ($dcnRows as $d) {
                $dcnMap[(int) $d->request_id] = $d;
            }
            $dcnIds = $dcnRows->pluck('id')->map(fn ($v) => (int) $v)->all();
            if ($dcnIds !== [] && Schema::hasTable('dcs_doc_revision') && Schema::hasColumn('dcs_doc_revision', 'brief_purpose')) {
                $revRows = DB::table('dcs_doc_revision')->whereIn('dcn_id', $dcnIds)->get(['dcn_id', 'brief_purpose']);
                foreach ($revRows as $rv) {
                    $p = trim((string) ($rv->brief_purpose ?? ''));
                    if ($p !== '') {
                        $dcnPurposeMap[(int) $rv->dcn_id][] = $p;
                    }
                }
            }
        }

        // DRF
        $drfMap = [];
        if ($reqIds !== [] && Schema::hasTable('dcs_document_request_form')) {
            $drfRows = DB::table('dcs_document_request_form')->whereIn('request_id', $reqIds)->get();
            foreach ($drfRows as $df) {
                $drfMap[(int) $df->request_id] = $df;
            }
        }

        // Distribution
        $distMap = [];
        $distOfficesMap = [];
        if ($reqIds !== [] && Schema::hasTable('dcs_document_distribution')) {
            $distRows = DB::table('dcs_document_distribution')->whereIn('request_id', $reqIds)->get();
            foreach ($distRows as $ds) {
                $distMap[(int) $ds->request_id] = $ds;
            }
            $distIds = $distRows->pluck('id')->map(fn ($v) => (int) $v)->all();
            if ($distIds !== [] && Schema::hasTable('dcs_distribution_offices')) {
                $doRows = DB::table('dcs_distribution_offices as do')
                    ->join($officeTbl . ' as o', 'o.id', '=', 'do.office_id')
                    ->whereIn('do.distribution_id', $distIds)
                    ->select('do.distribution_id', 'o.office_name')
                    ->get();
                foreach ($doRows as $dor) {
                    $distOfficesMap[(int) $dor->distribution_id][] = trim((string) $dor->office_name);
                }
            }
        }

        // Retrieval
        $retOfficesMap = [];
        if ($reqIds !== [] && Schema::hasTable('dcs_document_retrieval') && Schema::hasTable('dcs_retrieval_offices')) {
            $retRows = DB::table('dcs_document_retrieval as rt')
                ->join('dcs_retrieval_offices as ro', 'ro.retrieval_id', '=', 'rt.id')
                ->join($officeTbl . ' as o', 'o.id', '=', 'ro.office_id')
                ->whereIn('rt.request_id', $reqIds)
                ->select('rt.request_id', 'o.office_name')
                ->get();
            foreach ($retRows as $rr) {
                $retOfficesMap[(int) $rr->request_id][] = trim((string) $rr->office_name);
            }
        }

        $fmtDate = static function (?string $v): string {
            $v = trim((string) $v);
            if ($v === '') {
                return '';
            }
            try {
                return Carbon::parse($v)->format('M d, Y');
            } catch (\Throwable) {
                return $v;
            }
        };

        $headers = array_map(fn (int $idx) => $allHeaders[$idx], $selected);
        $rows = [];
        $item = 1;
        foreach ($slice as $ml) {
            $mlId = (int) $ml->ml_id;
            $reqId = (int) $ml->request_id;
            $statusRaw = strtolower(trim((string) ($ml->revision_status ?? 'latest'))) ?: 'latest';
            $isChild = $statusRaw !== 'latest';

            $app = $approvalMap[$reqId] ?? null;
            $dcn = $dcnMap[$reqId] ?? null;
            $drf = $drfMap[$reqId] ?? null;
            $dist = $distMap[$reqId] ?? null;

            $dayDiff = '';
            if (! empty($ml->deadline) && ! empty($ml->doc_registered_date)) {
                try {
                    $dayDiff = (string) Carbon::parse($ml->deadline)->diffInDays(Carbon::parse($ml->doc_registered_date), false);
                } catch (\Throwable) {
                    $dayDiff = '';
                }
            }

            $origText = implode(', ', array_unique($origMap[$mlId] ?? []));
            if ($origText === '' && ! empty($ml->originator_name)) {
                $origText = trim((string) $ml->originator_name);
            }

            $full = [
                (string) $item,
                (string) ($ml->doc_type_name ?? ''),
                (string) ($ml->doc_no ?? ''),
                (string) ($ml->revise_no ?? '0'),
                (string) ($ml->doc_title ?? ''),
                $fmtDate($ml->effectivity_date ?? null),
                $origText,
                (string) ($ml->no_pages ?? ''),
                ucfirst($statusRaw),
                ! empty($ml->scanned_masterlist) ? 'Uploaded' : '',
                implode(', ', array_unique($sourceMap[$mlId] ?? [])),
                implode(', ', array_unique($relatedMap[$mlId] ?? [])),
                '',
                (string) ($app->approval_no ?? ''),
                $fmtDate($app->approval_date ?? null),
                $fmtDate($ml->deadline ?? null),
                $dayDiff,
                $fmtDate($ml->doc_receipt_date ?? null),
                (string) ($ml->doc_receipt_time ?? ''),
                $fmtDate($ml->doc_registered_date ?? null),
                (string) ($ml->doc_registered_time ?? ''),
                $ml->time_spent !== null ? (string) $ml->time_spent : '',
                (string) ($dcn->dcn_no ?? ''),
                $fmtDate($dcn->notice_date ?? null),
                $fmtDate($dcn->dcn_receipt_date ?? null),
                (string) ($dcn->dcn_receipt_time ?? ''),
                $dcn ? implode('; ', $dcnPurposeMap[(int) $dcn->id] ?? []) : '',
                ! empty($dcn->scanned_dcn) ? 'Uploaded' : '',
                (string) ($drf->drf_no ?? ''),
                $fmtDate($drf->drf_date ?? null),
                $fmtDate($drf->drf_receipt_date ?? null),
                (string) ($drf->drf_receipt_time ?? ''),
                ! empty($drf->scanned_drf) ? 'Uploaded' : '',
                $fmtDate($dist->doc_distribution_date_file ?? null),
                (string) ($dist->doc_distribution_time_file ?? ''),
                $fmtDate($dist->doc_distribution_date_actual ?? null),
                (string) ($dist->doc_distribution_time_actual ?? ''),
                $dist ? implode(', ', array_unique($distOfficesMap[(int) $dist->id] ?? [])) : '',
                ! empty($dist->scanned_distribution) ? 'Uploaded' : '',
                implode(', ', array_unique($retOfficesMap[$reqId] ?? [])),
            ];

            $rows[] = [
                'is_child' => $isChild,
                'masterlist_note' => trim((string) ($ml->masterlist_note ?? '')),
                'cells' => array_map(fn (int $idx) => (string) ($full[$idx] ?? ''), $selected),
            ];
            $item++;
        }

        $title = trim((string) ($config['title'] ?? '')) !== ''
            ? trim((string) $config['title'])
            : 'DOCUMENT MASTERLIST';

        $filterParts = [];
        if (! empty($filters['periodLabel'])) {
            $filterParts[] = 'Period: ' . $filters['periodLabel'];
        }
        if ($revFilter !== '' && $revFilter !== 'all') {
            $filterParts[] = 'Revision: ' . ucfirst($revFilter);
        }
        if ($originator !== '') {
            $filterParts[] = 'Originator: ' . $originator;
        }
        if ($revNo !== '') {
            $filterParts[] = 'Rev. No.: ' . $revNo;
        }

        return [
            'title' => $title,
            'generatedAt' => now('Asia/Manila')->format('F d, Y g:i A'),
            'filterSummary' => implode(' · ', $filterParts),
            'headers' => $headers,
            'rows' => $rows,
            'totalRows' => $totalRows,
        ];
    }

    /**
     * Stream Excel (.xls) or DomPDF (.pdf) for the Custom Report.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $config
     */
    public static function export(string $format, array $filters, array $config): ?StreamedResponse
    {
        $format = strtolower(trim($format));
        if (! in_array($format, ['pdf', 'excel'], true)) {
            return null;
        }

        $payload = self::buildPayload($filters, $config, null);
        if (! empty($payload['error'])) {
            return null;
        }

        $title = $payload['title'];
        $generatedAt = $payload['generatedAt'];
        $filterSummary = $payload['filterSummary'];
        $headers = $payload['headers'];
        $rows = $payload['rows'];
        $slug = Str::slug($title) ?: 'dcs-custom-report';

        RegisterPersistHelper::logAdminChange(
            'Generated custom report (' . strtoupper($format) . ') — '
            . count($rows) . ' row(s), ' . count($headers) . ' column(s)'
        );

        if ($format === 'excel') {
            $filename = $slug . '-' . now()->format('Y-m-d') . '.xls';

            return response()->streamDownload(function () use ($title, $generatedAt, $filterSummary, $headers, $rows) {
                echo "\xEF\xBB\xBF";
                echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
                echo '<head><meta charset="UTF-8"><style>';
                echo 'body{font-family:Arial,Calibri,sans-serif;font-size:10pt;}';
                echo 'table{border-collapse:collapse;width:100%;}';
                echo 'th{background:#8db3e2;color:#000000;font-weight:bold;border:1px solid #334155;padding:6px 8px;text-align:left;}';
                echo 'td{border:1px solid #94a3b8;padding:5px 8px;vertical-align:top;mso-number-format:"\@";}';
                echo 'tr.even td{background:#f8fafc;}';
                echo '.org{font-size:10pt;color:#000;border:none;text-align:center;}';
                echo '.org-bold{font-size:10pt;font-weight:bold;color:#000;border:none;text-align:center;}';
                echo '.title{font-size:13pt;font-weight:bold;color:#000;border:none;text-align:center;}';
                echo '.meta{font-size:9pt;color:#475569;border:none;text-align:center;}';
                echo '</style></head><body>';
                $colspan = max(1, count($headers));
                echo '<table>';
                echo '<tr><td class="org" colspan="' . $colspan . '">Republic of the Philippines</td></tr>';
                echo '<tr><td class="org-bold" colspan="' . $colspan . '">CAMARINES SUR POLYTECHNIC COLLEGES</td></tr>';
                echo '<tr><td class="org" colspan="' . $colspan . '">Nabua, Camarines Sur</td></tr>';
                echo '<tr><td style="border:none;border-top:2px solid #0071BC;" colspan="' . $colspan . '">&nbsp;</td></tr>';
                echo '<tr><td class="title" colspan="' . $colspan . '">' . e(mb_strtoupper($title)) . '</td></tr>';
                echo '<tr><td class="meta" colspan="' . $colspan . '">Generated ' . e($generatedAt) . ' · ' . count($rows) . ' record(s)' . ($filterSummary !== '' ? ' · ' . e($filterSummary) : '') . '</td></tr>';
                echo '<tr><td style="border:none;" colspan="' . $colspan . '">&nbsp;</td></tr>';
                echo '<thead><tr>';
                foreach ($headers as $h) {
                    echo '<th>' . e($h) . '</th>';
                }
                echo '</tr></thead><tbody>';
                foreach ($rows as $idx => $r) {
                    echo '<tr' . ($idx % 2 === 1 ? ' class="even"' : '') . '>';
                    $mlNoteRaw = trim((string) ($r['masterlist_note'] ?? ''));
                    $mlNoteFmt = $mlNoteRaw !== ''
                        ? ((str_starts_with($mlNoteRaw, '(') && str_ends_with($mlNoteRaw, ')')) ? $mlNoteRaw : '(' . $mlNoteRaw . ')')
                        : '';
                    foreach ($r['cells'] as $ci => $val) {
                        $hdrLower = mb_strtolower((string) ($headers[$ci] ?? ''));
                        $isTitleCol = str_contains($hdrLower, 'title');
                        $cellHtml = e($val !== '' ? $val : '—');
                        if ($isTitleCol && $mlNoteFmt !== '') {
                            $cellHtml .= ' <span style="color:#dc2626;font-size:9pt;font-weight:400;">' . e($mlNoteFmt) . '</span>';
                        }
                        echo '<td>' . $cellHtml . '</td>';
                    }
                    echo '</tr>';
                }
                echo '</tbody></table></body></html>';
            }, $filename, [
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            ]);
        }

        $logoPath = public_path('images/logo.png');
        $logoSrc = is_file($logoPath)
            ? ('data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath)))
            : '';

        $html = view('pages.dcs.database.custom-report-pdf', [
            'title' => $title,
            'docCode' => trim((string) ($config['docCode'] ?? 'CSPC-F-DCC-03')),
            'asOfLabel' => trim((string) ($config['asOfLabel'] ?? now('Asia/Manila')->format('F j, Y'))),
            'effectivityDate' => trim((string) ($config['effectivityDate'] ?? 'January 2025')),
            'revNo' => trim((string) ($config['revNo'] ?? '4')),
            'docTypes' => array_values(array_filter(array_map('strval', (array) ($config['docTypes'] ?? [])))),
            'generatedAt' => $generatedAt,
            'headers' => $headers,
            'rows' => $rows,
            'logoSrc' => $logoSrc,
        ])->render();

        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $orientation = ($config['orientation'] ?? 'landscape') === 'portrait' ? 'portrait' : 'landscape';
        $paper = match ($config['paperSize'] ?? 'a4') {
            'short' => 'letter',
            'long' => [0, 0, 612, 936],
            'legal' => 'legal',
            default => 'A4',
        };
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();
        $pdfBytes = $dompdf->output();
        $filename = $slug . '-' . now()->format('Y-m-d') . '.pdf';

        return response()->streamDownload(function () use ($pdfBytes) {
            echo $pdfBytes;
        }, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
