<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subject }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f1f5f9; font-family: Arial, Helvetica, sans-serif; color: #0f172a; -webkit-text-size-adjust: 100%;">
@php
    $showDeptCol = !empty($design['show_department']) || !empty($design['show_entity']);
    $showActionCol = !empty($design['show_profile_link']);
    $embeddedLogo = null;
    if (!empty($design['show_logo'])) {
        if (!empty($logo['local_path']) && isset($message) && method_exists($message, 'embed') && is_file($logo['local_path'])) {
            try {
                $embeddedLogo = $message->embed($logo['local_path']);
            } catch (\Throwable) {
                $embeddedLogo = null;
            }
        }
        $imgSrc = $embeddedLogo ?: ($logo['web_url'] ?? null);
    } else {
        $imgSrc = null;
    }
@endphp

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #f1f5f9; padding: 20px 10px;">
    <tr>
        <td align="center">
            <!-- Main Container -->
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="680" style="width: 100%; max-width: 680px; background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden;">
                <!-- Branded Header Banner -->
                <tr>
                    <td style="background-color: {{ $design['header_color'] }}; padding: 18px 24px; color: #ffffff;">
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
                            <tr>
                                <td style="vertical-align: middle;">
                                    <div style="font-size: 11px; letter-spacing: 1px; text-transform: uppercase; color: #f1f5f9; opacity: 0.9; margin-bottom: 4px;">
                                        {{ $org_name }} &middot; Ref: {{ $ref }}
                                    </div>
                                    <div style="font-size: 20px; font-weight: bold; line-height: 1.25; color: #ffffff;">
                                        {{ $design['header_title'] }}
                                    </div>
                                    <div style="font-size: 12px; color: #e2e8f0; margin-top: 5px;">
                                        Generated {{ $today_formatted }} &middot; Next {{ $lead_days }} Days Window
                                    </div>
                                </td>
                                @if($imgSrc)
                                    <td align="right" style="vertical-align: middle; padding-left: 16px; width: {{ min(210, (int) $design['logo_max_width'] + 20) }}px;">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="background-color: #ffffff; border-radius: 6px;">
                                            <tr>
                                                <td style="padding: 6px 10px;">
                                                    <img
                                                        src="{{ $imgSrc }}"
                                                        alt="{{ $org_name }}"
                                                        style="display: block; max-height: {{ (int) $design['logo_max_height'] }}px; max-width: {{ (int) $design['logo_max_width'] }}px; width: auto; height: auto; border: 0;"
                                                    >
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                @endif
                            </tr>
                        </table>
                    </td>
                </tr>

                <!-- Accent Bar -->
                <tr>
                    <td style="background-color: {{ $design['accent_color'] }}; height: 4px; font-size: 0; line-height: 0;">&nbsp;</td>
                </tr>

                <!-- Body Content -->
                <tr>
                    <td style="padding: 22px 24px 10px 24px;">
                        @if($intro !== '')
                            <p style="margin: 0 0 16px 0; font-size: 13px; line-height: 1.55; color: #334155;">
                                {!! nl2br(e($intro)) !!}
                            </p>
                        @endif

                        <!-- KPI Summary Strip -->
                        @if(!empty($design['show_kpi_summary']))
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-bottom: 12px;">
                                <tr>
                                    <td width="25%" style="padding: 0 4px 0 0; vertical-align: top;">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px;">
                                            <tr>
                                                <td style="padding: 10px 10px; text-align: center;">
                                                    <div style="font-size: 20px; font-weight: bold; color: #0f172a; line-height: 1.1;">{{ $counts['total'] }}</div>
                                                    <div style="font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #64748b; margin-top: 3px;">Total Events</div>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td width="25%" style="padding: 0 4px; vertical-align: top;">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 6px;">
                                            <tr>
                                                <td style="padding: 10px 10px; text-align: center;">
                                                    <div style="font-size: 20px; font-weight: bold; color: #065f46; line-height: 1.1;">{{ $counts['anniversary'] }}</div>
                                                    <div style="font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #047857; margin-top: 3px;">Anniversaries</div>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td width="25%" style="padding: 0 4px; vertical-align: top;">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #eff6ff; border: 1px solid #bfdbfe; border-radius: 6px;">
                                            <tr>
                                                <td style="padding: 10px 10px; text-align: center;">
                                                    <div style="font-size: 20px; font-weight: bold; color: #1e40af; line-height: 1.1;">{{ $counts['birthday'] }}</div>
                                                    <div style="font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #1d4ed8; margin-top: 3px;">Birthdays</div>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td width="25%" style="padding: 0 0 0 4px; vertical-align: top;">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 6px;">
                                            <tr>
                                                <td style="padding: 10px 10px; text-align: center;">
                                                    <div style="font-size: 20px; font-weight: bold; color: #92400e; line-height: 1.1;">{{ $counts['probation'] + $counts['contract'] }}</div>
                                                    <div style="font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #b45309; margin-top: 3px;">Compliance</div>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            @if(count($entity_counts) > 0)
                                <div style="margin: 0 0 18px 0; font-size: 11px; color: #475569;">
                                    <strong style="color: #334155;">By Entity:</strong>&nbsp;
                                    @foreach($entity_counts as $entCode => $entCount)
                                        <span style="display: inline-block; background-color: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 12px; padding: 2px 9px; margin: 2px 4px 2px 0; font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #1e293b;">
                                            <strong>{{ $entCode }}</strong>: {{ $entCount }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        @endif

                        <!-- Empty State or Grouped Tables -->
                        @if(count($sections) === 0)
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 16px;">
                                <tr>
                                    <td style="padding: 20px; text-align: center; font-size: 13px; color: #475569;">
                                        No employee anniversaries, birthdays, probation reviews, or expiring contracts fall within the next <strong>{{ $lead_days }} days</strong>.
                                    </td>
                                </tr>
                            </table>
                        @else
                            @foreach($sections as $section)
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-bottom: 18px; border: 1px solid #e2e8f0; border-radius: 6px; overflow: hidden;">
                                    <!-- Section Heading Bar -->
                                    <tr>
                                        <td style="background-color: #ffffff; border-left: 4px solid {{ $section['stripe_color'] }}; border-bottom: 1px solid #e2e8f0; padding: 9px 12px;">
                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
                                                <tr>
                                                    <td style="font-size: 13px; font-weight: bold; color: #0f172a;">
                                                        {{ $section['title'] }}
                                                    </td>
                                                    <td align="right" style="width: 80px;">
                                                        <span style="display: inline-block; background-color: {{ $section['badge_bg'] }}; color: {{ $section['badge_color'] }}; border: 1px solid {{ $section['badge_border'] }}; border-radius: 10px; padding: 2px 8px; font-size: 11px; font-weight: bold;">
                                                            {{ $section['total_count'] }}
                                                        </span>
                                                    </td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>

                                    <!-- Data Table -->
                                    <tr>
                                        <td style="padding: 0;">
                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse: collapse;">
                                                <thead>
                                                    <tr style="background-color: {{ $design['table_header_bg'] }};">
                                                        <th align="left" style="padding: 7px 10px; font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #475569; border-bottom: 1px solid #cbd5e1;">Employee</th>
                                                        <th align="left" style="padding: 7px 10px; font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #475569; border-bottom: 1px solid #cbd5e1;">Milestone</th>
                                                        @if($showDeptCol)
                                                            <th align="left" style="padding: 7px 10px; font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #475569; border-bottom: 1px solid #cbd5e1;">Dept / Entity</th>
                                                        @endif
                                                        <th align="left" style="padding: 7px 10px; font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #475569; border-bottom: 1px solid #cbd5e1;">Date</th>
                                                        @if($showActionCol)
                                                            <th align="right" style="padding: 7px 10px; font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #475569; border-bottom: 1px solid #cbd5e1; width: 78px;">Action</th>
                                                        @endif
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($section['items'] as $idx => $item)
                                                        @php
                                                            $rowBg = $idx % 2 === 1 ? '#f8fafc' : '#ffffff';
                                                            $isLastRow = ($idx === count($section['items']) - 1) && $section['overflow_count'] === 0;
                                                            $rowBorder = $isLastRow ? 'none' : '1px solid #e2e8f0';
                                                        @endphp
                                                        <tr style="background-color: {{ $rowBg }};">
                                                            <td style="padding: 8px 10px; border-bottom: {{ $rowBorder }}; vertical-align: middle; font-size: 12px; color: #0f172a;">
                                                                <strong style="color: #0f172a;">{{ $item['employee_name'] }}</strong>
                                                                @if(!empty($design['show_emp_id']) && $item['employee_number'] !== '')
                                                                    <div style="font-size: 10px; color: #64748b; margin-top: 1px;">#{{ $item['employee_number'] }}</div>
                                                                @endif
                                                            </td>
                                                            <td style="padding: 8px 10px; border-bottom: {{ $rowBorder }}; vertical-align: middle; font-size: 11px;">
                                                                <span style="display: inline-block; background-color: {{ $item['badge']['bg'] }}; color: {{ $item['badge']['color'] }}; border: 1px solid {{ $item['badge']['border'] }}; border-radius: 4px; padding: 2px 6px; font-weight: bold; font-size: 10px;">
                                                                    {{ $item['milestone_detail'] }}
                                                                </span>
                                                            </td>
                                                            @if($showDeptCol)
                                                                <td style="padding: 8px 10px; border-bottom: {{ $rowBorder }}; vertical-align: middle; font-size: 11px; color: #334155;">
                                                                    @if(!empty($design['show_department']))
                                                                        <div>{{ $item['department'] }}</div>
                                                                    @endif
                                                                    @if(!empty($design['show_entity']))
                                                                        <div style="font-size: 10px; color: #64748b; margin-top: 1px;">{{ $item['legal_entity'] }}</div>
                                                                    @endif
                                                                </td>
                                                            @endif
                                                            <td style="padding: 8px 10px; border-bottom: {{ $rowBorder }}; vertical-align: middle; font-size: 11px; color: #0f172a; white-space: nowrap;">
                                                                <div style="font-weight: bold;">{{ $item['event_date_formatted'] }}</div>
                                                                @if(!empty($design['show_countdown']))
                                                                    <span style="display: inline-block; background-color: {{ $item['when_bg'] }}; color: {{ $item['when_color'] }}; border-radius: 10px; padding: 1px 7px; font-size: 10px; font-weight: bold; margin-top: 2px;">
                                                                        {{ $item['when_label'] }}
                                                                    </span>
                                                                @endif
                                                            </td>
                                                            @if($showActionCol)
                                                                <td align="right" style="padding: 8px 10px; border-bottom: {{ $rowBorder }}; vertical-align: middle; white-space: nowrap;">
                                                                    <a href="{{ $item['profile_url'] }}" style="display: inline-block; font-size: 11px; font-weight: bold; color: {{ $design['accent_color'] }}; text-decoration: none;">
                                                                        {{ $design['profile_btn_label'] }} &rarr;
                                                                    </a>
                                                                </td>
                                                            @endif
                                                        </tr>
                                                    @endforeach

                                                    @if($section['overflow_count'] > 0)
                                                        <tr style="background-color: #f8fafc;">
                                                            <td colspan="{{ 3 + ($showDeptCol ? 1 : 0) + ($showActionCol ? 1 : 0) }}" style="padding: 8px 12px; font-size: 11px; color: #475569; text-align: center;">
                                                                +<strong>{{ $section['overflow_count'] }}</strong> more event(s) in this section &mdash;
                                                                <a href="{{ $dashboard_url }}" style="color: {{ $design['accent_color'] }}; font-weight: bold; text-decoration: none;">
                                                                    View all in Command Dashboard &rarr;
                                                                </a>
                                                            </td>
                                                        </tr>
                                                    @endif
                                                </tbody>
                                            </table>
                                        </td>
                                    </tr>
                                </table>
                            @endforeach
                        @endif

                        <!-- Primary Call to Action -->
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin: 18px 0 8px 0;">
                            <tr>
                                <td align="center">
                                    <a
                                        href="{{ $dashboard_url }}"
                                        style="display: inline-block; background-color: {{ $design['accent_color'] }}; color: #ffffff; text-decoration: none; font-size: 13px; font-weight: bold; padding: 11px 24px; border-radius: 6px;"
                                    >
                                        {{ $design['cta_label'] }} &rarr;
                                    </a>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <!-- Footer & Global Email Signature -->
                <tr>
                    <td style="padding: 14px 24px 22px 24px; border-top: 1px solid #e2e8f0; background-color: #f8fafc;">
                        @if(!empty($design['footer_note']))
                            <p style="margin: 0 0 12px 0; font-size: 11px; line-height: 1.5; color: #64748b;">
                                {!! nl2br(e($design['footer_note'])) !!}
                            </p>
                        @endif

                        @if(!empty($signature['enabled']))
                            @if(!empty($signature['closing']))
                                <p style="margin: 0 0 10px 0; font-size: 12px; color: #334155;">{{ $signature['closing'] }}</p>
                            @endif
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-left: 3px solid {{ $signature['color'] }}; padding-left: 12px;">
                                <tr>
                                    <td style="font-size: 12px; line-height: 1.45; color: #334155;">
                                        @if(!empty($signature['name']))
                                            <div style="font-weight: bold; font-size: 13px; color: #0f172a;">{{ $signature['name'] }}</div>
                                        @endif
                                        @if(!empty($signature['title']))
                                            <div style="font-size: 11px; color: #475569;">{{ $signature['title'] }}</div>
                                        @endif
                                        @if(!empty($signature['company']))
                                            <div style="font-size: 11px; font-weight: bold; letter-spacing: 0.4px; color: {{ $signature['color'] }}; margin-top: 2px;">{{ $signature['company'] }}</div>
                                        @endif
                                        @if(!empty($signature['email']) || !empty($signature['phone']))
                                            <div style="font-size: 11px; color: #475569; margin-top: 3px;">
                                                @if(!empty($signature['email']))
                                                    <a href="mailto:{{ $signature['email'] }}" style="color: {{ $design['accent_color'] }}; text-decoration: none;">{{ $signature['email'] }}</a>
                                                @endif
                                                @if(!empty($signature['email']) && !empty($signature['phone']))
                                                    &nbsp;|&nbsp;
                                                @endif
                                                @if(!empty($signature['phone']))
                                                    {{ $signature['phone'] }}
                                                @endif
                                            </div>
                                        @endif
                                        @if(!empty($signature['footer']))
                                            <div style="font-size: 10px; color: #64748b; margin-top: 4px;">{{ $signature['footer'] }}</div>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        @endif

                        <div style="margin-top: 12px; font-size: 10px; color: #94a3b8;">
                            Ref: {{ $ref }} &middot; {{ $org_name }}
                        </div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
