<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $record['offer_number'] ?? 'Offer Letter' }}</title>
    <style>
        @page {
            margin: 48pt 72pt 52pt 72pt;
        }
        body {
            font-family: {!! $tpl['body_font_css'] !!};
            font-size: {{ $tpl['body_font_size'] }}pt;
            line-height: 1.42;
            color: #000000;
            margin: 0;
            padding: 0;
        }
        .logo-header {
            width: 100%;
            text-align: {{ $tpl['logo_alignment'] }};
            margin-bottom: 16pt;
        }
        .logo-box {
            display: inline-block;
            background-color: {{ $tpl['heading_color'] }};
            color: #ffffff;
            padding: 8pt 22pt;
            border-radius: 4pt;
            text-align: center;
        }
        .meta-row {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14pt;
        }
        .meta-row td {
            font-weight: bold;
            font-size: {{ $tpl['body_font_size'] }}pt;
            padding: 0;
        }
        .candidate-block {
            margin-bottom: 16pt;
            line-height: 1.38;
        }
        p {
            margin: 0 0 10pt 0;
            text-align: left;
        }
        .indent-sub {
            margin: 0 0 10pt 22pt;
            text-align: left;
        }
        .section-heading {
            font-family: {!! $tpl['heading_font_css'] !!};
            font-size: {{ $tpl['heading_font_size'] }}pt;
            font-weight: bold;
        }
        .holiday-heading {
            font-family: {!! $tpl['heading_font_css'] !!};
            font-size: {{ $tpl['heading_font_size'] }}pt;
            font-weight: bold;
            text-decoration: underline;
            margin: 8pt 0 4pt 22pt;
        }
        .holiday-item {
            font-family: {!! $tpl['list_font_css'] !!};
            font-size: {{ $tpl['list_font_size'] }}pt;
            margin: 0 0 3pt 22pt;
        }
        .page-break {
            page-break-before: always;
        }
        .page-num {
            position: fixed;
            bottom: -30pt;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 9.5pt;
            color: #000000;
        }
        .page-num:before {
            content: counter(page);
        }
        .sig-section {
            font-family: {!! $tpl['signature_font_css'] !!};
            font-size: {{ $tpl['signature_font_size'] }}pt;
        }
        .sig-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16pt;
        }
        .sig-line {
            border-bottom: 1px solid #111827;
            height: 36pt;
            vertical-align: bottom;
            padding-bottom: 3pt;
        }
        .sig-label {
            padding-top: 3pt;
            font-family: {!! $tpl['signature_font_css'] !!};
            font-size: {{ $tpl['signature_font_size'] }}pt;
        }
        .cursive-sig {
            font-family: DejaVu Serif, Georgia, serif;
            font-style: italic;
            font-size: 16pt;
            color: #1d4ed8;
        }
        .typed-print {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 9.5pt;
            color: #111827;
        }
        .it-title {
            font-family: {!! $tpl['heading_font_css'] !!};
            font-size: {{ $tpl['heading_font_size'] }}pt;
            font-weight: bold;
            text-align: center;
            margin: 4pt 0 12pt 0;
        }
        .it-bullet-table {
            width: 100%;
            border-collapse: collapse;
            margin: 4pt 0 10pt 0;
        }
        .it-bullet-table td {
            font-family: {!! $tpl['list_font_css'] !!};
            font-size: {{ $tpl['list_font_size'] }}pt;
            line-height: 1.42;
            vertical-align: top;
            padding: 0 0 4pt 0;
        }
        .it-icon-col {
            width: 24pt;
            padding-left: 14pt !important;
        }
    </style>
