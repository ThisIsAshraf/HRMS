<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $record['offer_number'] ?? 'Offer Letter' }}</title>
    <style>
        @page {
            margin: 32px 44px 38px 44px;
        }
        body {
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            font-size: 10.2px;
            line-height: 1.48;
            color: #111827;
            margin: 0;
            padding: 0;
        }
        .header-bar {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .logo-left {
            text-align: left;
            vertical-align: top;
        }
        .date-right {
            text-align: right;
            vertical-align: bottom;
            font-size: 10.2px;
            color: #111827;
        }
        .confidential {
            font-weight: bold;
            margin: 8px 0 10px 0;
        }
        .candidate-block {
            margin-bottom: 12px;
            line-height: 1.42;
        }
        p {
            margin: 0 0 9px 0;
            text-align: left;
        }
        .clause-block {
            margin-bottom: 9px;
        }
        .holiday-title {
            font-weight: bold;
            margin: 8px 0 5px 0;
        }
        .holiday-list {
            margin: 0 0 10px 0;
            padding-left: 16px;
        }
        .holiday-list li {
            margin-bottom: 2px;
        }
        .page-break {
            page-break-before: always;
        }
        .sig-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 26px;
        }
        .sig-line {
            border-bottom: 1px solid #111827;
            height: 28px;
            margin-bottom: 4px;
        }
        .sig-caption {
            font-size: 9.5px;
            color: #374151;
        }
        .it-heading {
            font-size: 12px;
            font-weight: bold;
            color: {{ $tpl['heading_color'] }};
            margin: 10px 0 8px 0;
        }
        .it-list {
            margin: 4px 0 10px 0;
            padding-left: 18px;
        }
        .it-list li {
            margin-bottom: 4px;
        }
        .page-footer {
            position: fixed;
            bottom: -22px;
            left: 0;
            right: 0;
            text-align: right;
            font-size: 9px;
            color: #6b7280;
        }
        .page-number:before {
            content: counter(page);
        }
    </style>
