<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $record['offer_number'] ?? 'Offer Letter' }}</title>
    <style>
        @page {
            margin: 34px 54px 42px 54px;
        }
        body {
            font-family: DejaVu Serif, "Times New Roman", Times, serif;
            font-size: 10.5pt;
            line-height: 1.42;
            color: #000000;
            margin: 0;
            padding: 0;
        }
        .logo-header {
            width: 100%;
            text-align: {{ $tpl['logo_alignment'] }};
            margin-bottom: 14px;
        }
        .logo-box {
            display: inline-block;
            background-color: {{ $tpl['heading_color'] }};
            color: #ffffff;
            padding: 8px 22px;
            border-radius: 4px;
            text-align: center;
        }
        .meta-row {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .meta-row td {
            font-weight: bold;
            font-size: 10.5pt;
            padding: 0;
        }
        .candidate-block {
            margin-bottom: 16px;
            line-height: 1.38;
        }
        p {
            margin: 0 0 11px 0;
            text-align: left;
        }
        .indent-sub {
            margin: 0 0 11px 22px;
            text-align: left;
        }
        .holiday-heading {
            font-weight: bold;
            text-decoration: underline;
            margin: 8px 0 4px 22px;
        }
        .holiday-item {
            margin: 0 0 3px 22px;
        }
        .page-break {
            page-break-before: always;
        }
        .page-num {
            position: fixed;
            bottom: -24px;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 9.5pt;
            color: #000000;
        }
        .page-num:before {
            content: counter(page);
        }
        .sig-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 18px;
        }
        .sig-line {
            border-bottom: 1px solid #111827;
            height: 36px;
            vertical-align: bottom;
            padding-bottom: 3px;
        }
        .sig-label {
            padding-top: 3px;
            font-size: 10.5pt;
        }
        .cursive-sig {
            font-family: DejaVu Serif, Georgia, serif;
            font-style: italic;
            font-size: 17pt;
            color: #1d4ed8;
        }
        .typed-print {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 9.5pt;
            color: #111827;
        }
        .it-title {
            font-weight: bold;
            font-size: 11.5pt;
            margin: 6px 0 10px 0;
        }
        .it-bullet {
            margin: 0 0 5px 28px;
            text-indent: -12px;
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
            <td style="text-align: right; padding-right: 45px;">{{ $record['offer_date'] ?? '' }}</td>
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

    <p><strong>{{ $tpl['clause_a_label'] }}</strong> {{ $tpl['clause_a_body'] }}</p>
    <p class="indent-sub">{{ $tpl['clause_a_sub1'] }}</p>
    <p class="indent-sub">{{ $tpl['clause_a_sub2'] }}</p>
    <p class="indent-sub">{{ $tpl['clause_a_sub3'] }}</p>

    <p><strong>{{ $tpl['clause_b_label'] }}</strong> {{ $tpl['clause_b_body'] }}</p>
    <p><strong>{{ $tpl['clause_c_label'] }}</strong> {{ $tpl['clause_c_body'] }}</p>
    <p><strong>{{ $tpl['clause_d_label'] }}</strong> {{ $tpl['clause_d_body'] }}</p>
    <p><strong>{{ $tpl['clause_e_label'] }}</strong> {{ $tpl['clause_e_body'] }}</p>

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

    <p class="indent-sub" style="margin-top: 12px;">{!! preg_replace('/\b(6 month)\b/', '<strong>$1</strong>', e($tpl['clause_e_probation'])) !!}</p>
    @foreach(array_filter(array_map('trim', explode("\n", $tpl['clause_e_notice']))) as $nLine)
        <p class="indent-sub">{{ $nLine }}</p>
    @endforeach

    <p><strong>{{ $tpl['clause_f_label'] }}</strong> {{ $tpl['clause_f_body'] }}</p>

    <p><strong>{{ $tpl['clause_g_label'] }}</strong> {{ $tpl['clause_g_body'] }}</p>
    <p class="indent-sub">{{ $tpl['clause_g_sub1'] }}</p>

    <p><strong>{{ $tpl['clause_h_label'] }}</strong> {{ $tpl['clause_h_body'] }}</p>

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

    <p><strong>{{ $tpl['clause_i_label'] }}</strong> {{ $tpl['clause_i_body'] }}</p>

    <p><strong>{{ $tpl['clause_j_label'] }}</strong> {!! preg_replace('/\b(30 day)\b/', '<strong>$1</strong>', e($tpl['clause_j_body'])) !!}</p>
    <p class="indent-sub">{{ $tpl['clause_j_sub1'] }}</p>
    <p class="indent-sub">{{ $tpl['clause_j_sub2'] }}</p>

    <p style="margin-top: 14px;">{{ $tpl['closing_legal'] }}</p>
    <p>{{ $tpl['closing_welcome'] }}</p>

    <p style="margin-top: 14px;">{{ $tpl['signer_closing'] }}</p>
    <p style="margin-top: 14px;">{{ $tpl['signer_name'] }} <em>{{ $tpl['signer_title'] }}</em></p>

    <p style="margin-top: 18px;">Accepted by: <strong>{{ $record['candidate_name'] ?? '' }}</strong></p>

    <table class="sig-table">
        <tr>
            <td class="sig-line" style="width: 38%;">
                @if(($record['signed_status'] ?? '') === 'signed')
                    @if(($record['signature_type'] ?? '') === 'drawn' && str_starts_with($record['signature_data'] ?? '', 'data:image'))
                        <img src="{{ $record['signature_data'] }}" style="max-height: 34px; max-width: 170px;" alt="Signature">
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
    <p><strong>{{ $tpl['it_criteria_intro'] }}</strong></p>

    @foreach($tpl['it_criteria_lines'] as $cLine)
        <div class="it-bullet">• &nbsp;{{ $cLine }}</div>
    @endforeach

    <p style="margin-top: 10px;"><strong>{{ $tpl['it_standards_intro'] }}</strong></p>

    @foreach($tpl['it_standards_lines'] as $sLine)
        <div class="it-bullet">• &nbsp;{{ $sLine }}</div>
    @endforeach

    <p style="margin-top: 12px;">{{ $tpl['it_ack_closing'] }}</p>

    <p style="margin-top: 16px;">Acknowledged by: <strong>{{ $record['candidate_name'] ?? '' }}</strong></p>

    <table class="sig-table">
        <tr>
            <td class="sig-line" style="width: 38%;">
                @if(($record['signed_status'] ?? '') === 'signed')
                    @if(($record['signature_type'] ?? '') === 'drawn' && str_starts_with($record['signature_data'] ?? '', 'data:image'))
                        <img src="{{ $record['signature_data'] }}" style="max-height: 34px; max-width: 170px;" alt="Signature">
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
</body>
</html>