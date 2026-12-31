{{--
  Shared ghost skeleton rows for Office Intake client-side tables.
  Params:
    $cols: list of widths (e.g. ['40px', '130px', '52px', '72%', '86px', '96px', '42px'])
    $rows: number of skeleton rows (default 6)
    $xShow: Alpine expression (default 'loading')
--}}
@php
    $cols = is_array($cols ?? null) ? $cols : ['42px', '140px', '54px', '70%', '90px', '100px', '46px'];
    $rowCount = max(3, (int) ($rows ?? 6));
    $xShowExpr = (string) ($xShow ?? 'loading');
@endphp
<tbody x-show="{{ $xShowExpr }}" class="ofi-ghost-tbody" aria-hidden="true">
    @for($r = 0; $r < $rowCount; $r++)
        <tr class="ofi-ghost-row">
            @foreach($cols as $ci => $w)
                @php
                    $isWide = str_ends_with((string) $w, '%');
                    $barW = $isWide ? (($r % 2 === 0) ? $w : '58%') : $w;
                @endphp
                <td>
                    <span class="ofi-ghost-bar" style="width:{{ $barW }};"></span>
                </td>
            @endforeach
        </tr>
    @endfor
</tbody>
