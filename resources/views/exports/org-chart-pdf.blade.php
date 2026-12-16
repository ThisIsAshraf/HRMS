<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $chartConfig['headline'] ?? 'Organization Chart' }}</title>
    <style>
        @page { margin: 18px 22px; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #0f172a;
            background-color: {{ $chartConfig['canvas_bg_color'] ?: '#ffffff' }};
        }
        .banner {
            background-color: {{ $chartConfig['secondary_color'] ?: ($chartConfig['card_accent_color'] ?: '#4c0519') }};
            color: #ffffff;
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 14px;
        }
        .banner h1 {
            margin: 0;
            font-size: 18px;
            font-weight: bold;
        }
        .banner p {
            margin: 3px 0 0;
            font-size: 10px;
            opacity: 0.9;
        }
        .meta {
            font-size: 9px;
            color: #475569;
            margin-bottom: 12px;
        }
        .tree-block {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-left: 4px solid {{ $chartConfig['card_accent_color'] ?: '#0284c7' }};
            border-radius: 8px;
            padding: 10px 12px;
            margin-bottom: 12px;
            page-break-inside: avoid;
        }
        .lead-table, .grid-table {
            width: 100%;
            border-collapse: collapse;
        }
        .avatar {
            width: 42px;
            height: 42px;
            border-radius: 21px;
            object-fit: cover;
            border: 2px solid {{ $chartConfig['card_accent_color'] ?: '#0284c7' }};
        }
        .avatar-fallback {
            width: 42px;
            height: 42px;
            border-radius: 21px;
            background-color: {{ $chartConfig['card_accent_color'] ?: '#0284c7' }};
            color: #ffffff;
            text-align: center;
            line-height: 42px;
            font-weight: bold;
            font-size: 13px;
        }
        .pill-badge {
            display: inline-block;
            background-color: #e2e8f0;
            color: #1e293b;
            padding: 2px 7px;
            border-radius: 10px;
            font-size: 8px;
            font-weight: bold;
        }
        .reports-wrap {
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px dashed #cbd5e1;
        }
        .child-card {
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            border-radius: 6px;
            padding: 6px 8px;
            vertical-align: top;
        }
        .child-avatar {
            width: 28px;
            height: 28px;
            border-radius: 14px;
            object-fit: cover;
        }
        .child-fallback {
            width: 28px;
            height: 28px;
            border-radius: 14px;
            background: #334155;
            color: #ffffff;
            text-align: center;
            line-height: 28px;
            font-size: 9px;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="banner">
        <h1>{{ $chartConfig['headline'] ?? 'Company Structure' }}</h1>
        <p>{{ $chartConfig['subtitle'] ?? ($settings['site_title'] ?? 'Noor Staffing Group') }} · Document Ref: {{ $docCode }}</p>
    </div>

    <div class="meta">
        Total Personnel: <strong>{{ $totalPeople }}</strong> · Generated: {{ $generatedAt }}
    </div>

    @foreach($roots as $root)
        @php $children = $childrenByManager[$root['id']] ?? []; @endphp
        <div class="tree-block">
            <table class="lead-table">
                <tr>
                    @if($chartConfig['show_photo'])
                        <td style="width: 52px; vertical-align: middle;">
                            @if(!empty($root['photo_data_uri']))
                                <img src="{{ $root['photo_data_uri'] }}" class="avatar" alt="">
                            @else
                                <div class="avatar-fallback">{{ $root['initials'] }}</div>
                            @endif
                        </td>
                    @endif
                    <td style="vertical-align: middle;">
                        <div style="font-size: 12px; font-weight: bold;">
                            {{ $root['full_name'] }}
                            @if($chartConfig['show_emp_id'])
                                <span style="font-size: 9px; color: #64748b;">#{{ $root['employee_number'] }}</span>
                            @endif
                            @if($chartConfig['show_department'])
                                <span class="pill-badge">{{ $root['department_name'] }}</span>
                            @endif
                        </div>
                        @if($chartConfig['show_title'])
                            <div style="font-size: 10px; color: #334155; margin-top: 2px;">
                                {{ $root['job_title'] }} · {{ $root['company_name'] }}
                            </div>
                        @endif
                    </td>
                    <td style="text-align: right; vertical-align: middle;">
                        @if($chartConfig['show_report_count'] && count($children) > 0)
                            <span class="pill-badge">{{ count($children) }} Direct Reports</span>
                        @endif
                    </td>
                </tr>
            </table>

            @if(count($children) > 0)
                <div class="reports-wrap">
                    <table class="grid-table" cellspacing="4">
                        @foreach(array_chunk($children, 3) as $rowChunk)
                            <tr>
                                @foreach($rowChunk as $child)
                                    <td class="child-card" style="width: 33.3%;">
                                        <table style="width: 100%; border-collapse: collapse;">
                                            <tr>
                                                @if($chartConfig['show_photo'])
                                                    <td style="width: 34px; vertical-align: top;">
                                                        @if(!empty($child['photo_data_uri']))
                                                            <img src="{{ $child['photo_data_uri'] }}" class="child-avatar" alt="">
                                                        @else
                                                            <div class="child-fallback">{{ $child['initials'] }}</div>
                                                        @endif
                                                    </td>
                                                @endif
                                                <td style="vertical-align: top;">
                                                    <div style="font-weight: bold; font-size: 9.5px;">{{ $child['full_name'] }}</div>
                                                    @if($chartConfig['show_title'])
                                                        <div style="font-size: 8.5px; color: #475569;">{{ $child['job_title'] }}</div>
                                                    @endif
                                                    @if($chartConfig['show_department'])
                                                        <div style="font-size: 8px; color: #0284c7; margin-top: 1px;">{{ $child['department_name'] }}</div>
                                                    @endif
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                @endforeach
                                @for($i = count($rowChunk); $i < 3; $i++)
                                    <td style="width: 33.3%;"></td>
                                @endfor
                            </tr>
                        @endforeach
                    </table>
                </div>
            @endif
        </div>
    @endforeach
</body>
</html>
