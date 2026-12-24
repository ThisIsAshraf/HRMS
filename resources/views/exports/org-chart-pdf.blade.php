<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $chartConfig['headline'] ?? 'Organization Chart' }}</title>
    <style>
        @page { margin: 14px 18px; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9.5px;
            color: #0f172a;
            margin: 0;
            padding: 0;
            background-color: {{ ($chartConfig['template'] ?? 'executive_pill') === 'executive_pill' ? ($chartConfig['secondary_color'] ?: '#4c0519') : ($chartConfig['canvas_bg_color'] ?: '#fdf2f4') }};
        }
        .page-wrap {
            padding: 12px 14px;
        }
        /* Template 1: Executive Portrait & Pill Tree */
        .exec-header {
            text-align: center;
            color: #ffffff;
            margin-bottom: 12px;
        }
        .exec-subtitle {
            font-size: 8.5px;
            letter-spacing: 2px;
            text-transform: uppercase;
            opacity: 0.85;
            margin: 0 0 3px;
        }
        .exec-title {
            font-size: 20px;
            font-weight: bold;
            margin: 0;
        }
        .exec-divider {
            width: 60px;
            height: 3px;
            background-color: {{ $chartConfig['card_accent_color'] ?: '#9f1239' }};
            margin: 6px auto 0;
            border-radius: 2px;
        }
        .exec-card {
            background-color: #ffffff;
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 12px;
        }
        .keep-together {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .center-box {
            text-align: center;
        }
        .avatar-lg {
            width: 52px;
            height: 52px;
            border-radius: 26px;
            border: 3px solid {{ $chartConfig['card_accent_color'] ?: '#9f1239' }};
        }
        .exec-pill {
            display: inline-block;
            background-color: {{ $chartConfig['card_accent_color'] ?: '#9f1239' }};
            color: #ffffff;
            padding: 6px 22px;
            border-radius: 20px;
            margin-top: 6px;
        }
        .exec-dept-chip {
            display: inline-block;
            background-color: {{ $chartConfig['canvas_bg_color'] ?: '#fdf2f4' }};
            color: {{ $chartConfig['secondary_color'] ?: '#4c0519' }};
            padding: 2px 10px;
            border-radius: 10px;
            font-size: 8px;
            font-weight: bold;
            margin-top: 5px;
        }
        .stem-v {
            width: 2px;
            height: 12px;
            background-color: {{ $chartConfig['card_accent_color'] ?: '#9f1239' }};
            margin: 5px auto 0;
        }
        .reports-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: separate;
            border-spacing: 7px 7px;
            margin-top: 0;
        }
        .reports-table-single {
            width: 340px;
            table-layout: fixed;
            margin: 0 auto;
            border-collapse: separate;
            border-spacing: 0 7px;
        }
        .exec-child-cell {
            background-color: {{ $chartConfig['canvas_bg_color'] ?: '#fdf2f4' }};
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 9px 9px 10px 9px;
            text-align: center;
            vertical-align: top;
            page-break-inside: avoid;
        }
        .avatar-sm {
            width: 36px;
            height: 36px;
            border-radius: 18px;
            border: 2px solid {{ $chartConfig['card_accent_color'] ?: '#9f1239' }};
        }
        .child-white-pill {
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 5px 8px;
            margin-top: 5px;
            line-height: 1.3;
        }

        /* Template 2: Corporate Banner & Portrait Plaques */
        .corp-banner {
            background-color: {{ $chartConfig['secondary_color'] ?: '#4c0519' }};
            color: #ffffff;
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 12px;
        }
        .corp-card {
            background-color: {{ $chartConfig['card_accent_color'] ?: '#9f1239' }};
            color: #ffffff;
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 12px;
        }
        .corp-plaque {
            display: inline-block;
            background-color: #ffffff;
            color: #0f172a;
            padding: 4px 16px;
            border-radius: 4px;
            font-weight: bold;
            font-size: 11px;
            margin-top: 6px;
        }
        .corp-child-plaque {
            background-color: #ffffff;
            color: #0f172a;
            padding: 4px 8px;
            border-radius: 4px;
            font-weight: bold;
            font-size: 8.5px;
            margin-top: 5px;
            line-height: 1.25;
        }

        /* Template 3: Horizontal Pill & Color-Coded Branches */
        .horiz-card {
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 12px 14px 14px 14px;
            margin-bottom: 12px;
        }
        .horiz-child-cell {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 4px solid {{ $chartConfig['card_accent_color'] ?: '#9f1239' }};
            border-radius: 6px;
            padding: 8px 10px 9px 10px;
            vertical-align: top;
            page-break-inside: avoid;
        }

        /* Template 4: Department Matrix */
        .dept-box {
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            margin-bottom: 12px;
            overflow: hidden;
        }
        .dept-header {
            background-color: {{ $chartConfig['secondary_color'] ?: '#4c0519' }};
            color: #ffffff;
            padding: 8px 12px;
            font-weight: bold;
            font-size: 11px;
        }
        .footer-meta {
            text-align: center;
            font-size: 8px;
            margin-top: 6px;
            color: {{ ($chartConfig['template'] ?? 'executive_pill') === 'executive_pill' ? '#e2e8f0' : '#475569' }};
        }
    </style>
