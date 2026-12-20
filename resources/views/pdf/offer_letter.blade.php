<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $record['offer_number'] ?? 'Offer Letter' }}</title>
    <style>
        /* Exact 1-inch (72pt) side margins & calibrated top/bottom margins matching original 4-page PDF */
        @page {
            margin: 88pt 72pt 48pt 72pt;
        }
        body {
            font-family: {!! $tpl['body_font_css'] !!};
            font-size: {{ $tpl['body_font_size'] }}pt;
            line-height: 1.22;
            color: #000000;
            margin: 0;
            padding: 0;
        }

        /* Fixed running header on every page (1..4) — NO red wrapper around uploaded logo images */
        .running-header {
            position: fixed;
            top: -64pt;
            left: 0;
            right: 0;
            height: 54pt;
            text-align: {{ $tpl['logo_alignment'] }};
        }
        .uploaded-logo {
            max-height: {{ $tpl['logo_height'] }}px;
            max-width: {{ $tpl['logo_width'] }}px;
            height: auto;
            width: auto;
            display: inline-block;
        }
        .fallback-logo-badge {
            display: inline-block;
            background-color: {{ $tpl['heading_color'] }};
            color: #ffffff;
            padding: 6pt 20pt;
            border-radius: 3.5pt;
            text-align: center;
        }
        .fallback-logo-top {
            font-family: "DejaVu Sans", Helvetica, Arial, sans-serif;
            font-size: 18pt;
            font-weight: bold;
            letter-spacing: 1.3pt;
            line-height: 1.02;
            color: #ffffff;
        }
        .fallback-logo-sub {
            font-family: "DejaVu Sans", Helvetica, Arial, sans-serif;
            font-size: 7pt;
            font-weight: bold;
            letter-spacing: 1.35pt;
            line-height: 1.15;
            color: #ffffff;
        }

        /* Fixed page number at bottom center of every page (1..4) */
        .running-footer {
            position: fixed;
            bottom: -26pt;
            left: 0;
            right: 0;
            text-align: center;
            font-family: {!! $tpl['body_font_css'] !!};
            font-size: 9.5pt;
            color: #000000;
        }
        .running-footer:before {
            content: counter(page);
        }

        .meta-row {
            width: 100%;
            border-collapse: collapse;
            margin: 4pt 0 14pt 0;
        }
        .meta-row td {
            font-family: {!! $tpl['heading_font_css'] !!};
            font-weight: bold;
            font-size: {{ $tpl['body_font_size'] }}pt;
            padding: 0;
        }

        .candidate-block {
            margin: 0 0 16pt 0;
            line-height: 1.24;
        }

        p {
            margin: 0 0 10.5pt 0;
            text-align: left;
        }

        /* Clause table gives exact hanging indent matching original PDF */
        .clause-table {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 10pt 0;
        }
        .clause-num-col {
            width: 21pt;
            vertical-align: top;
            padding: 0;
            font-family: {!! $tpl['heading_font_css'] !!};
            font-size: {{ $tpl['body_font_size'] }}pt;
            font-weight: bold;
        }
        .clause-body-col {
            vertical-align: top;
            padding: 0;
            text-align: left;
        }
        .clause-title {
            font-family: {!! $tpl['heading_font_css'] !!};
            font-size: {{ $tpl['body_font_size'] }}pt;
            font-weight: bold;
        }

        .indent-sub {
            margin: 0 0 10pt 21pt;
            text-align: left;
        }

        .holiday-block {
            margin-left: 36pt;
        }
        .holiday-heading {
            font-family: {!! $tpl['heading_font_css'] !!};
            font-size: {{ $tpl['body_font_size'] }}pt;
            font-weight: bold;
            text-decoration: underline;
            margin: 5pt 0 3pt 0;
        }
        .holiday-item {
            font-family: {!! $tpl['list_font_css'] !!};
            font-size: {{ $tpl['list_font_size'] }}pt;
            line-height: 1.26;
            margin: 0 0 2.5pt 0;
        }

        .page-break {
            page-break-before: always;
        }

        .sig-section {
            font-family: {!! $tpl['signature_font_css'] !!};
            font-size: {{ $tpl['signature_font_size'] }}pt;
        }
        .sig-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12pt;
        }
        .sig-line {
            border-bottom: 0.75pt solid #111827;
            height: 34pt;
            vertical-align: bottom;
            padding-bottom: 3pt;
        }
        .sig-label {
            padding-top: 3pt;
            font-family: {!! $tpl['signature_font_css'] !!};
            font-size: {{ $tpl['signature_font_size'] }}pt;
        }
        .cursive-sig {
            font-family: "Times New Roman", Times, serif;
            font-style: italic;
            font-size: 15.5pt;
            color: #1d4ed8;
        }
        .typed-print {
            font-family: "DejaVu Sans Mono", "Courier New", Courier, monospace;
            font-size: 9.5pt;
            color: #111827;
        }

        .it-title {
            font-family: {!! $tpl['heading_font_css'] !!};
            font-size: {{ $tpl['heading_font_size'] }}pt;
            font-weight: bold;
            text-align: center;
            margin: 6pt 0 13pt 0;
        }
        .it-bullet-table {
            width: 100%;
            border-collapse: collapse;
            margin: 4pt 0 11pt 0;
        }
        .it-bullet-table td {
            font-family: {!! $tpl['list_font_css'] !!};
            font-size: {{ $tpl['list_font_size'] }}pt;
            line-height: 1.24;
            vertical-align: top;
            padding: 0 0 4.5pt 0;
        }
        .it-icon-check {
            width: 18pt;
            padding-left: 34pt !important;
            font-family: "DejaVu Sans", sans-serif !important;
            font-size: 9.5pt !important;
            font-weight: bold;
        }
        .it-icon-square {
            width: 16pt;
            padding-left: 18pt !important;
            font-family: "DejaVu Sans", sans-serif !important;
            font-size: 7.5pt !important;
        }
    </style>
