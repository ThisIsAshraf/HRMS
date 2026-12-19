<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $payslip->payslip_number }}</title>
    <style>
        @page { margin: 28px 34px; }
        body {
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            font-size: 11px;
            color: #111827;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .address-box {
            font-size: 11px;
            line-height: 1.45;
            color: #1f2937;
            vertical-align: top;
        }
        .logo-box {
            text-align: right;
            vertical-align: top;
        }
        .banner-title {
            border-top: 1.5px solid {{ $tpl['heading_color'] }};
            border-bottom: 1.5px solid {{ $tpl['heading_color'] }};
            color: {{ $tpl['heading_color'] }};
            text-align: center;
            font-weight: bold;
            font-size: 12.5px;
            padding: 6px 8px;
            margin: 10px 0 14px 0;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #374151;
            margin-bottom: 16px;
        }
        .meta-table th {
            background-color: {{ $tpl['table_header_bg'] }};
            color: {{ $tpl['heading_color'] }};
            font-size: 11px;
            text-align: left;
            padding: 6px 8px;
            border: 1px solid #374151;
        }
        .meta-table td {
            padding: 5px 8px;
            border: 1px solid #374151;
            font-size: 10.5px;
        }
        .label-cell {
            font-weight: bold;
            width: 24%;
            color: #111827;
        }
        .val-cell {
            width: 26%;
            color: #1f2937;
        }
        .ledger-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #374151;
        }
        .ledger-table th {
            background-color: {{ $tpl['table_header_bg'] }};
            color: #111827;
            font-weight: bold;
            font-size: 10.5px;
            padding: 7px 8px;
            border: 1px solid #374151;
            text-align: center;
        }
        .ledger-table td {
            padding: 7px 8px;
            border: 1px solid #374151;
            font-size: 10.5px;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .font-bold { font-weight: bold; }
        .summary-row td {
            padding: 6px 8px;
            border: 1px solid #374151;
        }
        .eoe-row td {
            padding: 6px 8px;
            border: 1px solid #374151;
            text-align: right;
            font-weight: bold;
            font-size: 10px;
        }
        .footer-note {
            margin-top: 26px;
            text-align: center;
            font-size: 10px;
            color: #374151;
        }
        .ref-line {
            margin-top: 6px;
            text-align: center;
            font-size: 9px;
            color: #6b7280;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td class="address-box">
                <strong style="font-size: 13px; color: {{ $tpl['heading_color'] }};">{{ $tpl['site_title'] }}</strong><br>
                {!! nl2br(e($tpl['company_address'])) !!}
            </td>
            <td class="logo-box">
                @if(!empty($tpl['logo_path']))
                    <img src="{{ $tpl['logo_path'] }}" style="max-height: {{ $tpl['logo_height'] }}px; max-width: {{ $tpl['logo_width'] }}px;" alt="Logo">
                @else
                    <div style="font-size: 18px; font-weight: bold; color: {{ $tpl['heading_color'] }}; letter-spacing: 1px;">
                        {{ strtoupper($tpl['site_title']) }}
                    </div>
                @endif
            </td>
        </tr>
    </table>

    <div class="banner-title">{{ $tpl['statement_title'] }}</div>

    <table class="meta-table">
        <tr>
            <th colspan="2">Employee Details</th>
            <th colspan="2">Payment Details</th>
        </tr>
        <tr>
            <td class="label-cell">Name</td>
            <td class="val-cell">: {{ trim($payslip->first_name . ' ' . $payslip->last_name) }}</td>
            <td class="label-cell">Payment Month</td>
            <td class="val-cell">: {{ $tpl['month_label'] }}</td>
        </tr>
        <tr>
            <td class="label-cell">Employee ID</td>
            <td class="val-cell">: {{ $payslip->employee_number }}</td>
            <td class="label-cell">Check Date</td>
            <td class="val-cell">: {{ $tpl['check_date'] }}</td>
        </tr>
        <tr>
            <td class="label-cell">Email</td>
            <td class="val-cell">: {{ $payslip->recipient_email ?: '—' }}</td>
            <td class="label-cell">Check No#</td>
            <td class="val-cell">: {{ $tpl['check_number'] }}</td>
        </tr>
    </table>

    <table class="ledger-table">
        <thead>
            <tr>
                <th style="width: 8%;">S. No.</th>
                <th style="width: 18%;">Month Worked</th>
                <th style="width: 14%;">Hours</th>
                <th style="width: 20%;">Consulting Rate</th>
                <th style="width: 20%;">Total Pay</th>
                <th style="width: 20%;">YTD Pay</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="text-center">01</td>
                <td class="text-center">{{ $tpl['month_label'] }}</td>
                <td class="text-center">{{ $tpl['hours_worked'] }}</td>
                <td class="text-center">{{ $tpl['rate_label'] }}</td>
                <td class="text-right font-bold">{{ $payslip->currency_symbol }} {{ number_format((float) $payslip->total_earnings_amount, 2) }}</td>
                <td class="text-right">{{ $payslip->currency_symbol }} {{ number_format((float) $tpl['ytd_pay_amount'], 2) }}</td>
            </tr>
            <tr class="summary-row">
                <td colspan="4" class="text-right font-bold">Total Amount for the Month :</td>
                <td class="text-right font-bold">{{ $payslip->currency_symbol }} {{ number_format((float) $payslip->total_earnings_amount, 2) }}</td>
                <td></td>
            </tr>
            <tr class="summary-row">
                <td colspan="4" class="text-right font-bold">Less: Deductions for the Month :</td>
                <td class="text-right">{{ (float) $payslip->total_deductions_amount > 0 ? $payslip->currency_symbol . ' ' . number_format((float) $payslip->total_deductions_amount, 2) : '' }}</td>
                <td></td>
            </tr>
            <tr class="summary-row">
                <td colspan="4" class="text-right font-bold">Net Payment for the Month :</td>
                <td class="text-right font-bold" style="color: {{ $tpl['heading_color'] }};">{{ $payslip->currency_symbol }} {{ number_format((float) $payslip->net_pay_amount, 2) }}</td>
                <td></td>
            </tr>
            <tr class="summary-row">
                <td colspan="4" class="text-right font-bold">Total YTD Payments :</td>
                <td class="text-right font-bold">{{ $payslip->currency_symbol }} {{ number_format((float) $tpl['ytd_pay_amount'], 2) }}</td>
                <td></td>
            </tr>
            @if(!empty($tpl['disclaimer_code']))
                <tr class="eoe-row">
                    <td colspan="6">{{ $tpl['disclaimer_code'] }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    <div class="footer-note">{{ $tpl['footer_note'] }}</div>
    <div class="ref-line">Document Reference: {{ $payslip->payslip_number }}</div>
    <div style="margin-top: 10px; font-size: 8pt; color: #64748b; text-align: right;">Generated: {{ $template['generated_timestamp'] ?? '' }}</div>
</body>
</html>