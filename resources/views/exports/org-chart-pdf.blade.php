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
            object-fit: cover;
            border: 3px solid {{ $chartConfig['card_accent_color'] ?: '#9f1239' }};
        }
        .avatar-lg-fallback {
            display: inline-block;
            width: 52px;
            height: 36px;
            padding-top: 16px;
            border-radius: 26px;
            background-color: {{ $chartConfig['secondary_color'] ?: '#4c0519' }};
            border: 3px solid {{ $chartConfig['card_accent_color'] ?: '#9f1239' }};
            color: #ffffff;
            text-align: center;
            line-height: 1;
            font-weight: bold;
            font-size: 15px;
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
            border-collapse: separate;
            border-spacing: 8px 8px;
            border-top: 1px solid #e2e8f0;
            margin-top: 0;
            padding-top: 6px;
        }
        .reports-table-single {
            width: 280px;
            margin: 0 auto;
            border-collapse: separate;
            border-spacing: 0 8px;
        }
        .exec-child-cell {
            background-color: {{ $chartConfig['canvas_bg_color'] ?: '#fdf2f4' }};
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 10px 10px;
            text-align: center;
            vertical-align: top;
        }
        .avatar-sm {
            width: 36px;
            height: 36px;
            border-radius: 18px;
            object-fit: cover;
            border: 2px solid {{ $chartConfig['card_accent_color'] ?: '#9f1239' }};
        }
        .avatar-sm-fallback {
            display: inline-block;
            width: 36px;
            height: 25px;
            padding-top: 11px;
            border-radius: 18px;
            background-color: {{ $chartConfig['secondary_color'] ?: '#4c0519' }};
            border: 2px solid {{ $chartConfig['card_accent_color'] ?: '#9f1239' }};
            color: #ffffff;
            text-align: center;
            line-height: 1;
            font-weight: bold;
            font-size: 11px;
        }
        .child-white-pill {
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 14px;
            padding: 5px 10px;
            margin-top: 6px;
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
            page-break-inside: avoid;
            break-inside: avoid;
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
            font-size: 9px;
            margin-top: 5px;
        }

        /* Template 3: Horizontal Pill & Color-Coded Branches */
        .horiz-card {
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 14px;
            margin-bottom: 12px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .horiz-lead-pill {
            display: inline-block;
            background-color: {{ $chartConfig['secondary_color'] ?: '#4c0519' }};
            color: #ffffff;
            padding: 7px 20px;
            border-radius: 24px;
        }
        .horiz-child-cell {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 4px solid {{ $chartConfig['card_accent_color'] ?: '#9f1239' }};
            border-radius: 8px;
            padding: 7px 9px;
            vertical-align: top;
        }

        /* Template 4: Department Matrix */
        .dept-box {
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            margin-bottom: 12px;
            overflow: hidden;
            page-break-inside: avoid;
            break-inside: avoid;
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
            @php $children = $childrenByManager[$root['id']] ?? []; @endphp
            <div class="exec-card">
                <div class="center-box">
                    @if($chartConfig['show_photo'])
                        @if(!empty($root['photo_data_uri']))
                            <img src="{{ $root['photo_data_uri'] }}" class="avatar-lg" alt="">
                        @else
                            <div class="avatar-lg-fallback">{{ $root['initials'] }}</div>
                        @endif
                        <br>
                    @endif
                    <div class="exec-pill">
                        <div style="font-weight: bold; font-size: 11px;">
                            {{ $root['full_name'] }}
                            @if($chartConfig['show_emp_id'])
                                <span style="font-size: 8.5px; opacity: 0.85;">#{{ $root['employee_number'] }}</span>
                            @endif
                        </div>
                        @if($chartConfig['show_title'])
                            <div style="font-size: 9px; font-style: italic; opacity: 0.95;">{{ $root['job_title'] }}</div>
                        @endif
                    </div>
                    @if($chartConfig['show_department'])
                        <br><span class="exec-dept-chip">{{ $root['department_name'] }}</span>
                    @endif
                </div>

                @if(count($children) > 0)
                    <div class="stem-v"></div>
                    <div style="border-top: 1px solid #e2e8f0; padding-top: 4px;">
                        <table class="{{ count($children) === 1 ? 'reports-table-single' : 'reports-table' }}" style="border-top: none;">
                            @foreach(array_chunk($children, 4) as $chunk)
                                @php $cols = count($chunk); $w = round(100 / max(1, $cols), 2); @endphp
                                <tr>
                                    @foreach($chunk as $child)
                                        <td class="exec-child-cell" style="width: {{ $w }}%;">
                                            @if($chartConfig['show_photo'])
                                                @if(!empty($child['photo_data_uri']))
                                                    <img src="{{ $child['photo_data_uri'] }}" class="avatar-sm" alt="">
                                                @else
                                                    <div class="avatar-sm-fallback">{{ $child['initials'] }}</div>
                                                @endif
                                            @endif
                                            <div class="child-white-pill">
                                                <div style="font-weight: bold; font-size: 9.5px; color: #0f172a;">{{ $child['full_name'] }}</div>
                                                @if($chartConfig['show_title'])
                                                    <div style="font-size: 8px; font-style: italic; color: #475569;">{{ $child['job_title'] }}</div>
                                                @endif
                                            </div>
                                            @if($chartConfig['show_department'])
                                                <div style="font-size: 7.5px; font-weight: bold; color: {{ $chartConfig['card_accent_color'] ?: '#9f1239' }}; margin-top: 4px;">
                                                    {{ $child['department_name'] }}
                                                </div>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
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
            @php $children = $childrenByManager[$root['id']] ?? []; @endphp
            <div class="corp-card">
                <div class="center-box">
                    @if($chartConfig['show_photo'])
                        @if(!empty($root['photo_data_uri']))
                            <img src="{{ $root['photo_data_uri'] }}" class="avatar-lg" style="border-color: #ffffff;" alt="">
                        @else
                            <div class="avatar-lg-fallback" style="border-color: #ffffff;">{{ $root['initials'] }}</div>
                        @endif
                        <br>
                    @endif
                    <div class="corp-plaque">
                        {{ $root['full_name'] }}
                        @if($chartConfig['show_emp_id'])
                            <span style="font-size: 8.5px; color: #64748b;">#{{ $root['employee_number'] }}</span>
                        @endif
                    </div>
                    @if($chartConfig['show_title'])
                        <div style="font-size: 9.5px; margin-top: 3px;">{{ $root['job_title'] }}</div>
                    @endif
                    @if($chartConfig['show_department'])
                        <div style="font-size: 8px; opacity: 0.85;">{{ $root['department_name'] }}</div>
                    @endif
                </div>

                @if(count($children) > 0)
                    <div class="stem-v" style="background-color: #ffffff;"></div>
                    <div style="border-top: 1px solid #ffffff; padding-top: 4px;">
                        <table class="{{ count($children) === 1 ? 'reports-table-single' : 'reports-table' }}" style="border-top: none;">
                            @foreach(array_chunk($children, 4) as $chunk)
                                @php $cols = count($chunk); $w = round(100 / max(1, $cols), 2); @endphp
                                <tr>
                                    @foreach($chunk as $child)
                                        <td style="width: {{ $w }}%; text-align: center; vertical-align: top; padding: 4px;">
                                            @if($chartConfig['show_photo'])
                                                @if(!empty($child['photo_data_uri']))
                                                    <img src="{{ $child['photo_data_uri'] }}" class="avatar-sm" style="border-color: #ffffff;" alt="">
                                                @else
                                                    <div class="avatar-sm-fallback" style="border-color: #ffffff;">{{ $child['initials'] }}</div>
                                                @endif
                                            @endif
                                            <div class="corp-child-plaque">{{ $child['full_name'] }}</div>
                                            @if($chartConfig['show_title'])
                                                <div style="font-size: 8px; font-style: italic; margin-top: 2px;">{{ $child['job_title'] }}</div>
                                            @endif
                                            @if($chartConfig['show_department'])
                                                <div style="font-size: 7.5px; opacity: 0.85;">{{ $child['department_name'] }}</div>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </table>
                    </div>
                @endif
            </div>
        @endforeach

    @elseif($tpl === 'horizontal_pill')
        <!-- TEMPLATE 3: Horizontal Pill & Color-Coded Branches -->
        <div class="center-box" style="margin-bottom: 12px;">
            <div style="font-size: 19px; font-weight: bold; color: {{ $chartConfig['secondary_color'] ?: '#4c0519' }};">
                {{ $chartConfig['headline'] ?? 'Company Structure' }}
            </div>
            <div style="font-size: 9px; color: #475569;">{{ $chartConfig['subtitle'] ?? '' }}</div>
        </div>

        @foreach($roots as $rIdx => $root)
            @php $children = $childrenByManager[$root['id']] ?? []; @endphp
            <div class="horiz-card">
                <div class="center-box" style="margin-bottom: 8px;">
                    <div class="horiz-lead-pill">
                        <span style="font-weight: bold; font-size: 11px;">{{ $root['full_name'] }}</span>
                        @if($chartConfig['show_title'])
                            <span style="font-size: 9px; opacity: 0.9;"> · {{ $root['job_title'] }}</span>
                        @endif
                        @if($chartConfig['show_department'])
                            <div style="font-size: 7.5px; opacity: 0.8; text-transform: uppercase;">{{ $root['department_name'] }}</div>
                        @endif
                    </div>
                </div>

                @if(count($children) > 0)
                    <table class="{{ count($children) === 1 ? 'reports-table-single' : 'reports-table' }}">
                        @foreach(array_chunk($children, 4) as $chunk)
                            @php $cols = count($chunk); $w = round(100 / max(1, $cols), 2); @endphp
                            <tr>
                                @foreach($chunk as $cIdx => $child)
                                    @php $bColor = $branchColors[($rIdx + $cIdx) % count($branchColors)]; @endphp
                                    <td class="horiz-child-cell" style="width: {{ $w }}%; border-left-color: {{ $bColor }};">
                                        <div style="font-weight: bold; font-size: 9.5px; color: {{ $bColor }};">{{ $child['full_name'] }}</div>
                                        @if($chartConfig['show_title'])
                                            <div style="font-size: 8px; color: #334155;">{{ $child['job_title'] }}</div>
                                        @endif
                                        @if($chartConfig['show_department'])
                                            <div style="font-size: 7.5px; color: #64748b;">{{ $child['department_name'] }}</div>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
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
            <div class="dept-box">
                <div class="dept-header">{{ $grp['name'] }} ({{ count($grp['members']) }} Members)</div>
                <table class="reports-table" style="border-top: none; margin-top: 0;">
                    @foreach(array_chunk($grp['members'], 3) as $chunk)
                        <tr>
                            @foreach($chunk as $m)
                                <td style="width: 33.3%; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 6px 8px;">
                                    <div style="font-weight: bold; font-size: 9.5px;">{{ $m['full_name'] }}</div>
                                    @if($chartConfig['show_title'])
                                        <div style="font-size: 8px; color: #475569;">{{ $m['job_title'] }}</div>
                                    @endif
                                </td>
                            @endforeach
                            @for($i = count($chunk); $i < 3; $i++)
                                <td style="width: 33.3%;"></td>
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