</head>
<body>
    {{-- Running Logo Header & Page Counter on All 4 Pages --}}
    <div class="running-header">
        @if(($tpl['show_logo'] ?? '1') === '1')
            @if(!empty($tpl['logo_path']))
                <img src="{{ $tpl['logo_path'] }}" class="uploaded-logo" alt="Logo">
            @else
                <div class="fallback-logo-badge">
                    <div class="fallback-logo-top">NOOR</div>
                    <div class="fallback-logo-sub">STAFFING GROUP</div>
                </div>
            @endif
        @endif
    </div>

    <div class="running-footer"></div>

    {{-- ==================== PAGE 1 ==================== --}}
    <table class="meta-row">
        <tr>
            <td style="text-align: left;">{{ $tpl['confidential_label'] }}</td>
            <td style="text-align: right; padding-right: 36pt;">{{ $tpl['offer_date_formatted'] }}</td>
        </tr>
    </table>

    <div class="candidate-block">
        <strong>{{ $record['candidate_name'] ?? '' }}</strong><br>
        {!! nl2br(e($tpl['candidate_address_clean'])) !!}<br>
        {{ $record['candidate_email'] ?? '' }}<br>
        {{ $tpl['candidate_phone_clean'] }}
    </div>

    <p style="margin-bottom: 11pt;">{{ $tpl['salutation_prefix'] }}<strong>{{ $tpl['salutation_name'] }}</strong>,</p>

    <p style="margin-bottom: 11pt;">{{ $tpl['intro_p1'] }}</p>
    <p style="margin-bottom: 11pt;">{{ $tpl['intro_p2'] }}</p>

    {{-- (a) Monthly Rate --}}
    <table class="clause-table">
        <tr>
            <td class="clause-num-col">{{ $tpl['clause_a_parts']['num'] }}</td>
            <td class="clause-body-col"><span class="clause-title">{{ $tpl['clause_a_parts']['title'] }}</span> {{ $tpl['clause_a_body'] }}</td>
        </tr>
    </table>
    <p class="indent-sub">{{ $tpl['clause_a_sub1'] }}</p>
    <p class="indent-sub">{{ $tpl['clause_a_sub2'] }}</p>
    <p class="indent-sub" style="margin-bottom: 11pt;">{{ $tpl['clause_a_sub3'] }}</p>

    {{-- (b) Working Hours --}}
    <table class="clause-table">
        <tr>
            <td class="clause-num-col">{{ $tpl['clause_b_parts']['num'] }}</td>
            <td class="clause-body-col"><span class="clause-title">{{ $tpl['clause_b_parts']['title'] }}</span> {{ $tpl['clause_b_body'] }}</td>
        </tr>
    </table>

    {{-- (c) Payment Process --}}
    <table class="clause-table">
        <tr>
            <td class="clause-num-col">{{ $tpl['clause_c_parts']['num'] }}</td>
            <td class="clause-body-col"><span class="clause-title">{{ $tpl['clause_c_parts']['title'] }}</span> {{ $tpl['clause_c_body'] }}</td>
        </tr>
    </table>

    {{-- (d) Performance Reviews --}}
    <table class="clause-table">
        <tr>
            <td class="clause-num-col">{{ $tpl['clause_d_parts']['num'] }}</td>
            <td class="clause-body-col"><span class="clause-title">{{ $tpl['clause_d_parts']['title'] }}</span> {{ $tpl['clause_d_body'] }}</td>
        </tr>
    </table>

    {{-- (e) Paid Leave --}}
    <table class="clause-table" style="margin-bottom: 6pt;">
        <tr>
            <td class="clause-num-col">{{ $tpl['clause_e_parts']['num'] }}</td>
            <td class="clause-body-col"><span class="clause-title">{{ $tpl['clause_e_parts']['title'] }}</span> {{ $tpl['clause_e_body'] }}</td>
        </tr>
    </table>

    <div class="holiday-block">
        <div class="holiday-heading">{{ $tpl['holidays_heading'] }}</div>
        @foreach($tpl['holidays_page1'] as $h)
            <div class="holiday-item">@if($h['bold'])<strong>{{ $h['bold'] }}</strong>@endif{{ $h['rest'] }}</div>
        @endforeach
    </div>

    {{-- ==================== PAGE 2 ==================== --}}
    <div class="page-break"></div>

    <div class="holiday-block" style="margin-top: 6pt;">
        @foreach($tpl['holidays_page2'] as $h)
            <div class="holiday-item" style="margin-bottom: 6pt;">@if($h['bold'])<strong>{{ $h['bold'] }}</strong>@endif{{ $h['rest'] }}</div>
        @endforeach
        @if(!empty($tpl['holidays_extra_pto']))
            <div class="holiday-item" style="margin-top: 4pt;">
                {!! preg_replace('/^(3 Additional Holiday PTO)/i', '<strong>$1</strong>', e($tpl['holidays_extra_pto'])) !!}
            </div>
        @endif
    </div>

    <p class="indent-sub" style="margin-top: 15pt; margin-bottom: 11pt;">{!! preg_replace('/\b(6 month)\b/', '<strong>$1</strong>', e($tpl['clause_e_probation'])) !!}</p>
    @php
        $noticeLines = array_values(array_filter(array_map('trim', explode("\n", $tpl['clause_e_notice']))));
    @endphp
    @if(count($noticeLines) > 0)
        <p class="indent-sub" style="margin-bottom: 13pt;">
            @foreach($noticeLines as $idx => $nLine)
                {{ $nLine }}@if($idx < count($noticeLines) - 1)<br>@endif
            @endforeach
        </p>
    @endif

    {{-- (f) Unpaid Leave --}}
    <table class="clause-table" style="margin-bottom: 12pt;">
        <tr>
            <td class="clause-num-col">{{ $tpl['clause_f_parts']['num'] }}</td>
            <td class="clause-body-col"><span class="clause-title">{{ $tpl['clause_f_parts']['title'] }}</span> {{ $tpl['clause_f_body'] }}</td>
        </tr>
    </table>

    {{-- (g) Work Environment --}}
    <table class="clause-table">
        <tr>
            <td class="clause-num-col">{{ $tpl['clause_g_parts']['num'] }}</td>
            <td class="clause-body-col"><span class="clause-title">{{ $tpl['clause_g_parts']['title'] }}</span> {{ $tpl['clause_g_body'] }}</td>
        </tr>
    </table>
    <p class="indent-sub" style="margin-bottom: 12pt;">{{ $tpl['clause_g_sub1'] }}</p>

    {{-- (h) Outside Employment --}}
    <table class="clause-table">
        <tr>
            <td class="clause-num-col">{{ $tpl['clause_h_parts']['num'] }}</td>
            <td class="clause-body-col"><span class="clause-title">{{ $tpl['clause_h_parts']['title'] }}</span> {{ $tpl['clause_h_body'] }}</td>
        </tr>
    </table>

    {{-- ==================== PAGE 3 ==================== --}}
    <div class="page-break"></div>

    {{-- (i) Festival Bonus --}}
    <table class="clause-table" style="margin-top: 6pt; margin-bottom: 12pt;">
        <tr>
            <td class="clause-num-col">{{ $tpl['clause_i_parts']['num'] }}</td>
            <td class="clause-body-col"><span class="clause-title">{{ $tpl['clause_i_parts']['title'] }}</span> {{ $tpl['clause_i_body'] }}</td>
        </tr>
    </table>

    {{-- (j) Resignation & Termination --}}
    <table class="clause-table" style="margin-bottom: 0;">
        <tr>
            <td class="clause-num-col">{{ $tpl['clause_j_parts']['num'] }}</td>
            <td class="clause-body-col">
                <span class="clause-title">{{ $tpl['clause_j_parts']['title'] }}</span>
                {!! preg_replace('/\b(30 day)\b/', '<strong>$1</strong>', e($tpl['clause_j_body'])) !!}<br>
                {{ $tpl['clause_j_sub1'] }}
            </td>
        </tr>
    </table>
    <p class="indent-sub" style="margin-top: 11pt; margin-bottom: 20pt;">{{ $tpl['clause_j_sub2'] }}</p>

    <p style="margin-bottom: 13pt;">{{ $tpl['closing_legal'] }}</p>
    <p style="margin-bottom: 13pt;">{{ $tpl['closing_welcome'] }}</p>

    <div class="sig-section">
        <p style="margin-bottom: 13pt;">{{ $tpl['signer_closing'] }}</p>
        <p style="margin-bottom: 20pt;">{{ $tpl['signer_name'] }} <em>{{ $tpl['signer_title'] }}</em></p>

        <p style="margin-bottom: 8pt;">Accepted by: &nbsp;<strong>{{ $record['candidate_name'] ?? '' }}</strong></p>

        <table class="sig-table">
            <tr>
                <td class="sig-line" style="width: 38%;">
                    @if(($record['signed_status'] ?? '') === 'signed')
                        @if(($record['signature_type'] ?? '') === 'drawn' && str_starts_with($record['signature_data'] ?? '', 'data:image'))
                            <img src="{{ $record['signature_data'] }}" style="max-height: 32pt; max-width: 165pt;" alt="Signature">
                        @else
                            <span class="cursive-sig">{{ $record['signature_data'] ?: $record['signed_print_name'] }}</span>
                        @endif
                    @endif
                </td>
                <td style="width: 3%;"></td>
                <td class="sig-line" style="width: 37%; padding-left: 4pt;">
                    @if(($record['signed_status'] ?? '') === 'signed')
                        <span class="typed-print">{{ $record['signed_print_name'] }}</span>
                    @endif
                </td>
                <td style="width: 3%;"></td>
                <td class="sig-line" style="width: 19%; padding-left: 4pt;">
                    @if(($record['signed_status'] ?? '') === 'signed')
                        <span class="typed-print">{{ $tpl['signed_date_formatted'] }}</span>
                    @endif
                </td>
            </tr>
            <tr>
                <td class="sig-label">Signature</td>
                <td></td>
                <td class="sig-label">Print Name</td>
                <td></td>
                <td class="sig-label">Date</td>
            </tr>
        </table>
    </div>

    {{-- ==================== PAGE 4: REMOTE IT POLICY ==================== --}}
    <div class="page-break"></div>

    <div class="it-title">{{ $tpl['it_title'] }}</div>
    <p style="margin-bottom: 11pt;">{{ $tpl['it_intro'] }}</p>
    <p style="margin-bottom: 9pt;">{{ $tpl['it_criteria_intro'] }}</p>

    <table class="it-bullet-table">
        @foreach($tpl['it_criteria_lines'] as $cLine)
            <tr>
                <td class="it-icon-check">&#10003;</td>
                <td>
                    {!! preg_replace(
                        ['/^(Stable)\b/', '/\b(reliable)\b/', '/\b(required\.)/', '/^(Secure,)/', '/^(Backup power supply\/internet access)/'],
                        ['<strong><em>$1</em></strong>', '<strong><em>$1</em></strong>', '<strong><em>$1</em></strong>', '<strong><em>$1</em></strong>', '<strong><em>$1</em></strong>'],
                        e($cLine)
                    ) !!}
                </td>
            </tr>
        @endforeach
    </table>

    <p style="margin-top: 6pt; margin-bottom: 9pt;">{{ $tpl['it_standards_intro'] }}</p>

    <table class="it-bullet-table">
        @foreach($tpl['it_standards_lines'] as $sLine)
            <tr>
                <td class="it-icon-square">&#9642;</td>
                <td>{{ $sLine }}</td>
            </tr>
        @endforeach
    </table>

    <p style="margin-top: 10pt; margin-bottom: 16pt;">{{ $tpl['it_ack_closing'] }}</p>

    <div class="sig-section">
        <p style="margin-bottom: 8pt;">Acknowledged by: <strong>{{ $record['candidate_name'] ?? '' }}</strong></p>

        <table class="sig-table">
            <tr>
                <td class="sig-line" style="width: 38%;">
                    @if(($record['signed_status'] ?? '') === 'signed')
                        @if(($record['signature_type'] ?? '') === 'drawn' && str_starts_with($record['signature_data'] ?? '', 'data:image'))
                            <img src="{{ $record['signature_data'] }}" style="max-height: 32pt; max-width: 165pt;" alt="Signature">
                        @else
                            <span class="cursive-sig">{{ $record['signature_data'] ?: $record['signed_print_name'] }}</span>
                        @endif
                    @endif
                </td>
                <td style="width: 3%;"></td>
                <td class="sig-line" style="width: 37%; padding-left: 4pt;">
                    @if(($record['signed_status'] ?? '') === 'signed')
                        <span class="typed-print">{{ $record['signed_print_name'] }}</span>
                    @endif
                </td>
                <td style="width: 3%;"></td>
                <td class="sig-line" style="width: 19%; padding-left: 4pt;">
                    @if(($record['signed_status'] ?? '') === 'signed')
                        <span class="typed-print">{{ $tpl['signed_date_formatted'] }}</span>
                    @endif
                </td>
            </tr>
            <tr>
                <td class="sig-label">Signature</td>
                <td></td>
                <td class="sig-label">Print Name</td>
                <td></td>
                <td class="sig-label">Date</td>
            </tr>
        </table>
    </div>
</body>
</html>