</head>
<body>
    <div class="page-num"></div>

    {{-- ==================== PAGE 1 ==================== --}}
    <div class="logo-header">
        @if(!empty($tpl['logo_path']))
            <img src="{{ $tpl['logo_path'] }}" style="max-height: {{ $tpl['logo_height'] }}px; max-width: {{ $tpl['logo_width'] }}px;" alt="Logo">
        @else
            <div class="logo-box">
                <div style="font-family: DejaVu Sans, Arial, sans-serif; font-size: 18pt; font-weight: bold; letter-spacing: 1px; line-height: 1.05;">NOOR</div>
                <div style="font-family: DejaVu Sans, Arial, sans-serif; font-size: 7.5pt; font-weight: bold; letter-spacing: 1.4px;">STAFFING GROUP</div>
            </div>
        @endif
    </div>

    <table class="meta-row">
        <tr>
            <td style="text-align: left;">{{ $tpl['confidential_label'] }}</td>
            <td style="text-align: right;">{{ $record['offer_date'] ?? '' }}</td>
        </tr>
    </table>

    <div class="candidate-block">
        <strong>{{ $record['candidate_name'] ?? '' }}</strong><br>
        {!! nl2br(e($record['candidate_address'] ?? '')) !!}<br>
        {{ $record['candidate_email'] ?? '' }}<br>
        {{ $record['candidate_phone'] ?? '' }}
    </div>

    <p>{{ $tpl['salutation_prefix'] }}<strong>{{ $tpl['salutation_name'] }}</strong>,</p>

    <p>{{ $tpl['intro_p1'] }}</p>
    <p>{{ $tpl['intro_p2'] }}</p>

    <p><span class="section-heading">{{ $tpl['clause_a_label'] }}</span> {{ $tpl['clause_a_body'] }}</p>
    <p class="indent-sub">{{ $tpl['clause_a_sub1'] }}</p>
    <p class="indent-sub">{{ $tpl['clause_a_sub2'] }}</p>
    <p class="indent-sub">{{ $tpl['clause_a_sub3'] }}</p>

    <p><span class="section-heading">{{ $tpl['clause_b_label'] }}</span> {{ $tpl['clause_b_body'] }}</p>
    <p><span class="section-heading">{{ $tpl['clause_c_label'] }}</span> {{ $tpl['clause_c_body'] }}</p>
    <p><span class="section-heading">{{ $tpl['clause_d_label'] }}</span> {{ $tpl['clause_d_body'] }}</p>
    <p><span class="section-heading">{{ $tpl['clause_e_label'] }}</span> {{ $tpl['clause_e_body'] }}</p>

    <div class="holiday-heading">{{ $tpl['holidays_heading'] }}</div>
    @foreach($tpl['holidays_page1'] as $h)
        <div class="holiday-item">@if($h['bold'])<strong>{{ $h['bold'] }}</strong>@endif{{ $h['rest'] }}</div>
    @endforeach

    {{-- ==================== PAGE 2 ==================== --}}
    <div class="page-break"></div>
    <div class="logo-header">
        @if(!empty($tpl['logo_path']))
            <img src="{{ $tpl['logo_path'] }}" style="max-height: {{ $tpl['logo_height'] }}px; max-width: {{ $tpl['logo_width'] }}px;" alt="Logo">
        @else
            <div class="logo-box">
                <div style="font-family: DejaVu Sans, Arial, sans-serif; font-size: 18pt; font-weight: bold; letter-spacing: 1px; line-height: 1.05;">NOOR</div>
                <div style="font-family: DejaVu Sans, Arial, sans-serif; font-size: 7.5pt; font-weight: bold; letter-spacing: 1.4px;">STAFFING GROUP</div>
            </div>
        @endif
    </div>

    @foreach($tpl['holidays_page2'] as $h)
        <div class="holiday-item">@if($h['bold'])<strong>{{ $h['bold'] }}</strong>@endif{{ $h['rest'] }}</div>
    @endforeach
    @if(!empty($tpl['holidays_extra_pto']))
        <div class="holiday-item"><strong>{{ $tpl['holidays_extra_pto'] }}</strong></div>
    @endif

    <p class="indent-sub" style="margin-top: 12pt;">{!! preg_replace('/\b(6 month)\b/', '<strong>$1</strong>', e($tpl['clause_e_probation'])) !!}</p>
    @foreach(array_filter(array_map('trim', explode("\n", $tpl['clause_e_notice']))) as $nLine)
        <p class="indent-sub">{{ $nLine }}</p>
    @endforeach

    <p><span class="section-heading">{{ $tpl['clause_f_label'] }}</span> {{ $tpl['clause_f_body'] }}</p>

    <p><span class="section-heading">{{ $tpl['clause_g_label'] }}</span> {{ $tpl['clause_g_body'] }}</p>
    <p class="indent-sub">{{ $tpl['clause_g_sub1'] }}</p>

    <p><span class="section-heading">{{ $tpl['clause_h_label'] }}</span> {{ $tpl['clause_h_body'] }}</p>

    {{-- ==================== PAGE 3 ==================== --}}
    <div class="page-break"></div>
    <div class="logo-header">
        @if(!empty($tpl['logo_path']))
            <img src="{{ $tpl['logo_path'] }}" style="max-height: {{ $tpl['logo_height'] }}px; max-width: {{ $tpl['logo_width'] }}px;" alt="Logo">
        @else
            <div class="logo-box">
                <div style="font-family: DejaVu Sans, Arial, sans-serif; font-size: 18pt; font-weight: bold; letter-spacing: 1px; line-height: 1.05;">NOOR</div>
                <div style="font-family: DejaVu Sans, Arial, sans-serif; font-size: 7.5pt; font-weight: bold; letter-spacing: 1.4px;">STAFFING GROUP</div>
            </div>
        @endif
    </div>

    <p><span class="section-heading">{{ $tpl['clause_i_label'] }}</span> {{ $tpl['clause_i_body'] }}</p>

    <p><span class="section-heading">{{ $tpl['clause_j_label'] }}</span> {!! preg_replace('/\b(30 day)\b/', '<strong>$1</strong>', e($tpl['clause_j_body'])) !!}</p>
    <p class="indent-sub">{{ $tpl['clause_j_sub1'] }}</p>
    <p class="indent-sub">{{ $tpl['clause_j_sub2'] }}</p>

    <p style="margin-top: 12pt;">{{ $tpl['closing_legal'] }}</p>
    <p>{{ $tpl['closing_welcome'] }}</p>

    <div class="sig-section">
        <p style="margin-top: 12pt;">{{ $tpl['signer_closing'] }}</p>
        <p style="margin-top: 12pt;">{{ $tpl['signer_name'] }} <em>{{ $tpl['signer_title'] }}</em></p>

        <p style="margin-top: 16pt;">Accepted by: <strong>{{ $record['candidate_name'] ?? '' }}</strong></p>

        <table class="sig-table">
            <tr>
                <td class="sig-line" style="width: 38%;">
                    @if(($record['signed_status'] ?? '') === 'signed')
                        @if(($record['signature_type'] ?? '') === 'drawn' && str_starts_with($record['signature_data'] ?? '', 'data:image'))
                            <img src="{{ $record['signature_data'] }}" style="max-height: 34pt; max-width: 165pt;" alt="Signature">
                        @else
                            <span class="cursive-sig">{{ $record['signature_data'] ?: $record['signed_print_name'] }}</span>
                        @endif
                    @endif
                </td>
                <td style="width: 3%;"></td>
                <td class="sig-line" style="width: 37%;">
                    @if(($record['signed_status'] ?? '') === 'signed')
                        <span class="typed-print">{{ $record['signed_print_name'] }}</span>
                    @endif
                </td>
                <td style="width: 3%;"></td>
                <td class="sig-line" style="width: 19%;">
                    @if(($record['signed_status'] ?? '') === 'signed')
                        <span class="typed-print">{{ $record['signed_date_label'] }}</span>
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
    <div class="logo-header">
        @if(!empty($tpl['logo_path']))
            <img src="{{ $tpl['logo_path'] }}" style="max-height: {{ $tpl['logo_height'] }}px; max-width: {{ $tpl['logo_width'] }}px;" alt="Logo">
        @else
            <div class="logo-box">
                <div style="font-family: DejaVu Sans, Arial, sans-serif; font-size: 18pt; font-weight: bold; letter-spacing: 1px; line-height: 1.05;">NOOR</div>
                <div style="font-family: DejaVu Sans, Arial, sans-serif; font-size: 7.5pt; font-weight: bold; letter-spacing: 1.4px;">STAFFING GROUP</div>
            </div>
        @endif
    </div>

    <div class="it-title">{{ $tpl['it_title'] }}</div>
    <p>{{ $tpl['it_intro'] }}</p>
    <p>{{ $tpl['it_criteria_intro'] }}</p>

    <table class="it-bullet-table">
        @foreach($tpl['it_criteria_lines'] as $cLine)
            <tr>
                <td class="it-icon-col">&#10003;</td>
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

    <p>{{ $tpl['it_standards_intro'] }}</p>

    <table class="it-bullet-table">
        @foreach($tpl['it_standards_lines'] as $sLine)
            <tr>
                <td class="it-icon-col">&#9642;</td>
                <td>{{ $sLine }}</td>
            </tr>
        @endforeach
    </table>

    <p style="margin-top: 10pt;">{{ $tpl['it_ack_closing'] }}</p>

    <div class="sig-section">
        <p style="margin-top: 14pt;">Acknowledged by: <strong>{{ $record['candidate_name'] ?? '' }}</strong></p>

        <table class="sig-table">
            <tr>
                <td class="sig-line" style="width: 38%;">
                    @if(($record['signed_status'] ?? '') === 'signed')
                        @if(($record['signature_type'] ?? '') === 'drawn' && str_starts_with($record['signature_data'] ?? '', 'data:image'))
                            <img src="{{ $record['signature_data'] }}" style="max-height: 34pt; max-width: 165pt;" alt="Signature">
                        @else
                            <span class="cursive-sig">{{ $record['signature_data'] ?: $record['signed_print_name'] }}</span>
                        @endif
                    @endif
                </td>
                <td style="width: 3%;"></td>
                <td class="sig-line" style="width: 37%;">
                    @if(($record['signed_status'] ?? '') === 'signed')
                        <span class="typed-print">{{ $record['signed_print_name'] }}</span>
                    @endif
                </td>
                <td style="width: 3%;"></td>
                <td class="sig-line" style="width: 19%;">
                    @if(($record['signed_status'] ?? '') === 'signed')
                        <span class="typed-print">{{ $record['signed_date_label'] }}</span>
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
    <div style="margin-top: 12px; font-size: 7.5pt; color: #64748b; text-align: right;">Document Timestamp: {{ !empty($record['signed_at']) ? 'Signed ' . $record['signed_at'] : 'Generated ' . ($tpl['generated_timestamp'] ?? ($record['generated_at'] ?? '')) }}</div>
</body>
</html>