</head>
<body>
@php
    $tpl = $chartConfig['template'] ?? 'executive_pill';
    $branchColors = ['#d97706', '#15803d', '#b91c1c', '#6d28d9', '#0369a1', '#0f766e'];
    $accentColor = $chartConfig['card_accent_color'] ?: '#9f1239';
    $deepTone = $chartConfig['secondary_color'] ?: '#4c0519';
    $softCanvas = $chartConfig['canvas_bg_color'] ?: '#fdf2f4';
@endphp

<div class="page-wrap">
    @if($tpl === 'executive_pill')
        <!-- TEMPLATE 1: Executive Portrait & Pill Tree -->
        <div class="exec-header">
            <p class="exec-subtitle">{{ $chartConfig['subtitle'] ?? 'Noor Staffing Group' }}</p>
            <h1 class="exec-title">{{ $chartConfig['headline'] ?? 'Company Structure' }}</h1>
            <div class="exec-divider"></div>
        </div>

        @foreach($roots as $root)
            @php
                $children = $childrenByManager[$root['id']] ?? [];
                $keepCard = ($descendantCounts[(int) $root['id']] ?? count($children)) <= 10;
                $cols = min(4, max(1, count($children)));
                $colW = round(100 / $cols, 2);
                $hasAnySub = collect($children)->contains(fn ($c) => ! empty($childrenByManager[$c['id']]));
            @endphp
            <div class="exec-card {{ $keepCard ? 'keep-together' : '' }}">
                <div class="center-box">
                    @if($chartConfig['show_photo'])
                        @if(!empty($root['photo_data_uri']))
                            <img src="{{ $root['photo_data_uri'] }}" class="avatar-lg" alt="">
                        @else
                            <table style="margin: 0 auto; border-collapse: collapse;">
                                <tr>
                                    <td style="width: 52px; height: 52px; border-radius: 26px; background-color: {{ $deepTone }}; border: 3px solid {{ $accentColor }}; color: #ffffff; text-align: center; vertical-align: middle; font-weight: bold; font-size: 15px;">
                                        {{ $root['initials'] }}
                                    </td>
                                </tr>
                            </table>
                        @endif
                    @endif
                    <div class="exec-pill">
                        <div style="font-weight: bold; font-size: 11px;">
                            {{ $root['full_name'] }}
                            @if($chartConfig['show_emp_id'])
                                <span style="font-size: 8.5px; opacity: 0.85; font-weight: normal;">#{{ $root['employee_number'] }}</span>
                            @endif
                        </div>
                        @if($chartConfig['show_title'])
                            <div style="font-size: 8.5px; font-style: italic; opacity: 0.95; margin-top: 1px;">{{ $root['job_title'] }}</div>
                        @endif
                    </div>
                    <div style="margin-top: 4px;">
                        @if($chartConfig['show_department'])
                            <span class="exec-dept-chip">{{ $root['department_name'] }}</span>
                        @endif
                        @if($chartConfig['show_report_count'] && count($children) > 0)
                            <span style="display: inline-block; background-color: #e2e8f0; color: #0f172a; padding: 2px 8px; border-radius: 10px; font-size: 7.5px; font-weight: bold; margin-left: 4px;">
                                {{ count($children) }} Direct {{ count($children) === 1 ? 'Report' : 'Reports' }}
                            </span>
                        @endif
                    </div>
                </div>

                @if(count($children) > 0)
                    <div class="stem-v"></div>
                    <div style="border-top: 1px solid #e2e8f0; padding-top: 4px;">
                        <table class="{{ count($children) === 1 && ! $hasAnySub ? 'reports-table-single' : 'reports-table' }}">
                            @foreach(array_chunk($children, $cols) as $chunk)
                                <tr>
                                    @foreach($chunk as $child)
                                        @php $childSubs = $childrenByManager[$child['id']] ?? []; @endphp
                                        <td class="exec-child-cell" style="width: {{ $colW }}%;">
                                            @if($chartConfig['show_photo'])
                                                @if(!empty($child['photo_data_uri']))
                                                    <img src="{{ $child['photo_data_uri'] }}" class="avatar-sm" alt="">
                                                @else
                                                    <table style="margin: 0 auto; border-collapse: collapse;">
                                                        <tr>
                                                            <td style="width: 36px; height: 36px; border-radius: 18px; background-color: {{ $deepTone }}; border: 2px solid {{ $accentColor }}; color: #ffffff; text-align: center; vertical-align: middle; font-weight: bold; font-size: 10.5px;">
                                                                {{ $child['initials'] }}
                                                            </td>
                                                        </tr>
                                                    </table>
                                                @endif
                                            @endif
                                            <div class="child-white-pill">
                                                <div style="font-weight: bold; font-size: 9px; color: #0f172a;">
                                                    {{ $child['full_name'] }}
                                                    @if($chartConfig['show_emp_id'])
                                                        <span style="font-size: 7px; font-weight: normal; color: #64748b;">#{{ $child['employee_number'] }}</span>
                                                    @endif
                                                </div>
                                                @if($chartConfig['show_title'])
                                                    <div style="font-size: 7.5px; font-style: italic; color: #475569; margin-top: 1px;">{{ $child['job_title'] }}</div>
                                                @endif
                                            </div>
                                            @if($chartConfig['show_department'])
                                                <div style="font-size: 7.2px; font-weight: bold; color: {{ $accentColor }}; margin-top: 4px;">
                                                    {{ $child['department_name'] }}
                                                </div>
                                            @endif
                                            @if($chartConfig['show_report_count'] && count($childSubs) > 0)
                                                <div style="font-size: 6.8px; font-weight: bold; color: {{ $deepTone }}; margin-top: 2px;">
                                                    +{{ count($childSubs) }} Team
                                                </div>
                                            @endif
                                        </td>
                                    @endforeach
                                    @for($pad = count($chunk); $pad < $cols; $pad++)
                                        <td style="width: {{ $colW }}%; border: none; background: transparent;"></td>
                                    @endfor
                                </tr>
                                @foreach($chunk as $child)
                                    @if(!empty($childrenByManager[$child['id']]))
                                        <tr>
                                            <td colspan="{{ $cols }}" style="padding: 0; border: none;">
                                                @include('exports.partials.org-chart-pdf-subtree', [
                                                    'parent' => $child,
                                                    'childrenByManager' => $childrenByManager,
                                                    'chartConfig' => $chartConfig,
                                                    'tpl' => $tpl,
                                                    'depth' => 2,
                                                    'visited' => [(int) $root['id'], (int) $child['id']],
                                                    'branchColors' => $branchColors,
                                                    'accentColor' => $accentColor,
                                                    'deepTone' => $deepTone,
                                                    'softCanvas' => $softCanvas,
                                                    'parentBranchColor' => $accentColor,
                                                ])
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            @endforeach
                        </table>
                    </div>
                @endif
            </div>
        @endforeach

    @elseif($tpl === 'corporate_banner')
        <!-- TEMPLATE 2: Corporate Banner & Portrait Plaques -->
        <div class="corp-banner">
            <div style="font-size: 18px; font-weight: bold;">{{ $chartConfig['headline'] ?? 'Company Structure' }}</div>
            <div style="font-size: 9.5px; font-style: italic; opacity: 0.88; margin-top: 2px;">
                {{ $chartConfig['subtitle'] ?? 'Noor Staffing Group' }} · Ref: {{ $docCode }}
            </div>
        </div>

        @foreach($roots as $root)
            @php
                $children = $childrenByManager[$root['id']] ?? [];
                $keepCard = ($descendantCounts[(int) $root['id']] ?? count($children)) <= 10;
                $cols = min(4, max(1, count($children)));
                $colW = round(100 / $cols, 2);
                $hasAnySub = collect($children)->contains(fn ($c) => ! empty($childrenByManager[$c['id']]));
            @endphp
            <div class="corp-card {{ $keepCard ? 'keep-together' : '' }}">
                <div class="center-box">
                    @if($chartConfig['show_photo'])
                        @if(!empty($root['photo_data_uri']))
                            <img src="{{ $root['photo_data_uri'] }}" class="avatar-lg" style="border-color: #ffffff;" alt="">
                        @else
                            <table style="margin: 0 auto; border-collapse: collapse;">
                                <tr>
                                    <td style="width: 52px; height: 52px; border-radius: 26px; background-color: {{ $deepTone }}; border: 3px solid #ffffff; color: #ffffff; text-align: center; vertical-align: middle; font-weight: bold; font-size: 15px;">
                                        {{ $root['initials'] }}
                                    </td>
                                </tr>
                            </table>
                        @endif
                    @endif
                    <div class="corp-plaque">
                        {{ $root['full_name'] }}
                        @if($chartConfig['show_emp_id'])
                            <span style="font-size: 8.5px; color: #64748b; font-weight: normal;">#{{ $root['employee_number'] }}</span>
                        @endif
                    </div>
                    @if($chartConfig['show_title'])
                        <div style="font-size: 9px; margin-top: 3px;">{{ $root['job_title'] }}</div>
                    @endif
                    @if($chartConfig['show_department'])
                        <div style="font-size: 8px; opacity: 0.9;">{{ $root['department_name'] }}</div>
                    @endif
                    @if($chartConfig['show_report_count'] && count($children) > 0)
                        <div style="margin-top: 4px;">
                            <span style="display: inline-block; background-color: {{ $deepTone }}; color: #ffffff; padding: 2px 9px; border-radius: 10px; font-size: 7.5px; font-weight: bold;">
                                {{ count($children) }} Direct {{ count($children) === 1 ? 'Report' : 'Reports' }}
                            </span>
                        </div>
                    @endif
                </div>

                @if(count($children) > 0)
                    <div class="stem-v" style="background-color: #ffffff;"></div>
                    <div style="border-top: 1px solid #ffffff; padding-top: 4px;">
                        <table class="{{ count($children) === 1 && ! $hasAnySub ? 'reports-table-single' : 'reports-table' }}">
                            @foreach(array_chunk($children, $cols) as $chunk)
                                <tr>
                                    @foreach($chunk as $child)
                                        @php $childSubs = $childrenByManager[$child['id']] ?? []; @endphp
                                        <td style="width: {{ $colW }}%; text-align: center; vertical-align: top; padding: 5px; page-break-inside: avoid;">
                                            @if($chartConfig['show_photo'])
                                                @if(!empty($child['photo_data_uri']))
                                                    <img src="{{ $child['photo_data_uri'] }}" class="avatar-sm" style="border-color: #ffffff;" alt="">
                                                @else
                                                    <table style="margin: 0 auto; border-collapse: collapse;">
                                                        <tr>
                                                            <td style="width: 36px; height: 36px; border-radius: 18px; background-color: {{ $deepTone }}; border: 2px solid #ffffff; color: #ffffff; text-align: center; vertical-align: middle; font-weight: bold; font-size: 10.5px;">
                                                                {{ $child['initials'] }}
                                                            </td>
                                                        </tr>
                                                    </table>
                                                @endif
                                            @endif
                                            <div class="corp-child-plaque">
                                                {{ $child['full_name'] }}
                                                @if($chartConfig['show_emp_id'])
                                                    <span style="font-size: 7px; color: #64748b; font-weight: normal;">#{{ $child['employee_number'] }}</span>
                                                @endif
                                            </div>
                                            @if($chartConfig['show_title'])
                                                <div style="font-size: 7.5px; font-style: italic; margin-top: 2px;">{{ $child['job_title'] }}</div>
                                            @endif
                                            @if($chartConfig['show_department'])
                                                <div style="font-size: 7px; opacity: 0.9;">{{ $child['department_name'] }}</div>
                                            @endif
                                            @if($chartConfig['show_report_count'] && count($childSubs) > 0)
                                                <div style="font-size: 6.8px; font-weight: bold; margin-top: 2px;">+{{ count($childSubs) }} Team</div>
                                            @endif
                                        </td>
                                    @endforeach
                                    @for($pad = count($chunk); $pad < $cols; $pad++)
                                        <td style="width: {{ $colW }}%; border: none; background: transparent;"></td>
                                    @endfor
                                </tr>
                                @foreach($chunk as $child)
                                    @if(!empty($childrenByManager[$child['id']]))
                                        <tr>
                                            <td colspan="{{ $cols }}" style="padding: 0; border: none;">
                                                @include('exports.partials.org-chart-pdf-subtree', [
                                                    'parent' => $child,
                                                    'childrenByManager' => $childrenByManager,
                                                    'chartConfig' => $chartConfig,
                                                    'tpl' => $tpl,
                                                    'depth' => 2,
                                                    'visited' => [(int) $root['id'], (int) $child['id']],
                                                    'branchColors' => $branchColors,
                                                    'accentColor' => $accentColor,
                                                    'deepTone' => $deepTone,
                                                    'softCanvas' => $softCanvas,
                                                    'parentBranchColor' => '#ffffff',
                                                ])
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            @endforeach
                        </table>
                    </div>
                @endif
            </div>
        @endforeach

    @elseif($tpl === 'horizontal_pill')
        <!-- TEMPLATE 3: Horizontal Pill & Color-Coded Branches -->
        <div class="center-box" style="margin-bottom: 12px;">
            <div style="font-size: 19px; font-weight: bold; color: {{ $deepTone }};">
                {{ $chartConfig['headline'] ?? 'Company Structure' }}
            </div>
            <div style="font-size: 9px; color: #475569;">{{ $chartConfig['subtitle'] ?? '' }}</div>
        </div>

        @foreach($roots as $rIdx => $root)
            @php
                $children = $childrenByManager[$root['id']] ?? [];
                $keepCard = ($descendantCounts[(int) $root['id']] ?? count($children)) <= 10;
                $cols = min(4, max(1, count($children)));
                $colW = round(100 / $cols, 2);
                $hasAnySub = collect($children)->contains(fn ($c) => ! empty($childrenByManager[$c['id']]));
            @endphp
            <div class="horiz-card {{ $keepCard ? 'keep-together' : '' }}">
                <div class="center-box" style="margin-bottom: 8px;">
                    <table style="margin: 0 auto; border-collapse: separate; border-spacing: 0; background-color: {{ $deepTone }}; border-radius: 26px;">
                        <tr>
                            @if($chartConfig['show_photo'])
                                <td style="padding: 6px 0 6px 8px; vertical-align: middle;">
                                    @if(!empty($root['photo_data_uri']))
                                        <img src="{{ $root['photo_data_uri'] }}" style="width: 44px; height: 44px; border-radius: 22px; border: 2px solid #ffffff; display: block;" alt="">
                                    @else
                                        <table style="border-collapse: collapse;">
                                            <tr>
                                                <td style="width: 44px; height: 44px; border-radius: 22px; background-color: {{ $accentColor }}; border: 2px solid #ffffff; color: #ffffff; text-align: center; vertical-align: middle; font-weight: bold; font-size: 13px;">
                                                    {{ $root['initials'] }}
                                                </td>
                                            </tr>
                                        </table>
                                    @endif
                                </td>
                            @endif
                            <td style="padding: 8px 20px 8px {{ $chartConfig['show_photo'] ? '10px' : '20px' }}; vertical-align: middle; color: #ffffff; text-align: left; line-height: 1.28;">
                                <div style="font-weight: bold; font-size: 11px;">
                                    {{ $root['full_name'] }}
                                    @if($chartConfig['show_emp_id'])
                                        <span style="font-size: 8px; font-weight: normal; opacity: 0.85;">#{{ $root['employee_number'] }}</span>
                                    @endif
                                </div>
                                @if($chartConfig['show_title'])
                                    <div style="font-size: 8.5px; opacity: 0.92; margin-top: 1px;">{{ $root['job_title'] }}</div>
                                @endif
                                @if($chartConfig['show_department'])
                                    <div style="font-size: 7.2px; opacity: 0.82; text-transform: uppercase; letter-spacing: 0.4px; margin-top: 1px;">
                                        {{ $root['department_name'] }}
                                        @if($chartConfig['show_report_count'] && count($children) > 0)
                                            · {{ count($children) }} Direct {{ count($children) === 1 ? 'Report' : 'Reports' }}
                                        @endif
                                    </div>
                                @elseif($chartConfig['show_report_count'] && count($children) > 0)
                                    <div style="font-size: 7.2px; opacity: 0.85; margin-top: 1px;">
                                        {{ count($children) }} Direct {{ count($children) === 1 ? 'Report' : 'Reports' }}
                                    </div>
                                @endif
                            </td>
                        </tr>
                    </table>
                </div>

                @if(count($children) > 0)
                    <div style="border-top: 1px solid #e2e8f0; padding-top: 4px;">
                        <table class="{{ count($children) === 1 && ! $hasAnySub ? 'reports-table-single' : 'reports-table' }}">
                            @foreach(array_chunk($children, $cols) as $chunkIdx => $chunk)
                                <tr>
                                    @foreach($chunk as $cIdx => $child)
                                        @php
                                            $bColor = $branchColors[($rIdx + ($chunkIdx * $cols) + $cIdx) % count($branchColors)];
                                            $childSubs = $childrenByManager[$child['id']] ?? [];
                                        @endphp
                                        <td class="horiz-child-cell" style="width: {{ $colW }}%; border-left-color: {{ $bColor }};">
                                            <table style="width: 100%; border-collapse: collapse;">
                                                <tr>
                                                    @if($chartConfig['show_photo'])
                                                        <td style="width: 40px; vertical-align: middle; padding-right: 7px;">
                                                            @if(!empty($child['photo_data_uri']))
                                                                <img src="{{ $child['photo_data_uri'] }}" style="width: 34px; height: 34px; border-radius: 17px; border: 1px solid #cbd5e1; display: block;" alt="">
                                                            @else
                                                                <table style="border-collapse: collapse;">
                                                                    <tr>
                                                                        <td style="width: 34px; height: 34px; border-radius: 17px; background-color: {{ $bColor }}; color: #ffffff; text-align: center; vertical-align: middle; font-weight: bold; font-size: 10px;">
                                                                            {{ $child['initials'] }}
                                                                        </td>
                                                                    </tr>
                                                                </table>
                                                            @endif
                                                        </td>
                                                    @endif
                                                    <td style="vertical-align: middle; line-height: 1.3;">
                                                        <div style="font-weight: bold; font-size: 9px; color: {{ $bColor }};">
                                                            {{ $child['full_name'] }}
                                                            @if($chartConfig['show_emp_id'])
                                                                <span style="font-size: 6.8px; color: #64748b; font-weight: normal;">#{{ $child['employee_number'] }}</span>
                                                            @endif
                                                        </div>
                                                        @if($chartConfig['show_title'])
                                                            <div style="font-size: 7.5px; color: #334155; margin-top: 1px;">{{ $child['job_title'] }}</div>
                                                        @endif
                                                        @if($chartConfig['show_department'])
                                                            <div style="font-size: 7px; color: #64748b; margin-top: 1px;">{{ $child['department_name'] }}</div>
                                                        @endif
                                                        @if($chartConfig['show_report_count'] && count($childSubs) > 0)
                                                            <div style="font-size: 6.8px; font-weight: bold; color: {{ $deepTone }}; margin-top: 2px;">+{{ count($childSubs) }} Team</div>
                                                        @endif
                                                    </td>
                                                </tr>
                                            </table>
                                        </td>
                                    @endforeach
                                    @for($pad = count($chunk); $pad < $cols; $pad++)
                                        <td style="width: {{ $colW }}%; border: none; background: transparent;"></td>
                                    @endfor
                                </tr>
                                @foreach($chunk as $cIdx => $child)
                                    @if(!empty($childrenByManager[$child['id']]))
                                        @php
                                            $bColor = $branchColors[($rIdx + ($chunkIdx * $cols) + $cIdx) % count($branchColors)];
                                        @endphp
                                        <tr>
                                            <td colspan="{{ $cols }}" style="padding: 0; border: none;">
                                                @include('exports.partials.org-chart-pdf-subtree', [
                                                    'parent' => $child,
                                                    'childrenByManager' => $childrenByManager,
                                                    'chartConfig' => $chartConfig,
                                                    'tpl' => $tpl,
                                                    'depth' => 2,
                                                    'visited' => [(int) $root['id'], (int) $child['id']],
                                                    'branchColors' => $branchColors,
                                                    'accentColor' => $accentColor,
                                                    'deepTone' => $deepTone,
                                                    'softCanvas' => $softCanvas,
                                                    'parentBranchColor' => $bColor,
                                                ])
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            @endforeach
                        </table>
                    </div>
                @endif
            </div>
        @endforeach

    @else
        <!-- TEMPLATE 4: Department Matrix -->
        <div class="corp-banner">
            <div style="font-size: 18px; font-weight: bold;">{{ $chartConfig['headline'] ?? 'Company Structure' }} — By Department</div>
            <div style="font-size: 9px; opacity: 0.85;">{{ $chartConfig['subtitle'] ?? '' }} · Ref: {{ $docCode }}</div>
        </div>

        @foreach($departmentGroups as $grp)
            <div class="dept-box {{ count($grp['members']) <= 12 ? 'keep-together' : '' }}">
                <div class="dept-header">{{ $grp['name'] }} ({{ count($grp['members']) }} Members)</div>
                <table class="reports-table" style="border-top: none; margin-top: 0;">
                    @foreach(array_chunk($grp['members'], 3) as $chunk)
                        <tr>
                            @foreach($chunk as $m)
                                @php $mReports = count($childrenByManager[$m['id']] ?? []); @endphp
                                <td style="width: 33.33%; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 7px 8px; vertical-align: middle; page-break-inside: avoid;">
                                    <table style="width: 100%; border-collapse: collapse;">
                                        <tr>
                                            @if($chartConfig['show_photo'])
                                                <td style="width: 34px; vertical-align: middle; padding-right: 6px;">
                                                    @if(!empty($m['photo_data_uri']))
                                                        <img src="{{ $m['photo_data_uri'] }}" style="width: 28px; height: 28px; border-radius: 14px; border: 1px solid #cbd5e1; display: block;" alt="">
                                                    @else
                                                        <table style="border-collapse: collapse;">
                                                            <tr>
                                                                <td style="width: 28px; height: 28px; border-radius: 14px; background-color: {{ $accentColor }}; color: #ffffff; text-align: center; vertical-align: middle; font-weight: bold; font-size: 8.5px;">
                                                                    {{ $m['initials'] }}
                                                                </td>
                                                            </tr>
                                                        </table>
                                                    @endif
                                                </td>
                                            @endif
                                            <td style="vertical-align: middle; line-height: 1.28;">
                                                <div style="font-weight: bold; font-size: 9px; color: #0f172a;">
                                                    {{ $m['full_name'] }}
                                                    @if($chartConfig['show_emp_id'])
                                                        <span style="font-size: 6.8px; color: #64748b; font-weight: normal;">#{{ $m['employee_number'] }}</span>
                                                    @endif
                                                </div>
                                                @if($chartConfig['show_title'])
                                                    <div style="font-size: 7.5px; color: #475569;">{{ $m['job_title'] }}</div>
                                                @endif
                                                @if($chartConfig['show_report_count'] && $mReports > 0)
                                                    <div style="font-size: 6.8px; color: {{ $deepTone }}; font-weight: bold; margin-top: 1px;">{{ $mReports }} Reports</div>
                                                @endif
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            @endforeach
                            @for($i = count($chunk); $i < 3; $i++)
                                <td style="width: 33.33%; border: none; background: transparent;"></td>
                            @endfor
                        </tr>
                    @endforeach
                </table>
            </div>
        @endforeach
    @endif

    <div class="footer-meta">
        Document Ref: {{ $docCode }} · Total Personnel: {{ $totalPeople }} · Generated: {{ $generatedAt }}
    </div>
</div>
</body>
</html>