</head>
<body>
    <div class="page-footer">Ref: {{ $record['offer_number'] ?? '' }} &nbsp;|&nbsp; Page <span class="page-number"></span></div>

    {{-- PAGE 1 --}}
    <table class="header-bar">
        <tr>
            <td class="logo-left">
                @if(!empty($tpl['logo_path']))
                    <img src="{{ $tpl['logo_path'] }}" style="max-height: {{ $tpl['logo_height'] }}px; max-width: {{ $tpl['logo_width'] }}px;" alt="Logo">
                @else
                    <div style="font-size: 17px; font-weight: bold; color: {{ $tpl['heading_color'] }}; letter-spacing: 0.8px;">
                        {{ strtoupper($tpl['site_title']) }}
                    </div>
                @endif
            </td>
            <td class="date-right">{{ $record['offer_date'] ?? '' }}</td>
        </tr>
    </table>

    @if(!empty($tpl['confidential_label']))
        <div class="confidential">{{ $tpl['confidential_label'] }}</div>
    @endif

    <div class="candidate-block">
        <strong>{{ $record['candidate_name'] ?? '' }}</strong><br>
        {!! nl2br(e($record['candidate_address'] ?? '')) !!}<br>
        {{ $record['candidate_email'] ?? '' }}<br>
        {{ $record['candidate_phone'] ?? '' }}
    </div>

    <p>{{ $tpl['salutation'] }}</p>
    <p>{{ $tpl['intro_p1'] }}</p>
    <p>{{ $tpl['intro_p2'] }}</p>

    <div class="clause-block">{!! nl2br(e($tpl['clause_a'])) !!}</div>
    <div class="clause-block">{!! nl2br(e($tpl['clause_b'])) !!}</div>
    <div class="clause-block">{!! nl2br(e($tpl['clause_c'])) !!}</div>
    <div class="clause-block">{!! nl2br(e($tpl['clause_d'])) !!}</div>
    <div class="clause-block">{!! nl2br(e($tpl['clause_e_intro'])) !!}</div>

    <div class="holiday-title">{{ $tpl['holidays_heading'] }}</div>

    {{-- PAGE 2 --}}
    <div class="page-break"></div>
    <table class="header-bar">
        <tr>
            <td class="logo-left">
                @if(!empty($tpl['logo_path']))
                    <img src="{{ $tpl['logo_path'] }}" style="max-height: {{ $tpl['logo_height'] }}px; max-width: {{ $tpl['logo_width'] }}px;" alt="Logo">
                @else
                    <div style="font-size: 17px; font-weight: bold; color: {{ $tpl['heading_color'] }}; letter-spacing: 0.8px;">
                        {{ strtoupper($tpl['site_title']) }}
                    </div>
                @endif
            </td>
        </tr>
    </table>

    <ul class="holiday-list">
        @foreach($tpl['holidays_lines'] as $hLine)
            <li>{{ $hLine }}</li>
        @endforeach
    </ul>

    <div class="clause-block">{!! nl2br(e($tpl['clause_e_outro'])) !!}</div>
    <div class="clause-block">{!! nl2br(e($tpl['clause_f'])) !!}</div>
    <div class="clause-block">{!! nl2br(e($tpl['clause_g'])) !!}</div>
    <div class="clause-block">{!! nl2br(e($tpl['clause_h'])) !!}</div>

    {{-- PAGE 3 --}}
    <div class="page-break"></div>
    <table class="header-bar">
        <tr>
            <td class="logo-left">
                @if(!empty($tpl['logo_path']))
                    <img src="{{ $tpl['logo_path'] }}" style="max-height: {{ $tpl['logo_height'] }}px; max-width: {{ $tpl['logo_width'] }}px;" alt="Logo">
                @else
                    <div style="font-size: 17px; font-weight: bold; color: {{ $tpl['heading_color'] }}; letter-spacing: 0.8px;">
                        {{ strtoupper($tpl['site_title']) }}
                    </div>
                @endif
            </td>
        </tr>
    </table>

    <div class="clause-block">{!! nl2br(e($tpl['clause_i'])) !!}</div>
    <div class="clause-block">{!! nl2br(e($tpl['clause_j'])) !!}</div>

    <p style="margin-top: 12px;">{!! nl2br(e($tpl['closing_legal'])) !!}</p>
    <p>{{ $tpl['closing_welcome'] }}</p>

    <p style="margin-top: 14px;">
        {{ $tpl['signer_closing'] }}<br><br>
        <strong>{{ $tpl['signer_name'] }}</strong>
    </p>

    <p style="margin-top: 18px;"><strong>Accepted by: {{ $record['candidate_name'] ?? '' }}</strong></p>

    <table class="sig-table">
        <tr>
            <td style="width: 34%; padding-right: 16px;">
                <div class="sig-line"></div>
                <div class="sig-caption">Signature</div>
            </td>
            <td style="width: 40%; padding-right: 16px;">
                <div class="sig-line" style="padding-top: 10px;">{{ $record['candidate_name'] ?? '' }}</div>
                <div class="sig-caption">Print Name</div>
            </td>
            <td style="width: 26%;">
                <div class="sig-line" style="padding-top: 10px;">{{ $record['signed_date_label'] ?? '' }}</div>
                <div class="sig-caption">Date</div>
            </td>
        </tr>
    </table>

    {{-- PAGE 4: REMOTE EMPLOYEE IT REQUIREMENTS --}}
    <div class="page-break"></div>
    <table class="header-bar">
        <tr>
            <td class="logo-left">
                @if(!empty($tpl['logo_path']))
                    <img src="{{ $tpl['logo_path'] }}" style="max-height: {{ $tpl['logo_height'] }}px; max-width: {{ $tpl['logo_width'] }}px;" alt="Logo">
                @else
                    <div style="font-size: 17px; font-weight: bold; color: {{ $tpl['heading_color'] }}; letter-spacing: 0.8px;">
                        {{ strtoupper($tpl['site_title']) }}
                    </div>
                @endif
            </td>
        </tr>
    </table>

    <div class="it-heading">{{ $tpl['it_title'] }}</div>
    <p>{{ $tpl['it_intro'] }}</p>
    <p><strong>{{ $tpl['it_criteria_intro'] }}</strong></p>

    <ul class="it-list">
        @foreach($tpl['it_criteria_lines'] as $cLine)
            <li>{{ $cLine }}</li>
        @endforeach
    </ul>

    <p><strong>{{ $tpl['it_standards_intro'] }}</strong></p>

    <ul class="it-list">
        @foreach($tpl['it_standards_lines'] as $sLine)
            <li>{{ $sLine }}</li>
        @endforeach
    </ul>

    <p style="margin-top: 12px;">{{ $tpl['it_ack_closing'] }}</p>

    <p style="margin-top: 16px;"><strong>Acknowledged by: {{ $record['candidate_name'] ?? '' }}</strong></p>

    <table class="sig-table">
        <tr>
            <td style="width: 34%; padding-right: 16px;">
                <div class="sig-line"></div>
                <div class="sig-caption">Signature</div>
            </td>
            <td style="width: 40%; padding-right: 16px;">
                <div class="sig-line" style="padding-top: 10px;">{{ $record['candidate_name'] ?? '' }}</div>
                <div class="sig-caption">Print Name</div>
            </td>
            <td style="width: 26%;">
                <div class="sig-line" style="padding-top: 10px;">{{ $record['signed_date_label'] ?? '' }}</div>
                <div class="sig-caption">Date</div>
            </td>
        </tr>
    </table>
</body>
</html>